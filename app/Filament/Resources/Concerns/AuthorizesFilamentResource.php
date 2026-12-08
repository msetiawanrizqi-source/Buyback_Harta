<?php

namespace App\Filament\Resources\Concerns;

use Illuminate\Database\Eloquent\Model;

trait AuthorizesFilamentResource
{
    public static function canViewAny(): bool
    {
        return auth()->user()?->can(static::$permissionPrefix.'.view') ?? false;
    }

    public static function canCreate(): bool
    {
        return auth()->user()?->can(static::$permissionPrefix.'.create') ?? false;
    }

    public static function canEdit(Model $record): bool
    {
        return auth()->user()?->can(static::$permissionPrefix.'.update') ?? false;
    }

    public static function canDelete(Model $record): bool
    {
        return auth()->user()?->can(static::$permissionPrefix.'.delete') ?? false;
    }

    public static function canDeleteAny(): bool
    {
        return auth()->user()?->can(static::$permissionPrefix.'.delete') ?? false;
    }

    public static function canView(Model $record): bool
    {
        return auth()->user()?->can(static::$permissionPrefix.'.view') ?? false;
    }
}
