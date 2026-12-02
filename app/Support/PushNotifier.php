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

    public static function configured(): bool
    {
        return class_exists(WebPush::class)
            && filled(config('services.webpush.public_key'))
            && filled(config('services.webpush.private_key'));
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
                'device' => $device ? Str::limit($device, 115) : null,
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

        $icon = $store->logo_path ? Storage::disk('public')->url($store->logo_path) : Platform::logoUrl();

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
     * @param  Collection<int, PushSubscription>  $subscriptions
     * @param  array<string, mixed>  $payload
     */
    public function deliver(Collection $subscriptions, array $payload): int
    {
        try {
            $webPush = new WebPush([
                'VAPID' => [
                    'subject' => config('services.webpush.subject') ?: url('/'),
                    'publicKey' => config('services.webpush.public_key'),
                    'privateKey' => config('services.webpush.private_key'),
                ],
            ], ['TTL' => 3600, 'urgency' => 'high'], self::TIMEOUT_SECONDS);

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
                }
            }

            return $sent;
        } catch (Throwable $e) {
            report($e);

            return 0;
        }
    }
}
