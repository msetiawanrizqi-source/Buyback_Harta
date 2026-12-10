<?php

namespace App\Filament\Resources\ChannelResource\Pages;

use App\Filament\Resources\ChannelResource;
use App\Models\Channel;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class EditChannel extends EditRecord
{
    protected static string $resource = ChannelResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\DeleteAction::make(),
        ];
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        $data['department_assignments'] = ChannelResource::departmentAssignmentsForForm($this->record);

        return $data;
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        $assignments = ChannelResource::departmentAssignmentsForSync($data['department_assignments'] ?? []);
        unset($data['department_assignments']);

        return DB::transaction(function () use ($record, $data, $assignments): Channel {
            $record->update($data);
            $record->departments()->sync($assignments);

            return $record;
        });
    }
}
