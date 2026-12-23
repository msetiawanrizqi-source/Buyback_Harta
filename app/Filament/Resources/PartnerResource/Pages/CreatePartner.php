<?php

namespace App\Filament\Resources\PartnerResource\Pages;

use App\Filament\Resources\Pages\CreateResourceRecord;
use App\Filament\Resources\PartnerResource;
use Illuminate\Database\Eloquent\Model;

class CreatePartner extends CreateResourceRecord
{
    protected static string $resource = PartnerResource::class;

    protected static bool $canCreateAnother = false;

    protected function handleRecordCreation(array $data): Model
    {
        return PartnerResource::addDepartmentChannels(
            (int) $data['department_id'],
            $data['channel_ids'],
        );
    }
}
