<?php

namespace App\Filament\Widgets;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

trait ScopesDashboardDataByDepartment
{
    private const DASHBOARD_ADMIN_ROLE_NAMES = ['Admin', 'Administrator'];

    protected function isDashboardAdministrator(): bool
    {
        $user = auth()->user();

        if (! $user instanceof User) {
            return false;
        }

        $roleTable = config('permission.table_names.roles');
        $hasActiveAdministratorRole = $user->roles()
            ->where("{$roleTable}.status", 'active')
            ->whereIn("{$roleTable}.name", self::DASHBOARD_ADMIN_ROLE_NAMES)
            ->exists();
        $legacyRole = $user->role;

        return $hasActiveAdministratorRole
            || (
                $legacyRole?->status === 'active'
                && in_array($legacyRole->role_name, self::DASHBOARD_ADMIN_ROLE_NAMES, true)
            );
    }

    protected function scopeDashboardQueryToDepartment(Builder $query, string $relationship): Builder
    {
        if ($this->isDashboardAdministrator()) {
            return $query;
        }

        $departmentId = auth()->user()?->department_id;

        if ($departmentId === null) {
            return $query->whereKey([]);
        }

        return $query->whereHas(
            $relationship,
            fn (Builder $query): Builder => $query->where('department_id', $departmentId),
        );
    }
}
