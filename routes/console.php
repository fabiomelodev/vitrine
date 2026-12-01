<?php

use App\Models\Product;
use App\Models\StorefrontEvent;
use App\Support\ServerChecks;
use App\Support\SubscriptionMailer;
use App\Support\WeeklySummary;
use App\Support\ImageThumbs;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('provador:miniaturas {--todas : Recria também as que já existem}', function () {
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
})->purpose('Gera as miniaturas das fotos dos produtos');

// Apaga eventos da vitrine com mais de 13 meses (precisa do agendador: php artisan schedule:run no cron).
Schedule::command('model:prune', ['--model' => [StorefrontEvent::class]])->daily();

Artisan::command('provador:avisos-assinatura', function () {
    $sent = SubscriptionMailer::checkAll();

    $this->info($sent === []
        ? 'Nenhum aviso para enviar.'
        : 'Avisos enviados: '.collect($sent)->map(fn ($n, $type) => "{$type}: {$n}")->implode(', '));
})->purpose('Envia os e-mails de fim do teste, atraso e vitrine fora do ar');

// Avisos da assinatura, todo dia às 9h (horário de Brasília).
Schedule::command('provador:avisos-assinatura')->dailyAt('09:00')->timezone('America/Sao_Paulo');

Artisan::command('lojas:resumo-semanal', function () {
    $this->info('Resumos enviados: '.WeeklySummary::sendAll());
})->purpose('Envia o resumo semanal por e-mail para os lojistas');

// Resumo semanal, toda segunda às 8h (horário de Brasília).
Schedule::command('lojas:resumo-semanal')->weeklyOn(1, '08:00')->timezone('America/Sao_Paulo');

// Sinal de vida do agendador: a página "Status do servidor" confere se o cron está rodando.
Schedule::call(fn () => Cache::forever(ServerChecks::HEARTBEAT_KEY, now()->toIso8601String()))
    ->everyMinute()
    ->name('agendador-sinal-de-vida');
