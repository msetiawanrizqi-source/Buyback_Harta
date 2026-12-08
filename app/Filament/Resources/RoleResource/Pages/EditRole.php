<?php

namespace App\Filament\Resources\RoleResource\Pages;

use App\Filament\Resources\RoleResource;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditRole extends EditRecord
{
    protected static string $resource = RoleResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\DeleteAction::make(),
        ];
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        $data['permission_groups'] = RoleResource::permissionSelectionsForRole($this->record);

        return $data;
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        $this->selectedPermissionNames = RoleResource::selectedPermissionNames(
            $data['permission_groups'] ?? [],
        );

        unset($data['permission_groups']);

        return $data;
    }

    /**
     * @var array<int, string>
     */
    protected array $selectedPermissionNames = [];

    protected function afterSave(): void
    {
        RoleResource::syncSelectedPermissions($this->record, $this->selectedPermissionNames);
    }
}
