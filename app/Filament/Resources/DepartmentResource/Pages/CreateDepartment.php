<?php

namespace App\Filament\Resources\DepartmentResource\Pages;

use App\Filament\Resources\DepartmentResource;
use App\Filament\Resources\Pages\CreateResourceRecord;

class CreateDepartment extends CreateResourceRecord
{
    protected static bool $canCreateAnother = false;

    protected static string $resource = DepartmentResource::class;
}
