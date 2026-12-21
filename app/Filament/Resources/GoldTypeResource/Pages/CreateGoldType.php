<?php

namespace App\Filament\Resources\GoldTypeResource\Pages;

use App\Filament\Resources\GoldTypeResource;
use Filament\Resources\Pages\CreateRecord;

class CreateGoldType extends CreateRecord
{
    protected static string $resource = GoldTypeResource::class;

    protected static bool $canCreateAnother = false;
}
