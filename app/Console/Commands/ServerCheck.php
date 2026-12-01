<?php

namespace App\Console\Commands;

use App\Support\ServerChecks;
use Illuminate\Console\Command;

class ServerCheck extends Command
{
    protected $signature = 'servidor:verificar';

    protected $description = 'Confere a configuração do servidor (cron, e-mail, HTTPS, imagens e Asaas)';

    public function handle(): int
    {
        $checks = ServerChecks::run();
        $icons = [ServerChecks::OK => '✓ OK', ServerChecks::WARNING => '! Atenção', ServerChecks::PROBLEM => '✗ Corrigir'];

        $this->table(['Item', 'Resultado', 'Detalhes / como resolver'], array_map(fn ($c) => [
            $c['label'],
            $icons[$c['status']],
            $c['detail'].($c['fix'] ? ' → '.$c['fix'] : ''),
        ], $checks));

        $this->line('Linha do cron: '.ServerChecks::cronLine());

        return ServerChecks::summary($checks) === ServerChecks::PROBLEM ? self::FAILURE : self::SUCCESS;
    }
}
