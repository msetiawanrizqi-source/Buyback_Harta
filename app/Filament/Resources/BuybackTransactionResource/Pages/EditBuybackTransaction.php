<?php

namespace App\Filament\Resources\BuybackTransactionResource\Pages;

use App\Filament\Resources\BuybackTransactionResource;
use App\Models\BuybackTransaction;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditBuybackTransaction extends EditRecord
{
    protected static string $resource = BuybackTransactionResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\DeleteAction::make()
                ->visible(fn (BuybackTransaction $record): bool => $record->canBeDeleted())
                ->using(fn (BuybackTransaction $record): bool => $record->deleteIfUnused()),
        ];
    }
}
