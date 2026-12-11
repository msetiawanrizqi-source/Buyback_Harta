<?php

namespace App\Filament\Widgets;

use App\Models\Channel;
use App\Models\Department;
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

    protected function scopeDashboardQueryToDepartment(Builder $query, ?string $relationship): Builder
    {
        $departmentId = $this->dashboardDepartmentFilterId();

        if ($departmentId === null && $this->isDashboardAdministrator()) {
            return $query;
        }

        if ($departmentId === null || $departmentId < 1) {
            return $query->whereKey([]);
        }

        if (! Department::query()->whereKey($departmentId)->where('status', 'active')->exists()) {
            return $query->whereKey([]);
        }

        $scopeTransaction = fn (Builder $transactionQuery): Builder => $transactionQuery
            ->where(function (Builder $transactionQuery) use ($departmentId): void {
                $transactionQuery->where('department_id', $departmentId)
                    ->orWhere(function (Builder $transactionQuery) use ($departmentId): void {
                        $transactionQuery->whereNull('department_id')
                            ->whereHas(
                                'creator',
                                fn (Builder $creatorQuery): Builder => $creatorQuery
                                    ->where('department_id', $departmentId),
                            );
                    });
            });

        return $relationship === null
            ? $scopeTransaction($query)
            : $query->whereHas($relationship, $scopeTransaction);
    }

    protected function scopeDashboardQueryToChannel(Builder $query, ?string $relationship): Builder
    {
        $channelId = property_exists($this, 'filters')
            ? ($this->filters['channel_id'] ?? null)
            : null;

        if (blank($channelId)) {
            return $query;
        }

        if (! is_numeric($channelId) || (int) $channelId < 1) {
            return $query->whereKey([]);
        }

        $departmentId = $this->dashboardDepartmentFilterId();
        $channelOptions = ($departmentId !== null && $departmentId < 1)
            ? []
            : $this->dashboardChannelOptions($departmentId);

        if (! array_key_exists((int) $channelId, $channelOptions)) {
            return $query->whereKey([]);
        }

        return $relationship === null
            ? $query->where('channel_id', (int) $channelId)
            : $query->whereHas(
                $relationship,
                fn (Builder $transactionQuery): Builder => $transactionQuery
                    ->where('channel_id', (int) $channelId),
            );
    }

    /**
     * @return array<int, string>
     */
    protected function dashboardDepartmentOptions(): array
    {
        $roleTable = config('permission.table_names.roles');

        return Department::query()
            ->where('status', 'active')
            ->where(function (Builder $departmentQuery) use ($roleTable): void {
                $departmentQuery
                    ->whereDoesntHave('users')
                    ->orWhereHas('users', function (Builder $usersQuery) use ($roleTable): void {
                        $usersQuery
                            ->whereDoesntHave('roles', fn (Builder $rolesQuery): Builder => $rolesQuery
                                ->where("{$roleTable}.status", 'active')
                                ->whereIn("{$roleTable}.name", self::DASHBOARD_ADMIN_ROLE_NAMES))
                            ->whereDoesntHave('role', fn (Builder $roleQuery): Builder => $roleQuery
                                ->where('status', 'active')
                                ->whereIn('role_name', self::DASHBOARD_ADMIN_ROLE_NAMES));
                    });
            })
            ->orderBy('department_name')
            ->pluck('department_name', 'department_id')
            ->all();
    }

    /**
     * @return array<int, string>
     */
    protected function dashboardChannelOptions(mixed $selectedDepartmentId = null): array
    {
        $departmentId = $this->isDashboardAdministrator()
            ? (blank($selectedDepartmentId) ? null : $selectedDepartmentId)
            : auth()->user()?->department_id;

        if ($departmentId === null) {
            return [];
        }

        if ($departmentId !== null && (! is_numeric($departmentId) || (int) $departmentId < 1)) {
            return [];
        }

        if (
            $departmentId !== null
            && ! Department::query()->whereKey((int) $departmentId)->where('status', 'active')->exists()
        ) {
            return [];
        }

        return Channel::query()
            ->where('status', 'active')
            ->whereHas('departments', fn (Builder $query): Builder => $query
                ->when(
                    $departmentId !== null,
                    fn (Builder $query): Builder => $query->where('departments.department_id', (int) $departmentId),
                )
                ->where('departments.status', 'active')
                ->where('channel_department.status', 'active'))
            ->orderBy('channel_name')
            ->pluck('channel_name', 'channel_id')
            ->all();
    }

    protected function dashboardDepartmentFilterId(): ?int
    {
        $departmentId = $this->isDashboardAdministrator()
            ? (property_exists($this, 'filters') ? ($this->filters['department_id'] ?? null) : null)
            : auth()->user()?->department_id;

        if (blank($departmentId)) {
            return $this->isDashboardAdministrator() ? null : 0;
        }

        return is_numeric($departmentId) && (int) $departmentId > 0
            ? (int) $departmentId
            : 0;
    }
}
