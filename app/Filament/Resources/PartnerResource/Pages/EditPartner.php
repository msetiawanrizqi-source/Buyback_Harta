<?php

namespace App\Filament\Resources\PartnerResource\Pages;

use App\Filament\Resources\PartnerResource;
use App\Models\ChannelDepartment;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditPartner extends EditRecord
{
    protected static string $resource = PartnerResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\DeleteAction::make()
                ->visible(fn (ChannelDepartment $record): bool => PartnerResource::canDeleteDepartmentChannels(
                    (int) $record->department_id,
                ))
                ->action(fn (ChannelDepartment $record) => PartnerResource::deleteDepartmentChannels($record->department_id))
                ->successRedirectUrl(PartnerResource::getUrl('index')),
        ];
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        $data['channel_ids'] = ChannelDepartment::query()
            ->where('department_id', $this->record->department_id)
            ->orderBy('channel_id')
            ->pluck('channel_id')
            ->all();
        $data['inactive_channel_ids'] = ChannelDepartment::query()
            ->where('department_id', $this->record->department_id)
            ->where('status', 'inactive')
            ->orderBy('channel_id')
            ->pluck('channel_id')
            ->all();

        return $data;
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        if (! $record instanceof ChannelDepartment) {
            abort(404);
        }

        return PartnerResource::syncDepartmentChannels(
            (int) $record->department_id,
            $data['channel_ids'],
            $data['inactive_channel_ids'] ?? [],
        );
    }
}
