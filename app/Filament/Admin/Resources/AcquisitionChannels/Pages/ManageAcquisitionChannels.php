<?php

namespace App\Filament\Admin\Resources\AcquisitionChannels\Pages;

use App\Filament\Admin\Pages\AcquisitionReport;
use App\Filament\Admin\Resources\AcquisitionChannels\AcquisitionChannelResource;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageAcquisitionChannels extends ManageRecords
{
    protected static string $resource = AcquisitionChannelResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('report')
                ->label('Ver origem dos cadastros')
                ->color('gray')
                ->url(AcquisitionReport::getUrl()),
            CreateAction::make()->label('Novo canal'),
        ];
    }
}
