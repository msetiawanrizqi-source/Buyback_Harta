<?php

namespace App\Filament\Resources\RoleResource\Pages;

use App\Filament\Resources\Pages\ListResourceRecords;
use App\Filament\Resources\RoleResource;
use Filament\Actions;

class ListRoles extends ListResourceRecords
{
    protected static string $resource = RoleResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make(),
        ];
    }
}
