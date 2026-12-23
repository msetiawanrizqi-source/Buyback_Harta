<?php

namespace App\Filament\Resources\UserResource\Pages;

use App\Filament\Resources\Pages\CreateResourceRecord;
use App\Filament\Resources\UserResource;

class CreateUser extends CreateResourceRecord
{
    protected static bool $canCreateAnother = false;

    protected static string $resource = UserResource::class;
}
