<?php

namespace App\Filament\Resources\ChannelResource\Pages;

use App\Filament\Resources\ChannelResource;
use App\Models\Channel;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class CreateChannel extends CreateRecord
{
    protected static string $resource = ChannelResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        $assignments = ChannelResource::departmentAssignmentsForSync($data['department_assignments'] ?? []);
        unset($data['department_assignments']);

        return DB::transaction(function () use ($data, $assignments): Channel {
            $channel = Channel::query()->create($data);
            $channel->departments()->sync($assignments);

            return $channel;
        });
    }
}
