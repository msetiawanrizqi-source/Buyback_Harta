<?php

use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->unsignedBigInteger('role_id')->nullable()->change();
        });

        DB::transaction(function (): void {
            $now = now();

            foreach (DB::table('roles')->orderBy('role_id')->get() as $legacyRole) {
                DB::table('access_roles')->updateOrInsert(
                    ['name' => $legacyRole->role_name, 'guard_name' => 'web'],
                    [
                        'description' => $legacyRole->description,
                        'status' => $legacyRole->status,
                        'created_at' => $legacyRole->created_at ?? $now,
                        'updated_at' => $now,
                    ],
                );
            }

            foreach (DB::table('permissions')->orderBy('permission_id')->get() as $legacyPermission) {
                DB::table('access_permissions')->updateOrInsert(
                    ['name' => $legacyPermission->permission_code, 'guard_name' => 'web'],
                    [
                        'display_name' => $legacyPermission->permission_name,
                        'description' => $legacyPermission->description,
                        'created_at' => $legacyPermission->created_at ?? $now,
                        'updated_at' => $now,
                    ],
                );
            }

            $legacyRolePermissions = DB::table('role_permissions')
                ->join('roles', 'roles.role_id', '=', 'role_permissions.role_id')
                ->join('permissions', 'permissions.permission_id', '=', 'role_permissions.permission_id')
                ->select('roles.role_name', 'permissions.permission_code')
                ->get();

            foreach ($legacyRolePermissions as $assignment) {
                $roleId = DB::table('access_roles')
                    ->where('name', $assignment->role_name)
                    ->where('guard_name', 'web')
                    ->value('id');
                $permissionId = DB::table('access_permissions')
                    ->where('name', $assignment->permission_code)
                    ->where('guard_name', 'web')
                    ->value('id');

                DB::table('access_role_has_permissions')->insertOrIgnore([
                    'role_id' => $roleId,
                    'permission_id' => $permissionId,
                ]);
            }

            DB::table('users')
                ->join('roles', 'roles.role_id', '=', 'users.role_id')
                ->select('users.user_id', 'roles.role_name')
                ->chunkById(500, function ($legacyUserRoles): void {
                    foreach ($legacyUserRoles as $assignment) {
                        $roleId = DB::table('access_roles')
                            ->where('name', $assignment->role_name)
                            ->where('guard_name', 'web')
                            ->value('id');

                        DB::table('access_model_has_roles')->insertOrIgnore([
                            'role_id' => $roleId,
                            'model_type' => User::class,
                            'model_id' => $assignment->user_id,
                        ]);
                    }
                }, 'users.user_id', 'user_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Keep copied assignments and nullable legacy role IDs for safe rollback.
    }
};
