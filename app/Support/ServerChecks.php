<?php

namespace App\Support;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Throwable;

/**
 * Verificações do servidor de produção: o que precisa estar configurado para a
 * plataforma funcionar (cron, e-mail, HTTPS, nome, imagens e Asaas).
 */
class ServerChecks
{
    public const OK = 'ok';

    public const WARNING = 'warning';

    public const PROBLEM = 'problem';

    /** O agendador grava este horário a cada minuto (ver routes/console.php). */
    public const HEARTBEAT_KEY = 'scheduler:heartbeat';

    /**
     * @return list<array{key: string, label: string, status: string, detail: string, fix: ?string}>
     */
    public static function run(): array
    {
        $production = app()->environment('production');

        return [
            static::appName(),
            static::environment($production),
            static::https(),
            static::scheduler(),
            static::mail($production),
            static::storageLink(),
            static::writable(),
            static::asaas($production),
            static::push(),
        ];
    }

    /**
     * @param  list<array{status: string}>  $checks
     */
    public static function summary(array $checks): string
    {
        $statuses = array_column($checks, 'status');

        return in_array(self::PROBLEM, $statuses, true) ? self::PROBLEM
            : (in_array(self::WARNING, $statuses, true) ? self::WARNING : self::OK);
    }

    /**
     * Linha do cron para a hospedagem (caminho do PHP e da pasta deste servidor).
     */
    public static function cronLine(): string
    {
        $php = PHP_BINARY ?: 'php';

        // Em alguns servidores o PHP da web é o php-fpm/cgi; para o cron, o binário de linha de comando.
        if (Str::contains($php, ['fpm', 'cgi'])) {
            $php = 'php';
        }

        return '* * * * * cd '.base_path().' && '.$php.' artisan schedule:run >> /dev/null 2>&1';
    }

    protected static function appName(): array
    {
        $name = (string) config('app.name');
        $ok = $name !== '' && $name !== 'Laravel';

        return static::result('app_name', 'Nome da plataforma (APP_NAME)', $ok ? self::OK : self::PROBLEM,
            $ok ? "Configurado como \"{$name}\"." : 'Ainda está com o nome padrão "Laravel".',
            $ok ? null : 'No .env do servidor: APP_NAME=ExiboMais');
    }

    protected static function environment(bool $production): array
    {
        $debug = (bool) config('app.debug');

        if ($production && ! $debug) {
            return static::result('environment', 'Modo produção', self::OK, 'APP_ENV=production e APP_DEBUG=false.');
        }

        return static::result('environment', 'Modo produção', $production ? self::PROBLEM : self::WARNING,
            $debug
                ? 'APP_DEBUG está ligado: em caso de erro, a página mostra detalhes do sistema para qualquer visitante.'
                : 'APP_ENV não está como production.',
            'No .env do servidor: APP_ENV=production e APP_DEBUG=false');
    }

    protected static function https(): array
    {
        $url = (string) config('app.url');
        $configured = Str::startsWith($url, 'https://');
        $secure = app()->runningInConsole() ? $configured : request()->isSecure();

        if ($configured && $secure) {
            return static::result('https', 'HTTPS', self::OK, "Site em {$url} com conexão segura.");
        }

        return static::result('https', 'HTTPS', self::PROBLEM,
            ! $configured
                ? "APP_URL está como \"{$url}\" (sem https). Links dos e-mails e do WhatsApp saem errados."
                : 'APP_URL usa https, mas esta página foi aberta sem conexão segura.',
            'Ative o SSL (Let\'s Encrypt) no painel da hospedagem e use APP_URL=https://exibomais.com.br no .env. Se o site estiver atrás de proxy/CDN (ex.: Cloudflare), configure o "trusted proxies" do Laravel.');
    }

    protected static function scheduler(): array
    {
        $last = null;

        try {
            $value = Cache::get(self::HEARTBEAT_KEY);
            $last = $value ? Carbon::parse($value) : null;
        } catch (Throwable) {
            // Cache indisponível: tratado como "nunca rodou".
        }

        if ($last && $last->gt(now()->subMinutes(10))) {
            return static::result('scheduler', 'Agendador (cron)', self::OK, 'Rodou pela última vez '.$last->diffForHumans().'.');
        }

        return static::result('scheduler', 'Agendador (cron)', self::PROBLEM,
            $last
                ? 'Parou de rodar: última execução '.$last->diffForHumans().'. Avisos de fim de teste, de vitrine fora do ar e a limpeza das métricas não estão saindo.'
                : 'Nunca rodou neste servidor. Sem ele não saem os avisos de fim de teste e de vitrine fora do ar.',
            'Crie uma tarefa cron no painel da hospedagem, a cada minuto: '.static::cronLine());
    }

    protected static function mail(bool $production): array
    {
        $mailer = (string) config('mail.default');
        $from = (string) config('mail.from.address');
        $appHost = (string) parse_url((string) config('app.url'), PHP_URL_HOST);
        $fromDomain = Str::after($from, '@');

        if (in_array($mailer, ['log', 'array'], true)) {
            return static::result('mail', 'Envio de e-mails', $production ? self::PROBLEM : self::WARNING,
                "MAIL_MAILER={$mailer}: os e-mails não saem de verdade (vão para o log).",
                'Configure o SMTP da hospedagem (ou Brevo/Resend) no .env: MAIL_MAILER=smtp, MAIL_HOST, MAIL_PORT, MAIL_USERNAME, MAIL_PASSWORD, MAIL_FROM_ADDRESS.');
        }

        if ($from === '' || Str::endsWith($from, ['example.com', 'example.org'])) {
            return static::result('mail', 'Envio de e-mails', self::PROBLEM,
                "Remetente inválido: \"{$from}\".", 'No .env: MAIL_FROM_ADDRESS=nao-responda@exibomais.com.br');
        }

        if ($appHost !== '' && ! Str::endsWith($appHost, $fromDomain)) {
            return static::result('mail', 'Envio de e-mails', self::WARNING,
                "Remetente {$from} não é do domínio do site ({$appHost}). Isso aumenta a chance de cair no spam.",
                'Use um e-mail do próprio domínio em MAIL_FROM_ADDRESS e configure SPF e DKIM no DNS (a hospedagem costuma ter um assistente para isso).');
        }

        return static::result('mail', 'Envio de e-mails', self::OK, "Enviando por {$mailer} como {$from}.");
    }

    protected static function storageLink(): array
    {
        $link = public_path('storage');
        $exists = is_link($link) || is_dir($link);

        return static::result('storage_link', 'Imagens enviadas (storage:link)', $exists ? self::OK : self::PROBLEM,
            $exists ? 'A pasta pública de imagens está ligada.' : 'A pasta public/storage não existe: fotos de produtos, logos e banners não aparecem.',
            $exists ? null : 'No terminal do servidor: php artisan storage:link (se der erro de função desabilitada: php -d disable_functions= artisan storage:link).');
    }

    protected static function writable(): array
    {
        $paths = [storage_path('app/public'), storage_path('framework/cache'), storage_path('logs'), base_path('bootstrap/cache')];
        $blocked = array_values(array_filter($paths, fn ($p) => ! is_writable($p)));

        return static::result('writable', 'Permissão de escrita', $blocked === [] ? self::OK : self::PROBLEM,
            $blocked === [] ? 'As pastas de upload, cache e logs aceitam gravação.' : 'Sem permissão de escrita em: '.implode(', ', $blocked),
            $blocked === [] ? null : 'Ajuste as permissões dessas pastas para 775 no gerenciador de arquivos da hospedagem.');
    }

    protected static function asaas(bool $production): array
    {
        $key = (string) config('services.asaas.key');
        $url = (string) config('services.asaas.url');
        $token = (string) config('services.asaas.webhook_token');
        $sandbox = Str::contains($url, 'sandbox');

        if ($key === '' || $token === '') {
            return static::result('asaas', 'Asaas (assinaturas)', self::PROBLEM,
                $key === '' ? 'ASAAS_API_KEY não configurada: os lojistas não conseguem assinar.' : 'ASAAS_WEBHOOK_TOKEN não configurado: os avisos de pagamento são recusados.',
                'No .env: ASAAS_API_KEY, ASAAS_URL e ASAAS_WEBHOOK_TOKEN (o mesmo token cadastrado no webhook do Asaas).');
        }

        if ($production && $sandbox) {
            return static::result('asaas', 'Asaas (assinaturas)', self::PROBLEM,
                'O site está em produção, mas usando o sandbox do Asaas: as cobranças não são reais.',
                'No .env: ASAAS_URL=https://api.asaas.com/v3 e a ASAAS_API_KEY de produção. Cadastre também o webhook na conta de produção.');
        }

        return static::result('asaas', 'Asaas (assinaturas)', $sandbox ? self::WARNING : self::OK,
            $sandbox ? 'Usando o sandbox (ambiente de testes).' : 'Usando o Asaas de produção. Webhook: '.url('webhooks/asaas'),
            $sandbox ? 'Para cobrar de verdade, troque para a URL e a chave de produção.' : null);
    }

    protected static function push(): array
    {
        $label = 'Push de pedido novo';

        if (! class_exists(\Minishlink\WebPush\WebPush::class)) {
            return static::result('push', $label, self::WARNING,
                'O pacote de push não está instalado: o lojista recebe o som e o aviso só com o painel aberto.',
                'No computador: composer require minishlink/web-push e envie a pasta vendor atualizada para o servidor.');
        }

        if (! PushNotifier::configured()) {
            return static::result('push', $label, self::WARNING,
                'Faltam as chaves VAPID: o botão de ativar notificações usa só o aviso local.',
                'Rode php artisan push:chaves (no servidor: php -d disable_functions= artisan push:chaves) e coloque as 3 linhas no .env.');
        }

        $devices = \App\Models\PushSubscription::query()->count();

        return static::result('push', $label, self::OK, "Configurado. Aparelhos inscritos: {$devices}.");
    }

    protected static function result(string $key, string $label, string $status, string $detail, ?string $fix = null): array
    {
        return compact('key', 'label', 'status', 'detail', 'fix');
    }
}
