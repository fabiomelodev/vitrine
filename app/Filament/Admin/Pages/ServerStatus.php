<?php

namespace App\Filament\Admin\Pages;

use App\Support\ServerChecks;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;

/**
 * Status do servidor: confere a configuração de produção e mostra como corrigir.
 */
class ServerStatus extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedServerStack;

    protected static ?string $navigationLabel = 'Status do servidor';

    protected static ?string $title = 'Status do servidor';

    protected static ?string $slug = 'status-do-servidor';

    protected static ?int $navigationSort = 101;

    protected string $view = 'filament.admin.pages.server-status';

    protected function getViewData(): array
    {
        $checks = ServerChecks::run();

        return [
            'checks' => $checks,
            'summary' => ServerChecks::summary($checks),
            'cronLine' => ServerChecks::cronLine(),
        ];
    }
}
