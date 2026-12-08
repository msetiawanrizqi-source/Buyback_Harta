<?php

namespace App\Filament\Resources\BuybackItemResource\Pages;

use App\Filament\Resources\BuybackItemResource;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditBuybackItem extends EditRecord
{
    protected static string $resource = BuybackItemResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\DeleteAction::make(),
        ];
    }
}
