<?php

namespace App\Filament\Painel\Resources\Coupons\Pages;

use App\Filament\Painel\Resources\Coupons\CouponResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageCoupons extends ManageRecords
{
    protected static string $resource = CouponResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('Novo cupom'),
        ];
    }
}
