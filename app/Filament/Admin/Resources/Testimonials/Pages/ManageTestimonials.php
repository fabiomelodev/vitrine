<?php

namespace App\Filament\Admin\Resources\Testimonials\Pages;

use App\Filament\Admin\Resources\Testimonials\TestimonialResource;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageTestimonials extends ManageRecords
{
    protected static string $resource = TestimonialResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('home')
                ->label('Ver na página inicial')
                ->color('gray')
                ->url(route('site.home').'#depoimentos', shouldOpenInNewTab: true),
            CreateAction::make()->label('Novo depoimento'),
        ];
    }
}
