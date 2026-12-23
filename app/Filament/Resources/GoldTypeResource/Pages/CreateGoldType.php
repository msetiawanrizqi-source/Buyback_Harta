<?php

namespace App\Filament\Resources\GoldTypeResource\Pages;

use App\Filament\Resources\GoldTypeResource;
use App\Filament\Resources\Pages\CreateResourceRecord;

class CreateGoldType extends CreateResourceRecord
{
    protected static string $resource = GoldTypeResource::class;

    protected static bool $canCreateAnother = false;
}
