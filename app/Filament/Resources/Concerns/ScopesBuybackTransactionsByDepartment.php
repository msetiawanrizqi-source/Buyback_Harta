<?php

namespace App\Filament\Resources\Concerns;

use App\Models\BuybackTransaction;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

trait ScopesBuybackTransactionsByDepartment
{
    /**
     * @param  Builder<BuybackTransaction>  $query
     * @return Builder<BuybackTransaction>
     */
    protected static function scopeBuybackTransactionsToDepartment(Builder $query): Builder
    {
        $user = auth()->user();

        if (! $user instanceof User) {
            return $query->whereKey([]);
        }

        $roleTable = config('permission.table_names.roles');
        $hasActiveAdministratorRole = $user->roles()
            ->where("{$roleTable}.status", 'active')
            ->whereIn("{$roleTable}.name", ['Admin', 'Administrator'])
            ->exists();
        $legacyRole = $user->role;
        $hasActiveLegacyAdministratorRole = $legacyRole?->status === 'active'
            && in_array($legacyRole->role_name, ['Admin', 'Administrator'], true);

        if ($hasActiveAdministratorRole || $hasActiveLegacyAdministratorRole) {
            return $query;
        }

        if ($user->department_id === null) {
            return $query->whereKey([]);
        }

        return $query->where(function (Builder $query) use ($user): void {
            $query->where('department_id', $user->department_id)
                ->orWhere(function (Builder $query) use ($user): void {
                    $query->whereNull('department_id')
                        ->whereHas(
                            'creator',
                            fn (Builder $query): Builder => $query->where('department_id', $user->department_id),
                        );
                });
        });
    }
}
