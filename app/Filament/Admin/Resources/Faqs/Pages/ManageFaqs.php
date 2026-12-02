<?php

namespace App\Filament\Admin\Resources\Faqs\Pages;

use App\Filament\Admin\Resources\Faqs\FaqResource;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageFaqs extends ManageRecords
{
    protected static string $resource = FaqResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('home')
                ->label('Ver na página inicial')
                ->color('gray')
                ->url(route('site.home').'#duvidas', shouldOpenInNewTab: true),
            CreateAction::make()->label('Nova pergunta'),
        ];
    }
}
