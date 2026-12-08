<?php

namespace App\Filament\Resources\GoldTypeResource\Pages;

use App\Filament\Resources\GoldTypeResource;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditGoldType extends EditRecord
{
    protected static string $resource = GoldTypeResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\DeleteAction::make(),
        ];
    }
}
