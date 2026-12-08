<?php

namespace App\Filament\Resources\UserResource\Pages;

use App\Filament\Resources\Pages\ListResourceRecords;
use App\Filament\Resources\UserResource;
use Filament\Actions;

class ListUsers extends ListResourceRecords
{
    protected static string $resource = UserResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make(),
        ];
    }
}
