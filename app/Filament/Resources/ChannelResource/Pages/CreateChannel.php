<?php

namespace App\Filament\Resources\ChannelResource\Pages;

use App\Filament\Resources\ChannelResource;
use App\Filament\Resources\Pages\CreateResourceRecord;

class CreateChannel extends CreateResourceRecord
{
    protected static string $resource = ChannelResource::class;

    protected static bool $canCreateAnother = false;
}
