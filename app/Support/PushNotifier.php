<?php

namespace App\Support;

use App\Models\Order;
use App\Models\PushSubscription;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\WebPush;
use Throwable;

/**
 * Push notification (Web Push com chaves VAPID): o servidor manda o aviso para o serviço de push
 * do próprio navegador (Google, Mozilla, Apple), que entrega mesmo com o navegador fechado.
 * Não usa fila nem serviço de terceiros: é uma chamada HTTP por aparelho inscrito.
 */
class PushNotifier
{
    /** Tempo máximo esperando os serviços de push (o cliente está aguardando o pedido). */
    public const TIMEOUT_SECONDS = 5;

    /** Motivo da última falha de envio, para mostrar no teste do painel. */
    protected ?string $lastError = null;

    public function lastError(): ?string
    {
        return $this->lastError;
    }

    public static function configured(): bool
    {
        return class_exists(WebPush::class)
            && filled(config('services.webpush.public_key'))
            && filled(config('services.webpush.private_key'));
    }

    /**
     * No Windows (Laragon/XAMPP), o OpenSSL do PHP não acha o openssl.cnf sozinho e falha ao criar
     * chaves ("Unable to create the key"). O PHP só lê a variável OPENSSL_CONF ao iniciar, então ela
     * precisa ser definida antes de rodar o comando. Aqui só localizamos o arquivo para mostrar o caminho.
     */
    public static function findOpenSslConfig(): ?string
    {
        $phpDir = dirname(PHP_BINARY);

        foreach ([
            $phpDir.'/extras/ssl/openssl.cnf',
            $phpDir.'/extras/openssl/openssl.cnf',
            'C:/laragon/etc/ssl/openssl.cnf',
            'C:/xampp/apache/conf/openssl.cnf',
        ] as $path) {
            if (is_file($path)) {
                return str_replace('/', DIRECTORY_SEPARATOR, realpath($path) ?: $path);
            }
        }

        return null;
    }

    public static function publicKey(): ?string
    {
        return static::configured() ? config('services.webpush.public_key') : null;
    }

    /**
     * Guarda (ou atualiza) a inscrição enviada pelo navegador.
     *
     * @param  array{endpoint?: string, keys?: array{p256dh?: string, auth?: string}}  $data
     */
    public static function subscribe(User $user, array $data, ?string $device = null): ?PushSubscription
    {
        $endpoint = (string) ($data['endpoint'] ?? '');
        $p256dh = (string) ($data['keys']['p256dh'] ?? '');
        $auth = (string) ($data['keys']['auth'] ?? '');

        if (! Str::startsWith($endpoint, 'https://') || strlen($endpoint) > 2000 || $p256dh === '' || $auth === '') {
            return null;
        }

        return PushSubscription::updateOrCreate(
            ['endpoint_hash' => PushSubscription::hashEndpoint($endpoint)],
            [
                // O mesmo navegador pode trocar de usuário: a inscrição passa a ser de quem está logado.
                'user_id' => $user->getKey(),
                'endpoint' => $endpoint,
                'public_key' => Str::limit($p256dh, 250, ''),
                'auth_token' => Str::limit($auth, 250, ''),
                'content_encoding' => 'aes128gcm',
                'device' => $device ? Str::limit($device, 250, '') : null,
            ],
        );
    }

    public static function unsubscribe(string $endpoint): void
    {
        PushSubscription::query()->where('endpoint_hash', PushSubscription::hashEndpoint($endpoint))->delete();
    }

    /**
     * Avisa todas as pessoas da loja que ativaram o push. Devolve quantos aparelhos receberam.
     */
    public function newOrder(Order $order): int
    {
        if (! static::configured()) {
            return 0;
        }

        $store = $order->store;
        $subscriptions = PushSubscription::query()
            ->whereIn('user_id', $store->users()->pluck('users.id'))
            ->get();

        if ($subscriptions->isEmpty()) {
            return 0;
        }

        $icon = $store->iconPath() ? Storage::disk('public')->url($store->iconPath()) : Platform::logoUrl();

        return $this->deliver($subscriptions, [
            'title' => "Novo pedido #{$order->code}",
            'body' => $order->customer_name.' · '.Format::money($order->total).' · '.$store->name,
            'url' => url("painel/{$store->slug}/orders/{$order->getKey()}"),
            'icon' => $icon,
            'tag' => 'pedido-'.$store->getKey().'-'.$order->getKey(),
        ]);
    }

    /**
     * Envio para teste (botão no painel e comando push:testar).
     */
    public function test(User $user): int
    {
        if (! static::configured()) {
            return 0;
        }

        return $this->deliver($user->pushSubscriptions()->get(), [
            'title' => 'Notificações ativadas',
            'body' => 'É assim que os pedidos novos vão chegar, mesmo com o navegador fechado.',
            'url' => url('painel'),
            'icon' => Platform::logoUrl(),
            'tag' => 'teste-'.$user->getKey(),
        ]);
    }

    /**
     * Cria o cliente do pacote. A versão 10 recebe um cliente HTTP (usamos o Guzzle, que já vem
     * com o Laravel, com limite de tempo); a versão 9 recebia só o tempo limite em segundos.
     */
    protected static function client(): WebPush
    {
        $auth = [
            'VAPID' => [
                'subject' => config('services.webpush.subject') ?: url('/'),
                'publicKey' => config('services.webpush.public_key'),
                'privateKey' => config('services.webpush.private_key'),
            ],
        ];
        $options = ['TTL' => 3600, 'urgency' => 'high'];

        $third = (new \ReflectionMethod(WebPush::class, '__construct'))->getParameters()[2] ?? null;

        if ($third?->getName() === 'client') {
            return new WebPush($auth, $options, new \GuzzleHttp\Client([
                'timeout' => self::TIMEOUT_SECONDS,
                'connect_timeout' => self::TIMEOUT_SECONDS,
            ]));
        }

        return new WebPush($auth, $options, self::TIMEOUT_SECONDS);
    }

    /**
     * @param  Collection<int, PushSubscription>  $subscriptions
     * @param  array<string, mixed>  $payload
     */
    public function deliver(Collection $subscriptions, array $payload): int
    {
        $this->lastError = null;

        try {
            $webPush = static::client();

            $byEndpoint = $subscriptions->keyBy('endpoint');

            foreach ($subscriptions as $sub) {
                $webPush->queueNotification(Subscription::create([
                    'endpoint' => $sub->endpoint,
                    'publicKey' => $sub->public_key,
                    'authToken' => $sub->auth_token,
                    'contentEncoding' => $sub->content_encoding,
                ]), json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            }

            $sent = 0;

            foreach ($webPush->flush() as $report) {
                $sub = $byEndpoint->get($report->getEndpoint());

                if ($report->isSuccess()) {
                    $sent++;
                    $sub?->forceFill(['last_used_at' => now()])->saveQuietly();
                } elseif ($report->isSubscriptionExpired()) {
                    // O aparelho cancelou a permissão ou o navegador foi reinstalado.
                    $sub?->delete();
                } else {
                    $this->lastError = $report->getReason();
                    logger()->warning('Push não entregue: '.$report->getReason(), ['endpoint' => Str::limit($report->getEndpoint(), 60)]);
                }
            }

            return $sent;
        } catch (Throwable $e) {
            report($e);
            $this->lastError = $e->getMessage();

            // Windows (Laragon): o OpenSSL do PHP não acha o openssl.cnf para criar a chave de cada envio.
            if (PHP_OS_FAMILY === 'Windows' && str_contains($e->getMessage(), 'Unable to create')) {
                $cnf = static::findOpenSslConfig() ?? 'openssl.cnf da pasta do PHP';
                $this->lastError = 'O OpenSSL do PHP no Windows não encontrou o openssl.cnf. Crie a variável de ambiente do Windows OPENSSL_CONF='.$cnf.' e reinicie o Laragon. Na hospedagem (Linux) isso não acontece.';
            }

            return 0;
        }
    }
}
