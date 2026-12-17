<?php

use App\Models\Product;
use App\Models\SiteVisit;
use App\Models\StorefrontEvent;
use App\Models\User;
use App\Support\ImageThumbs;
use App\Support\PushNotifier;
use App\Support\ServerChecks;
use App\Support\SubscriptionMailer;
use App\Support\WeeklySummary;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schedule;
use Minishlink\WebPush\VAPID;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('exibomais:miniaturas {--todas : Recria também as que já existem}', function () {
    $criadas = 0;

    Product::query()->whereNotNull('images')->chunkById(100, function ($products) use (&$criadas) {
        foreach ($products as $product) {
            foreach ($product->images ?? [] as $path) {
                if ($this->option('todas') || ! ImageThumbs::exists($path)) {
                    $criadas += ImageThumbs::generate($path) ? 1 : 0;
                }
            }
        }
    });

    $this->info("Miniaturas criadas: {$criadas}");
})->purpose('Gera as miniaturas das fotos dos produtos')->setAliases(['provador:miniaturas']); // nome antigo continua funcionando

// Apaga eventos da vitrine e visitas do site com mais de 13 meses (precisa do agendador: php artisan schedule:run no cron).
Schedule::command('model:prune', ['--model' => [StorefrontEvent::class, SiteVisit::class]])->daily();

Artisan::command('exibomais:avisos-assinatura', function () {
    $sent = SubscriptionMailer::checkAll();

    $this->info($sent === []
        ? 'Nenhum aviso para enviar.'
        : 'Avisos enviados: '.collect($sent)->map(fn ($n, $type) => "{$type}: {$n}")->implode(', '));
})->purpose('Envia os e-mails de fim do teste, atraso e vitrine fora do ar')->setAliases(['provador:avisos-assinatura']); // nome antigo continua funcionando

// Avisos da assinatura, todo dia às 9h (horário de Brasília).
Schedule::command('exibomais:avisos-assinatura')->dailyAt('09:00')->timezone('America/Sao_Paulo');

Artisan::command('lojas:resumo-semanal
    {--loja= : Envia só para a loja com este endereço (slug)}
    {--forcar : Envia mesmo se a loja já recebeu nesta semana ou não teve movimento}', function () {
    $sent = WeeklySummary::sendAll((bool) $this->option('forcar'), $this->option('loja') ?: null);

    $this->info('Resumos enviados: '.count($sent));

    if ($sent !== []) {
        $this->table(['Loja', 'Endereço', 'E-mails'], array_map(
            fn (array $row) => [$row['store'], $row['slug'], implode(', ', $row['emails'])],
            $sent
        ));
    }
})->purpose('Envia o resumo semanal por e-mail para os lojistas');

// Resumo semanal, toda segunda às 8h (horário de Brasília).
Schedule::command('lojas:resumo-semanal')->weeklyOn(1, '08:00')->timezone('America/Sao_Paulo');

Artisan::command('push:chaves', function () {
    if (! class_exists(VAPID::class)) {
        $this->error('Instale o pacote antes: composer require minishlink/web-push');

        return 1;
    }

    try {
        $keys = VAPID::createVapidKeys();
    } catch (Throwable $e) {
        $this->error('O OpenSSL do PHP não conseguiu criar as chaves ('.$e->getMessage().').');

        if (PHP_OS_FAMILY === 'Windows') {
            $cnf = PushNotifier::findOpenSslConfig() ?? 'C:\\caminho\\para\\openssl.cnf';
            $this->line('No Windows, o PHP precisa saber onde está o openssl.cnf. No mesmo terminal, rode:');
            $this->line('  set OPENSSL_CONF='.$cnf.'   (PowerShell: $env:OPENSSL_CONF="'.$cnf.'")');
            $this->line('  php artisan push:chaves');
        }

        $this->line('Ou gere as chaves direto no servidor: php -d disable_functions= artisan push:chaves');

        return 1;
    }

    $this->info('Coloque estas linhas no .env:');
    $this->line('VAPID_PUBLIC_KEY='.$keys['publicKey']);
    $this->line('VAPID_PRIVATE_KEY='.$keys['privateKey']);
    $this->line('VAPID_SUBJECT=mailto:suporte@'.(parse_url((string) config('app.url'), PHP_URL_HOST) ?: 'exibomais.com.br'));
    $this->warn('Atenção: trocar as chaves depois invalida as inscrições já feitas (cada pessoa precisa ativar de novo).');
})->purpose('Gera as chaves VAPID do push notification');

Artisan::command('push:testar {email : E-mail de quem ativou as notificações}', function (string $email) {
    $user = User::where('email', $email)->first();

    if (! $user) {
        $this->error('Usuário não encontrado.');

        return 1;
    }

    if (! PushNotifier::configured()) {
        $this->error('Push não configurado: instale minishlink/web-push e preencha VAPID_PUBLIC_KEY e VAPID_PRIVATE_KEY.');

        return 1;
    }

    $devices = $user->pushSubscriptions()->count();
    $notifier = app(PushNotifier::class);
    $sent = $notifier->test($user);

    $this->info("Aparelhos inscritos: {$devices} · Enviados: {$sent}");

    if ($notifier->lastError()) {
        $this->error('Motivo da falha: '.$notifier->lastError());
    }
})->purpose('Envia um push de teste para os aparelhos de um usuário');

// Sinal de vida do agendador: a página "Status do servidor" confere se o cron está rodando.
Schedule::call(fn () => Cache::forever(ServerChecks::HEARTBEAT_KEY, now()->toIso8601String()))
    ->everyMinute()
    ->name('agendador-sinal-de-vida');
