<?php

namespace Tests\Feature;

use App\Models\AccessRole;
use App\Models\BuybackTransaction;
use App\Models\User;
use Database\Seeders\PermissionRoleSeeder;
use Illuminate\Auth\Middleware\Authenticate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class QremVerifyControllerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.qrem.url' => 'https://qremasku.hrta-dev.com/api/get/item/by_link',
            'services.qrem.username' => 'testAPI',
            'services.qrem.api_key' => 'test-api-key',
        ]);

        // Definisikan route login dummy agar middleware Authenticate tidak crash
        Route::middleware('web')->group(function (): void {
            Route::get('login', fn () => 'login')->name('login');
        });

        // Buat data master yang dibutuhkan
        DB::table('departments')->insert([
            'department_id' => 1,
            'department_name' => 'Penempatan Emas',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('roles')->insert([
            'role_id' => 1,
            'role_name' => 'Admin',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Buat user pakai query builder biar kolom password_hash terisi benar
        DB::table('users')->insert([
            'user_id' => 1,
            'department_id' => 1,
            'role_id' => 1,
            'full_name' => 'Test Operator',
            'email' => 'test@example.com',
            'password_hash' => bcrypt('password'),
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        app(PermissionRoleSeeder::class)->run();
        User::find(1)->assignRole('Administrator');

        DB::table('channels')->insert([
            'channel_id' => 1,
            'channel_name' => 'BSI',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('gold_types')->insert([
            'gold_type_id' => 1,
            'type_name' => 'Minted',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_verify_qr_success(): void
    {
        $this->withoutMiddleware([Authenticate::class]);
        $this->actingAs(User::find(1));

        Http::preventStrayRequests();
        Http::fake([
            'qremasku.hrta-dev.com/api/get/item/by_link' => Http::response([
                'status' => '200',
                'message' => 'Success',
                'data' => [
                    'item_qr' => [
                        'link' => 'q.hrta-dev.com/2qrvUEOX',
                        'kode_produksi' => 'BDRCeMuKl',
                        'gramasi' => '0.25',
                        'produk_nama' => 'EmasKU - 0.25 gr',
                        'sku' => 'GBCLK-25B002/01-99',
                        'kode_item_core' => '86811250007-1',
                    ],
                ],
            ], 200),
        ]);

        $transaction = BuybackTransaction::create([
            'transaction_number' => 'BB-20261019-00001',
            'channel_id' => 1,
            'gold_type_id' => null,
            'created_by' => 1,
            'received_date' => now()->toDateString(),
            'letter_number' => 'SURAT-001',
            'expected_item_count' => 1,
            'transaction_status' => 'received',
        ]);
        $microMintedTypeId = DB::table('gold_types')->insertGetId([
            'type_name' => 'Micro Minted',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ], 'gold_type_id');
        $transaction->itemTypeTargets()->create([
            'gold_type_id' => $microMintedTypeId,
            'quantity' => 1,
        ]);

        $response = $this->post(route('buyback.qr.verify'), [
            'transaction_id' => $transaction->transaction_id,
            'link' => 'q.hrta-dev.com/2qrvUEOX',
        ]);

        $response->assertSessionHas('success');
        Http::assertSent(fn (ClientRequest $request): bool => $request->method() === 'POST'
            && $request->url() === 'https://qremasku.hrta-dev.com/api/get/item/by_link'
            && $request->hasHeader('Content-Type', 'application/x-www-form-urlencoded')
            && $request->data() === [
                'username' => 'testAPI',
                'api_key' => 'test-api-key',
                'link' => 'q.hrta-dev.com/2qrvUEOX',
            ]);
        $this->assertDatabaseHas('buyback_items', [
            'transaction_id' => $transaction->transaction_id,
            'gold_type_id' => $microMintedTypeId,
            'identification_method' => 'qr_link',
            'identification_code' => '86811250007-1',
            'production_code_snapshot' => 'BDRCeMuKl',
            'sku_snapshot' => 'GBCLK-25B002/01-99',
            'weight_snapshot' => 0.250,
            'item_status' => 'pending',
        ]);

        $transaction->refresh();
        $this->assertEquals('in_progress', $transaction->transaction_status);
    }

    public function test_verify_qr_does_not_assign_kilobar_to_the_scan_stage(): void
    {
        $this->withoutMiddleware([Authenticate::class]);
        $this->actingAs(User::find(1));
        Http::preventStrayRequests();
        Http::fake([
            'qremasku.hrta-dev.com/api/get/item/by_link' => Http::response([
                'status' => '200',
                'message' => 'Success',
                'data' => [
                    'item_qr' => [
                        'link' => 'q.hrta-dev.com/KILOBAR-001',
                        'kode_item_core' => 'KILOBAR-001',
                    ],
                ],
            ], 200),
        ]);
        $kilobarTypeId = DB::table('gold_types')->insertGetId([
            'type_name' => 'Kilobar',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ], 'gold_type_id');
        $transaction = BuybackTransaction::create([
            'channel_id' => 1,
            'gold_type_id' => null,
            'created_by' => 1,
            'received_date' => now()->toDateString(),
            'letter_number' => 'SURAT-KILOBAR',
            'expected_item_count' => 1,
            'transaction_status' => 'received',
        ]);
        $transaction->itemTypeTargets()->create([
            'gold_type_id' => $kilobarTypeId,
            'quantity' => 1,
        ]);

        $this->post(route('buyback.qr.verify'), [
            'transaction_id' => $transaction->transaction_id,
            'link' => 'q.hrta-dev.com/KILOBAR-001',
        ])
            ->assertSessionHas('error', 'QR ini bukan target scan Micro Goldbar, Small Goldbar, atau Goldbar; atau jumlah targetnya sudah terpenuhi.');

        $this->assertDatabaseCount('buyback_items', 0);
    }

    public function test_user_without_qr_scan_permission_cannot_call_verification_endpoint(): void
    {
        $this->withoutMiddleware([Authenticate::class]);
        $user = User::find(1);
        $role = AccessRole::findOrCreate('QR Read Only', 'web');
        $role->syncPermissions(['dashboard.view']);
        $user->syncRoles($role);
        $this->actingAs($user);

        Http::preventStrayRequests();

        $this->post(route('buyback.qr.verify'), [])
            ->assertForbidden();

        Http::assertNothingSent();
    }

    public function test_verify_qr_invalid_link(): void
    {
        $this->withoutMiddleware([Authenticate::class]);
        $this->actingAs(User::find(1));

        Http::preventStrayRequests();
        Http::fake([
            'qremasku.hrta-dev.com/api/get/item/by_link' => Http::response([
                'status' => '404',
                'message' => 'Item not found',
            ], 404),
        ]);

        $transaction = BuybackTransaction::create([
            'transaction_number' => 'BB-20261019-00002',
            'channel_id' => 1,
            'gold_type_id' => 1,
            'created_by' => 1,
            'received_date' => now()->toDateString(),
            'letter_number' => 'SURAT-002',
            'expected_item_count' => 1,
            'transaction_status' => 'received',
        ]);

        $response = $this->post(route('buyback.qr.verify'), [
            'transaction_id' => $transaction->transaction_id,
            'link' => 'q.hrta-dev.com/tidak-ada',
        ]);

        $response->assertSessionHas('error');
        $this->assertDatabaseMissing('buyback_items', [
            'identification_code' => 'q.hrta-dev.com/tidak-ada',
        ]);
    }

    public function test_verify_qr_connection_failure_returns_error_without_creating_item(): void
    {
        $this->withoutMiddleware([Authenticate::class]);
        $this->actingAs(User::find(1));

        Http::preventStrayRequests();
        Http::fake([
            'qremasku.hrta-dev.com/api/get/item/by_link' => Http::failedConnection(),
        ]);

        $transaction = BuybackTransaction::create([
            'transaction_number' => 'BB-20261019-00003',
            'channel_id' => 1,
            'gold_type_id' => 1,
            'created_by' => 1,
            'received_date' => now()->toDateString(),
            'letter_number' => 'SURAT-003',
            'expected_item_count' => 1,
            'transaction_status' => 'received',
        ]);

        $response = $this->post(route('buyback.qr.verify'), [
            'transaction_id' => $transaction->transaction_id,
            'link' => 'q.hrta-dev.com/2qrvUEOX',
        ]);

        $response->assertSessionHas('error', 'Gagal terhubung ke server verifikasi QR. Coba lagi nanti.');
        $this->assertDatabaseMissing('buyback_items', [
            'transaction_id' => $transaction->transaction_id,
        ]);
    }

    public function test_verify_qr_missing_api_key_returns_configuration_error_without_request(): void
    {
        $this->withoutMiddleware([Authenticate::class]);
        $this->actingAs(User::find(1));

        config(['services.qrem.api_key' => null]);
        Http::preventStrayRequests();

        $transaction = BuybackTransaction::create([
            'transaction_number' => 'BB-20261019-00004',
            'channel_id' => 1,
            'gold_type_id' => 1,
            'created_by' => 1,
            'received_date' => now()->toDateString(),
            'letter_number' => 'SURAT-004',
            'expected_item_count' => 1,
            'transaction_status' => 'received',
        ]);

        $response = $this->post(route('buyback.qr.verify'), [
            'transaction_id' => $transaction->transaction_id,
            'link' => 'q.hrta-dev.com/2qrvUEOX',
        ]);

        $response->assertSessionHas('error', 'Layanan verifikasi QR belum dikonfigurasi.');
        $this->assertDatabaseMissing('buyback_items', [
            'transaction_id' => $transaction->transaction_id,
        ]);
    }

    public function test_verify_qr_malformed_success_response_does_not_create_item(): void
    {
        $this->withoutMiddleware([Authenticate::class]);
        $this->actingAs(User::find(1));

        Http::preventStrayRequests();
        Http::fake([
            'qremasku.hrta-dev.com/api/get/item/by_link' => Http::response([
                'status' => '200',
                'data' => [
                    'item_qr' => 'unexpected response shape',
                ],
            ], 200),
        ]);

        $transaction = BuybackTransaction::create([
            'transaction_number' => 'BB-20261019-00005',
            'channel_id' => 1,
            'gold_type_id' => 1,
            'created_by' => 1,
            'received_date' => now()->toDateString(),
            'letter_number' => 'SURAT-005',
            'expected_item_count' => 1,
            'transaction_status' => 'received',
        ]);

        $response = $this->post(route('buyback.qr.verify'), [
            'transaction_id' => $transaction->transaction_id,
            'link' => 'q.hrta-dev.com/2qrvUEOX',
        ]);

        $response->assertSessionHas('error', 'Data item tidak ditemukan di respons API.');
        $this->assertDatabaseMissing('buyback_items', [
            'transaction_id' => $transaction->transaction_id,
        ]);
    }
}
