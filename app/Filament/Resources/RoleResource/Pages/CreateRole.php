<?php

namespace App\Filament\Resources\RoleResource\Pages;

use App\Filament\Resources\RoleResource;
use Filament\Resources\Pages\CreateRecord;

class CreateRole extends CreateRecord
{
    protected static bool $canCreateAnother = false;

    protected static string $resource = RoleResource::class;

    /**
     * @var array<int, string>
     */
    protected array $selectedPermissionNames = [];

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $this->selectedPermissionNames = RoleResource::selectedPermissionNames(
            $data['permission_groups'] ?? [],
        );

        unset($data['permission_groups']);

        return $data;
    }

    protected function afterCreate(): void
    {
        RoleResource::syncSelectedPermissions($this->record, $this->selectedPermissionNames);
    }
}
