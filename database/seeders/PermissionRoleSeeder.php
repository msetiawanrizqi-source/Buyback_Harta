<?php

namespace Database\Seeders;

use App\Models\AccessPermission;
use App\Models\AccessRole;
use Illuminate\Database\Seeder;

class PermissionRoleSeeder extends Seeder
{
    /**
     * @var array<string, string>
     */
    private const PERMISSIONS = [
        'dashboard.view' => 'Lihat dashboard',
        'transactions.view' => 'Lihat transaksi, detail bobot QC, dan receipt buyback',
        'transactions.create' => 'Buat transaksi',
        'transactions.update' => 'Ubah transaksi',
        'transactions.delete' => 'Hapus transaksi',
        'items.view' => 'Lihat barang buyback dan detail bobot QC per barang',
        'items.update' => 'Ubah barang buyback',
        'items.delete' => 'Hapus barang buyback',
        'channels.view' => 'Lihat channel',
        'channels.create' => 'Buat channel',
        'channels.update' => 'Ubah channel',
        'channels.delete' => 'Hapus channel',
        'partners.view' => 'Lihat partner',
        'partners.create' => 'Buat partner',
        'partners.update' => 'Ubah partner',
        'partners.delete' => 'Hapus partner',
        'gold-types.view' => 'Lihat jenis emas',
        'gold-types.create' => 'Buat jenis emas',
        'gold-types.update' => 'Ubah jenis emas',
        'gold-types.delete' => 'Hapus jenis emas',
        'departments.view' => 'Lihat departemen',
        'departments.create' => 'Buat departemen',
        'departments.update' => 'Ubah departemen',
        'departments.delete' => 'Hapus departemen',
        'users.view' => 'Lihat pengguna',
        'users.create' => 'Buat pengguna',
        'users.update' => 'Ubah pengguna',
        'users.delete' => 'Hapus pengguna',
        'users.assign-roles' => 'Tetapkan role kepada pengguna',
        'roles.view' => 'Lihat role dan hak akses',
        'roles.create' => 'Buat role',
        'roles.update' => 'Ubah role dan hak akses',
        'roles.delete' => 'Hapus role',
        'buyback.receive' => 'Catat penerimaan buyback',
        'buyback.scan' => 'Verifikasi QR dan scan barcode',
        'buyback.inspect' => 'Periksa kondisi dan bobot QC emas',
        'buyback.complete' => 'Selesaikan transaksi buyback',
        'inspection.checklists.manage' => 'Kelola checklist pemeriksaan manual',
        'inspection.recommendations.manage' => 'Kelola rekomendasi QC',
    ];

    public function run(): void
    {
        foreach (self::PERMISSIONS as $name => $displayName) {
            AccessPermission::query()->updateOrCreate(
                ['name' => $name, 'guard_name' => 'web'],
                [
                    'display_name' => $displayName,
                    'description' => $displayName,
                ],
            );
        }

        $allPermissions = array_keys(self::PERMISSIONS);

        $administrator = $this->role('Administrator', 'Administrator dengan seluruh hak akses.');
        $administrator->givePermissionTo($allPermissions);

        $operator = $this->role('Operator Buyback', 'Menerima transaksi, memverifikasi, dan memeriksa barang buyback.');
        $operator->givePermissionTo([
            'dashboard.view',
            'transactions.view',
            'transactions.create',
            'items.view',
            'buyback.receive',
            'buyback.scan',
            'buyback.inspect',
            'buyback.complete',
        ]);

        $inspector = $this->role('Pemeriksa QC', 'Memeriksa kondisi dan berat barang buyback.');
        $inspector->givePermissionTo([
            'dashboard.view',
            'transactions.view',
            'items.view',
            'buyback.inspect',
        ]);

        AccessRole::query()
            ->whereHas('permissions', fn ($query) => $query->where('name', 'inspection.checklists.manage'))
            ->get()
            ->each(fn (AccessRole $role) => $role->givePermissionTo('inspection.recommendations.manage'));
    }

    private function role(string $name, string $description): AccessRole
    {
        $role = AccessRole::findOrCreate($name, 'web');
        $role->forceFill([
            'description' => $description,
            'status' => 'active',
        ])->save();

        return $role;
    }
}
