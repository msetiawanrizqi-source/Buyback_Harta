<?php

namespace App\Filament\Resources\GoldTypeResource\Pages;

use App\Filament\Resources\GoldTypeResource;
use App\Filament\Resources\Pages\ListResourceRecords;
use Filament\Actions;

class ListGoldTypes extends ListResourceRecords
{
    protected static string $resource = GoldTypeResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make(),
        ];
    }
}
