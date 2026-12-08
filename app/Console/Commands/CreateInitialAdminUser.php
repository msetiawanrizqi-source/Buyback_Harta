<?php

namespace App\Console\Commands;

use App\Models\AccessRole;
use App\Models\Department;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\PermissionRoleSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class CreateInitialAdminUser extends Command
{
    protected $signature = 'app:create-initial-admin-user';

    protected $description = 'Create the first administrator account for the Filament panel';

    public function handle(): int
    {
        if (User::query()->exists()) {
            $this->error('Administrator awal hanya dapat dibuat saat belum ada pengguna.');

            return self::FAILURE;
        }

        $fullName = trim((string) $this->ask('Nama lengkap'));
        $email = mb_strtolower(trim((string) $this->ask('Email')));
        $departmentName = trim((string) $this->ask('Nama departemen', 'Operasional'));

        if (
            $fullName === ''
            || mb_strlen($fullName) > 150
            || ! filter_var($email, FILTER_VALIDATE_EMAIL)
            || mb_strlen($email) > 191
            || $departmentName === ''
            || mb_strlen($departmentName) > 100
        ) {
            $this->error('Nama, email, atau departemen tidak valid.');

            return self::FAILURE;
        }

        if (User::query()->where('email', $email)->exists()) {
            $this->error('Email tersebut sudah digunakan.');

            return self::FAILURE;
        }

        $password = (string) $this->secret('Password admin (minimal 12 karakter)');
        $passwordConfirmation = (string) $this->secret('Ulangi password admin');

        if (mb_strlen($password) < 12 || $password !== $passwordConfirmation) {
            $this->error('Password harus minimal 12 karakter dan kedua input harus sama.');

            return self::FAILURE;
        }

        $created = DB::transaction(function () use ($fullName, $email, $departmentName, $password): bool {
            if (User::query()->exists()) {
                return false;
            }

            app(PermissionRoleSeeder::class)->run();

            $department = Department::query()->updateOrCreate(
                ['department_name' => $departmentName],
                ['status' => 'active'],
            );
            $role = Role::query()->updateOrCreate(
                ['role_name' => 'Administrator'],
                [
                    'description' => 'Administrator aplikasi',
                    'status' => 'active',
                ],
            );
            $accessRole = AccessRole::findOrCreate('Administrator', 'web');
            $accessRole->forceFill([
                'description' => 'Administrator aplikasi',
                'status' => 'active',
            ])->save();

            $user = User::query()->create([
                'department_id' => $department->department_id,
                'role_id' => $role->role_id,
                'full_name' => $fullName,
                'email' => $email,
                'password_hash' => $password,
                'status' => 'active',
            ]);
            $user->assignRole($accessRole);

            return true;
        });

        if (! $created) {
            $this->error('Pengguna sudah dibuat selama proses berlangsung; akun awal tidak ditambahkan.');

            return self::FAILURE;
        }

        $this->info('Administrator awal berhasil dibuat. Silakan masuk melalui /admin/login.');

        return self::SUCCESS;
    }
}
