<?php

namespace Tests\Feature;

use App\Filament\Pages\BuybackItemDetails;
use App\Filament\Pages\BuybackTransactionDetails;
use App\Filament\Pages\CompleteBuyback;
use App\Filament\Pages\Dashboard;
use App\Filament\Pages\InspectBuyback;
use App\Filament\Pages\InspectionRecommendationsPage;
use App\Filament\Pages\ManualInspectionChecklistPage;
use App\Filament\Pages\ReceiveBuybackTransaction;
use App\Filament\Pages\VerifyBuyback;
use App\Filament\Resources\BuybackItemResource;
use App\Filament\Resources\BuybackItemResource\Pages\ListBuybackItems;
use App\Filament\Resources\BuybackTransactionResource;
use App\Filament\Resources\BuybackTransactionResource\Pages\EditBuybackTransaction;
use App\Filament\Resources\BuybackTransactionResource\Pages\ListBuybackTransactions;
use App\Filament\Resources\ChannelResource;
use App\Filament\Resources\ChannelResource\Pages\CreateChannel;
use App\Filament\Resources\ChannelResource\Pages\ListChannels;
use App\Filament\Resources\DepartmentResource;
use App\Filament\Resources\DepartmentResource\Pages\CreateDepartment;
use App\Filament\Resources\DepartmentResource\Pages\EditDepartment;
use App\Filament\Resources\DepartmentResource\Pages\ListDepartments;
use App\Filament\Resources\GoldTypeResource\Pages\CreateGoldType;
use App\Filament\Resources\GoldTypeResource\Pages\ListGoldTypes;
use App\Filament\Resources\PartnerResource\Pages\CreatePartner;
use App\Filament\Resources\PartnerResource\Pages\EditPartner;
use App\Filament\Resources\PartnerResource\Pages\ListPartners;
use App\Filament\Resources\RoleResource;
use App\Filament\Resources\RoleResource\Pages\CreateRole as CreateAccessRole;
use App\Filament\Resources\RoleResource\Pages\EditRole;
use App\Filament\Resources\RoleResource\Pages\ListRoles;
use App\Filament\Resources\UserResource;
use App\Filament\Resources\UserResource\Pages\CreateUser;
use App\Filament\Resources\UserResource\Pages\EditUser;
use App\Filament\Resources\UserResource\Pages\ListUsers;
use App\Filament\Widgets\BuybackStats;
use App\Filament\Widgets\RecentBuybackTransactions;
use App\Filament\Widgets\WeightDiscrepancies;
use App\Models\AccessPermission;
use App\Models\AccessRole;
use App\Models\BuybackItem;
use App\Models\BuybackTransaction;
use App\Models\Channel;
use App\Models\ChannelDepartment;
use App\Models\Department;
use App\Models\GoldProduct;
use App\Models\GoldType;
use App\Models\Inspection;
use App\Models\InspectionChecklist;
use App\Models\InspectionRecommendation;
use App\Models\Printer;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\ChannelSeeder;
use Database\Seeders\GoldTypeSeeder;
use Database\Seeders\InspectionChecklistSeeder;
use Database\Seeders\PermissionRoleSeeder;
use Filament\Actions\DeleteAction as PageDeleteAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Pages\Auth\Login;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class FilamentDashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_panel_requires_login_and_exposes_login_form(): void
    {
        $this->get('/admin')
            ->assertRedirect('/admin/login');

        $this->get('/admin/login')
            ->assertOk()
            ->assertSee('Email')
            ->assertSee('Password');
    }

    public function test_active_user_can_access_panel_and_user_department_resources(): void
    {
        $user = $this->createUser('active');

        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $response = $this->actingAs($user)->get('/admin');

        $response
            ->assertOk()
            ->assertSee('admin-sidebar-profile')
            ->assertSee('Panel Test User')
            ->assertSee('Administrator')
            ->assertSee('Dark theme')
            ->assertSee('Light theme')
            ->assertDontSee('Animasi')
            ->assertSee('Logout')
            ->assertSee('new MutationObserver(shortenPageTitle)', false)
            ->assertSee('css/filament/filament/app.css')
            ->assertSee('css/filament/admin/theme.css');

        $this->assertSame(
            1,
            substr_count((string) $response->getContent(), 'class="admin-sidebar-profile-action"'),
        );

        $this->get('/admin/users')->assertOk()->assertSee('Pengguna');
        $this->get('/admin/departments')->assertOk()->assertSee('Departemen');

        Livewire::test(ListUsers::class)
            ->assertCanSeeTableRecords([$user])
            ->assertTableActionDoesNotExist('view')
            ->assertTableActionExists('delete')
            ->assertTableActionHidden('delete', $user)
            ->assertTableActionExists('edit');
        Livewire::test(ListDepartments::class)
            ->assertCanSeeTableRecords([$user->department])
            ->assertTableActionDoesNotExist('view')
            ->assertTableActionExists('delete')
            ->assertTableActionHidden('delete', $user->department)
            ->assertTableActionExists('edit');
        Livewire::test(ListRoles::class)
            ->assertTableActionExists('delete')
            ->assertTableActionHidden(
                'delete',
                AccessRole::query()->where('name', 'Administrator')->firstOrFail(),
            )
            ->assertTableActionExists('edit');
        Livewire::test(EditDepartment::class, ['record' => $user->department->getKey()])
            ->assertActionDoesNotExist('delete')
            ->assertFormFieldExists('status')
            ->assertDontSee('Delete');
        $adminRole = AccessRole::query()->where('name', 'Administrator')->firstOrFail();
        Livewire::test(EditRole::class, ['record' => $adminRole->getKey()])
            ->assertActionDoesNotExist('delete')
            ->assertFormFieldExists('status')
            ->assertDontSee('Delete');
        Livewire::test(EditUser::class, ['record' => $user->getKey()])
            ->assertActionDoesNotExist('delete')
            ->assertDontSee('Delete');
    }

    public function test_administrator_can_delete_unused_access_records(): void
    {
        $admin = $this->createUser('active');
        $unusedDepartment = Department::query()->create([
            'department_name' => 'Unused Department',
            'status' => 'inactive',
        ]);
        $unusedRole = AccessRole::query()->create([
            'name' => 'Unused Access Role',
            'guard_name' => 'web',
            'status' => 'inactive',
        ]);
        $unusedUser = User::query()->create([
            'department_id' => $admin->department_id,
            'role_id' => $admin->role_id,
            'full_name' => 'Unused User',
            'email' => 'unused-user@example.test',
            'password_hash' => 'test-password',
            'status' => 'inactive',
        ]);
        $unusedUser->assignRole($unusedRole);

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($admin);

        Livewire::test(ListUsers::class)
            ->assertTableActionVisible('delete', $unusedUser)
            ->callTableAction('delete', $unusedUser);

        $this->assertDatabaseMissing('users', ['user_id' => $unusedUser->getKey()]);
        $this->assertDatabaseMissing('access_model_has_roles', [
            'model_type' => User::class,
            'model_id' => $unusedUser->getKey(),
        ]);

        Livewire::test(ListRoles::class)
            ->assertTableActionVisible('delete', $unusedRole)
            ->callTableAction('delete', $unusedRole);

        $this->assertDatabaseMissing('access_roles', ['id' => $unusedRole->getKey()]);

        Livewire::test(ListDepartments::class)
            ->assertTableActionVisible('delete', $unusedDepartment)
            ->callTableAction('delete', $unusedDepartment);

        $this->assertDatabaseMissing('departments', ['department_id' => $unusedDepartment->getKey()]);
    }

    public function test_only_administrators_can_delete_unused_access_records(): void
    {
        $admin = $this->createUser('active');
        $department = Department::query()->create([
            'department_name' => 'Unassigned Department',
            'status' => 'active',
        ]);
        $role = AccessRole::query()->create([
            'name' => 'Unassigned Access Role',
            'guard_name' => 'web',
            'status' => 'active',
        ]);
        $user = User::query()->create([
            'department_id' => $admin->department_id,
            'role_id' => $admin->role_id,
            'full_name' => 'Unassigned User',
            'email' => 'unassigned-user@example.test',
            'password_hash' => 'test-password',
            'status' => 'inactive',
        ]);
        $nonAdminRole = AccessRole::query()->create([
            'name' => 'Non-admin Deleter',
            'guard_name' => 'web',
            'status' => 'active',
        ]);
        $nonAdminRole->givePermissionTo([
            'departments.view',
            'departments.delete',
            'roles.view',
            'roles.delete',
            'users.view',
            'users.delete',
        ]);
        $inactiveAdministratorRole = AccessRole::query()->where('name', 'Administrator')->firstOrFail();
        $inactiveAdministratorRole->update(['status' => 'inactive']);
        $admin->syncRoles([$nonAdminRole, $inactiveAdministratorRole]);

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($admin);

        $this->assertFalse($admin->isAdministrator());
        $this->assertFalse(DepartmentResource::canDelete($department));
        $this->assertFalse(RoleResource::canDelete($role));
        $this->assertFalse(UserResource::canDelete($user));

        Livewire::test(ListDepartments::class)
            ->assertTableActionHidden('delete', $department);
        Livewire::test(ListRoles::class)
            ->assertTableActionHidden('delete', $role);
        Livewire::test(ListUsers::class)
            ->assertTableActionHidden('delete', $user);
    }

    public function test_access_records_in_use_cannot_be_deleted_directly_or_from_tables(): void
    {
        $admin = $this->createUser('active');
        $adminRole = AccessRole::query()->where('name', 'Administrator')->firstOrFail();
        $channel = Channel::query()->create([
            'channel_name' => 'User History Channel',
            'status' => 'active',
        ]);
        $transaction = $this->createDashboardTransaction($admin, (int) $channel->getKey(), 'USER-HISTORY', 'received');
        $transactionDepartment = Department::query()->create([
            'department_name' => 'Transaction-only Department',
            'status' => 'active',
        ]);
        $transaction->update(['department_id' => $transactionDepartment->getKey()]);
        $channelDepartment = Department::query()->create([
            'department_name' => 'Channel-only Department',
            'status' => 'active',
        ]);
        $this->assignChannelToDepartment((int) $channel->getKey(), (int) $channelDepartment->getKey());

        $inspectionOnlyUser = User::query()->create([
            'department_id' => $admin->department_id,
            'role_id' => $admin->role_id,
            'full_name' => 'Inspection-only User',
            'email' => 'inspection-only-user@example.test',
            'password_hash' => 'test-password',
            'status' => 'inactive',
        ]);
        $this->createTransactionWithApprovedAndPendingItems($admin);
        DB::table('inspections')->update(['inspected_by' => $inspectionOnlyUser->getKey()]);

        $this->assertFalse($admin->department->canBeDeleted());
        $this->assertFalse($transactionDepartment->canBeDeleted());
        $this->assertFalse($channelDepartment->canBeDeleted());
        $this->assertFalse($adminRole->canBeDeleted());
        $this->assertFalse($admin->canBeDeleted());
        $this->assertFalse($inspectionOnlyUser->canBeDeleted());

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($admin);

        Livewire::test(ListDepartments::class)
            ->assertTableActionHidden('delete', $admin->department)
            ->assertTableActionHidden('delete', $transactionDepartment)
            ->assertTableActionHidden('delete', $channelDepartment);
        Livewire::test(ListRoles::class)
            ->assertTableActionHidden('delete', $adminRole);
        Livewire::test(ListUsers::class)
            ->assertTableActionHidden('delete', $admin)
            ->assertTableActionHidden('delete', $inspectionOnlyUser);

        foreach ([
            $admin->department,
            $transactionDepartment,
            $channelDepartment,
            $adminRole,
            $admin,
            $inspectionOnlyUser,
        ] as $record) {
            try {
                $record->delete();
                $this->fail('An access record in use should not be deletable.');
            } catch (ValidationException) {
                $this->assertModelExists($record);
            }
        }

        $this->assertTrue($admin->fresh()->hasRole('Administrator'));
    }

    public function test_user_edit_shows_a_reset_password_action_instead_of_password_field(): void
    {
        $target = $this->createUser('active');

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($target);

        $editPage = Livewire::test(EditUser::class, ['record' => $target->getKey()]);
        $passwordComponent = $editPage->instance()->form->getComponent('password_reset');
        $resetPasswordAction = $passwordComponent?->getAction('resetPassword');

        $this->assertNotNull($passwordComponent);
        $this->assertNotNull($resetPasswordAction);
        $this->assertSame('Reset password', $resetPasswordAction->getLabel());
        $this->assertTrue($resetPasswordAction->isVisible());
        $this->assertSame('Reset password pengguna?', $resetPasswordAction->getModalHeading());
        $this->assertSame('Password pengguna akan diatur menjadi 12345678.', $resetPasswordAction->getModalDescription());
        $editPage->assertSee('Reset password');

        Livewire::test(CreateUser::class)
            ->assertFormFieldExists('password_hash');
    }

    public function test_user_edit_reset_action_sets_the_default_password(): void
    {
        $target = $this->createUser('active');

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($target);

        $editPage = Livewire::test(EditUser::class, ['record' => $target->getKey()]);
        $passwordComponent = $editPage->instance()->form->getComponent('password_reset');
        $resetPasswordAction = $passwordComponent?->getAction('resetPassword');

        $this->assertNotNull($resetPasswordAction);

        $editPage
            ->call('mountFormComponentAction', $resetPasswordAction->getComponent()->getKey(), 'resetPassword')
            ->call('callMountedFormComponentAction');

        $this->assertTrue(Hash::check('12345678', $target->fresh()->password_hash));
    }

    public function test_profile_page_updates_profile_and_separates_password_changes(): void
    {
        $user = $this->createUser('active');

        $this->postJson(route('admin.profile.update'))
            ->assertUnauthorized();

        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $this->actingAs($user)
            ->get('/admin')
            ->assertOk()
            ->assertSee('/admin/profile', false)
            ->assertDontSee('Pengaturan profil')
            ->assertDontSee('name="current_password"', false);

        $this->from('/admin')->get('/admin/profile')
            ->assertOk()
            ->assertSee('Profil Pengguna')
            ->assertSee('class="admin-profile-cancel-button" href="'.url('/admin').'"', false)
            ->assertSee('Informasi Profil')
            ->assertSee('Keamanan Akun')
            ->assertSee('Departemen')
            ->assertSee('Ubah Password')
            ->assertSee('name="email"', false)
            ->assertSee('readonly', false)
            ->assertSee('h-4 w-4 text-gray-400 pointer-events-none', false)
            ->assertSee('name="avatar"', false)
            ->assertDontSee('Hapus Foto')
            ->assertDontSee('Kelola informasi profil dan keamanan akun Anda.')
            ->assertDontSee('JPG, PNG, atau WEBP. Maksimal 2 MB.')
            ->assertSee('class="admin-profile-dialog"', false)
            ->assertSee('name="current_password"', false);

        $this->from('/admin/profile')
            ->get('/admin/profile')
            ->assertOk()
            ->assertSee('class="admin-profile-cancel-button" href="'.url('/admin').'"', false);

        $this->from('/admin/profile')
            ->post(route('admin.profile.update'), [
                'full_name' => 'Rizqi Admin',
                'email' => 'rizqi@example.test',
            ])
            ->assertRedirect('/admin');
        Notification::assertNotified('Profil berhasil diperbarui.');

        $this->assertDatabaseHas('users', [
            'user_id' => $user->user_id,
            'full_name' => 'Rizqi Admin',
            'email' => $user->email,
        ]);
        $this->assertTrue(Hash::check('test-password', $user->fresh()->password_hash));

        $this->from('/admin/profile')
            ->post(route('admin.profile.password.update'), [
                'current_password' => 'wrong-password',
                'password' => 'replacement-password-123',
            ])
            ->assertRedirect('/admin/profile')
            ->assertSessionHasErrors(['current_password']);

        $this->get('/admin/profile')
            ->assertOk()
            ->assertSee('Password lama tidak sesuai.')
            ->assertSee('x-init="$nextTick(() => { if (true) $refs.passwordModal.showModal() })"', false)
            ->assertDontSee('wrong-password', false)
            ->assertDontSee('replacement-password-123', false);

        $this->assertDatabaseHas('users', [
            'user_id' => $user->user_id,
            'full_name' => 'Rizqi Admin',
        ]);
        $this->assertTrue(Hash::check('test-password', $user->fresh()->password_hash));

        $this->from('/admin/profile')
            ->post(route('admin.profile.password.update'), [
                'current_password' => 'test-password',
                'password' => 'replacement-password-123',
            ])
            ->assertRedirect('/admin/profile');

        $this->assertTrue(Hash::check('replacement-password-123', $user->fresh()->password_hash));
    }

    public function test_profile_avatar_upload_is_stored_and_used_by_filament(): void
    {
        Storage::fake('public');
        $user = $this->createUser('active');

        $avatarContent = file_get_contents(public_path('images/hartadinata-favicon.png'));

        $this->actingAs($user)
            ->from('/admin/profile')
            ->post(route('admin.profile.update'), [
                'full_name' => $user->full_name,
                'email' => $user->email,
                'avatar' => UploadedFile::fake()->createWithContent(
                    'avatar.png',
                    $avatarContent,
                ),
            ])
            ->assertRedirect('/admin');
        Notification::assertNotified('Profil berhasil diperbarui.');

        $avatarPath = $user->fresh()->avatar_path;
        $legacyAvatarPath = "avatars/{$user->getKey()}.png";
        Storage::disk('public')->assertExists($avatarPath);
        Storage::disk('public')->assertExists($legacyAvatarPath);
        $this->assertStringContainsString($avatarPath, $user->fresh()->profileAvatarUrl());
        $this->assertDatabaseHas('users', [
            'user_id' => $user->getKey(),
            'avatar_path' => $avatarPath,
        ]);
        $firstAvatarUrl = $user->fresh()->profileAvatarUrl();
        $this->assertStringEndsWith('?v='.$user->fresh()->updated_at->getTimestamp(), $firstAvatarUrl);

        $this->travel(2)->seconds();
        $this->from('/admin/profile')
            ->post(route('admin.profile.update'), [
                'full_name' => $user->full_name,
                'avatar' => UploadedFile::fake()->createWithContent('avatar.png', $avatarContent),
            ])
            ->assertRedirect('/admin');

        $updatedUser = $user->fresh();
        $updatedAvatarPath = $updatedUser->avatar_path;
        $updatedAvatarUrl = $updatedUser->profileAvatarUrl();
        $this->assertNotSame($avatarPath, $updatedAvatarPath);
        $this->assertNotSame($firstAvatarUrl, $updatedAvatarUrl);
        $this->assertStringEndsWith('?v='.$updatedUser->updated_at->getTimestamp(), $updatedAvatarUrl);
        Storage::disk('public')->assertMissing($avatarPath);
        Storage::disk('public')->assertExists([$updatedAvatarPath, $legacyAvatarPath]);
        $this->travelBack();

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($user)
            ->get('/admin/profile')
            ->assertOk()
            ->assertSee('Hapus Foto')
            ->assertSee($user->fresh()->profileAvatarUrl(), false);

        $this->from('/admin/profile')
            ->post(route('admin.profile.update'), [
                'full_name' => $user->full_name,
                'remove_avatar' => '1',
            ])
            ->assertRedirect('/admin');
        Notification::assertNotified('Foto profil berhasil dihapus.');

        Storage::disk('public')->assertMissing([$updatedAvatarPath, $legacyAvatarPath]);
        $this->assertNull($user->fresh()->profileAvatarUrl());

        $this->get('/admin/profile')
            ->assertOk()
            ->assertDontSee('Hapus Foto')
            ->assertSee('PT');

        $this->assertSame(
            'https://ui-avatars.com/api/?name=P+T+U&color=211F1A&background=D4AF37&bold=true',
            Filament::getUserAvatarUrl($user->fresh()),
        );
    }

    public function test_invalid_profile_avatar_upload_does_not_report_success(): void
    {
        Storage::fake('public');
        $user = $this->createUser('active');

        $this->actingAs($user)
            ->from('/admin/profile')
            ->post(route('admin.profile.update'), [
                'full_name' => $user->full_name,
                'avatar' => UploadedFile::fake()->create('avatar.txt', 1, 'text/plain'),
            ])
            ->assertRedirect('/admin/profile')
            ->assertSessionHasErrors(['avatar'])
            ->assertSessionMissing('profile_status');

        $this->assertNull($user->fresh()->avatar_path);
        Storage::disk('public')->assertEmpty();
    }

    public function test_default_user_avatar_uses_hartadinata_brand_colors(): void
    {
        $user = $this->createUser('active');
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $avatarUrl = Filament::getUserAvatarUrl($user);

        $this->assertSame(
            'https://ui-avatars.com/api/?name=P+T+U&color=211F1A&background=D4AF37&bold=true',
            $avatarUrl,
        );
    }

    public function test_gold_product_resource_page_is_removed(): void
    {
        $user = $this->createUser('active');

        $this->actingAs($user)
            ->get('/admin')
            ->assertOk()
            ->assertDontSee('Produk Emas');

        $this->get('/admin/gold-products')->assertNotFound();
    }

    public function test_gold_type_list_hides_view_and_keeps_create_and_edit_actions(): void
    {
        $user = $this->createUser('active');
        $goldType = GoldType::query()->create([
            'type_name' => 'Test Gold Type',
            'status' => 'active',
        ]);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $this->actingAs($user);

        $this->get('/admin/gold-types')
            ->assertOk()
            ->assertDontSee('Produk');

        Livewire::test(ListGoldTypes::class)
            ->assertSee('New gold type')
            ->assertActionExists('create')
            ->assertCanSeeTableRecords([$goldType])
            ->assertTableActionDoesNotExist('view')
            ->assertTableActionExists('edit')
            ->mountTableAction('edit', $goldType)
            ->setTableActionData([
                'type_name' => 'Updated Gold Type',
            ])
            ->callMountedTableAction()
            ->assertHasNoTableActionErrors();

        $this->assertDatabaseHas('gold_types', [
            'gold_type_id' => $goldType->gold_type_id,
            'type_name' => 'Updated Gold Type',
        ]);
        $this->get('/admin/gold-types/create')->assertOk();
    }

    public function test_buyback_history_keeps_master_snapshots_after_master_data_is_edited(): void
    {
        $user = $this->signIn();
        $department = $user->department;
        $department->update(['department_name' => 'Snapshot Department']);
        $channel = Channel::query()->create([
            'channel_name' => 'Snapshot Channel',
            'status' => 'active',
        ]);
        $goldType = GoldType::query()->create([
            'type_name' => 'Kilobar Lama',
            'status' => 'active',
            'minimum_weight' => '125.000',
            'maximum_weight' => '1000.000',
        ]);
        $goldTypeId = (int) $goldType->getKey();
        $checklist = InspectionChecklist::query()->create([
            'gold_type_id' => $goldType->getKey(),
            'checklist_name' => 'Checklist Lama',
            'description' => 'Deskripsi checklist lama',
            'input_type' => 'checkbox',
            'response_options' => [],
            'is_required' => true,
            'weight_percentage' => '20.00',
            'display_order' => 1,
            'status' => 'active',
        ]);
        $recommendation = InspectionRecommendation::query()->create([
            'minimum_score' => '80.00',
            'maximum_score' => '100.00',
            'recommendation_text' => 'Rekomendasi Lama',
            'is_active' => true,
        ]);
        $product = GoldProduct::query()->create([
            'gold_type_id' => $goldType->getKey(),
            'production_code' => 'PROD-LAMA',
            'weight' => '250.000',
            'status' => 'active',
        ]);
        $transaction = BuybackTransaction::query()->create([
            'transaction_number' => 'BB-SNAPSHOT-001',
            'channel_id' => $channel->getKey(),
            'department_id' => $department->getKey(),
            'gold_type_id' => $goldType->getKey(),
            'created_by' => $user->getKey(),
            'received_date' => now()->toDateString(),
            'letter_number' => 'SNAPSHOT-001',
            'expected_item_count' => 1,
            'transaction_status' => 'received',
        ]);
        $target = $transaction->itemTypeTargets()->create([
            'gold_type_id' => $goldType->getKey(),
            'quantity' => 1,
        ]);
        $item = $transaction->items()->create([
            'gold_product_id' => $product->getKey(),
            'gold_type_id' => $goldType->getKey(),
            'identification_method' => 'manual',
            'identification_code' => 'ITEM-SNAPSHOT-001',
            'production_code_snapshot' => 'PROD-LAMA',
            'item_status' => 'approved',
        ]);
        $inspection = Inspection::query()->create([
            'item_id' => $item->getKey(),
            'inspected_by' => $user->getKey(),
            'result_status' => 'approved',
            'recommendation_score' => '85.00',
            'recommendation_id' => $recommendation->getKey(),
            'recommendation_text_snapshot' => $recommendation->recommendation_text,
            'inspected_at' => now(),
        ]);
        $detail = $inspection->details()->create([
            'checklist_id' => $checklist->getKey(),
            'checklist_name_snapshot' => 'Checklist Lama',
            'weight_percentage_snapshot' => '20.00',
            'result' => 'pass',
        ]);

        $channel->update(['channel_name' => 'Renamed Channel']);
        $department->update(['department_name' => 'Renamed Department']);
        $goldType->update([
            'type_name' => 'Kilobar Baru',
            'minimum_weight' => '130.000',
            'maximum_weight' => '1100.000',
        ]);
        $checklist->update([
            'checklist_name' => 'Checklist Baru',
            'description' => 'Deskripsi checklist baru',
            'weight_percentage' => '35.00',
        ]);
        $recommendation->update([
            'recommendation_text' => 'Rekomendasi Baru',
        ]);
        $product->update(['production_code' => 'PROD-BARU']);

        $this->assertSame('Snapshot Channel', $transaction->fresh()->channelNameForHistory());
        $this->assertSame('Snapshot Department', $transaction->fresh()->departmentNameForHistory());
        $this->assertSame('Kilobar Lama', $transaction->fresh()->goldTypeNameForHistory());
        $this->assertSame($goldTypeId, (int) $goldType->fresh()->getKey());
        $this->assertSame('Kilobar Lama', $target->fresh()->goldTypeNameForHistory());
        $this->assertSame(125.0, (float) $target->fresh()->minimum_weight_snapshot);
        $this->assertSame(1000.0, (float) $target->fresh()->maximum_weight_snapshot);
        $this->assertSame('Checklist Lama', $target->fresh()->inspectionChecklistsForHistory()->first()->checklist_name);
        $this->assertSame(20.0, (float) $target->fresh()->inspectionChecklistsForHistory()->first()->weight_percentage);
        $this->assertSame('Kilobar Lama', $item->fresh()->goldTypeNameForHistory());
        $this->assertSame('Kilobar Lama', $item->fresh()->goldTypeLabelForHistory());
        $this->assertSame('Checklist Lama', $detail->fresh()->checklistNameForHistory());
        $this->assertSame(20.0, (float) $detail->fresh()->weightPercentageForHistory());
        $this->assertSame('Rekomendasi Lama', (new BuybackTransactionDetails)
            ->recommendationTextForInspection($inspection->fresh()));
        $this->assertSame('Panel Test User', $inspection->fresh()->inspectorNameForHistory());
        $this->assertSame('Snapshot Department', $inspection->fresh()->inspectorDepartmentNameForHistory());
        $this->assertSame($goldType->getKey(), $item->fresh()->gold_type_id);

        $newTransaction = BuybackTransaction::query()->create([
            'transaction_number' => 'BB-SNAPSHOT-002',
            'channel_id' => $channel->getKey(),
            'department_id' => $department->getKey(),
            'gold_type_id' => $goldType->getKey(),
            'created_by' => $user->getKey(),
            'received_date' => now()->toDateString(),
            'letter_number' => 'SNAPSHOT-002',
            'expected_item_count' => 1,
            'transaction_status' => 'received',
        ]);
        $newTarget = $newTransaction->itemTypeTargets()->create([
            'gold_type_id' => $goldType->getKey(),
            'quantity' => 1,
        ]);
        $newItem = $newTransaction->items()->create([
            'gold_product_id' => $product->getKey(),
            'gold_type_id' => $goldType->getKey(),
            'identification_method' => 'manual',
            'identification_code' => 'ITEM-SNAPSHOT-002',
            'production_code_snapshot' => 'PROD-BARU',
            'item_status' => 'approved',
        ]);
        $newInspection = Inspection::query()->create([
            'item_id' => $newItem->getKey(),
            'inspected_by' => $user->getKey(),
            'result_status' => 'approved',
            'recommendation_score' => '85.00',
            'recommendation_id' => $recommendation->getKey(),
            'recommendation_text_snapshot' => $recommendation->recommendation_text,
            'inspected_at' => now(),
        ]);
        $newInspection->details()->create([
            'checklist_id' => $checklist->getKey(),
            'checklist_name_snapshot' => 'Checklist Baru',
            'weight_percentage_snapshot' => '35.00',
            'result' => 'pass',
        ]);

        $this->assertSame('Kilobar Baru', $newTransaction->fresh()->goldTypeNameForHistory());
        $this->assertSame('Kilobar Baru', $newItem->fresh()->goldTypeLabelForHistory());
        $this->assertSame('Checklist Baru', $newTarget->fresh()->inspectionChecklistsForHistory()->first()->checklist_name);
        $this->assertSame('Rekomendasi Baru', $newTransaction->fresh()->inspectionRecommendationsForHistory()->first()->recommendation_text);

        Filament::setCurrentPanel(Filament::getPanel('admin'));

        Livewire::test(RecentBuybackTransactions::class)
            ->assertTableColumnStateSet('channel_name_snapshot', 'Snapshot Channel', record: $transaction)
            ->assertTableColumnStateSet('channel_name_snapshot', 'Renamed Channel', record: $newTransaction);

        Livewire::test(ListBuybackTransactions::class)
            ->assertTableColumnStateSet('department_name_snapshot', 'Snapshot Department', record: $transaction)
            ->assertTableColumnStateSet('channel_name_snapshot', 'Snapshot Channel', record: $transaction)
            ->assertTableColumnStateSet('channel_name_snapshot', 'Renamed Channel', record: $newTransaction);

        Livewire::withQueryParams([
            'transaction' => $transaction->getKey(),
            'item' => $item->getKey(),
        ])->test(InspectBuyback::class)
            ->assertSee('Checklist Lama')
            ->assertDontSee('Checklist Baru');

        $transactionDetails = $this->get(BuybackTransactionDetails::getUrl(['record' => $transaction->getKey()]))
            ->assertOk()
            ->assertSee('Kilobar Lama')
            ->assertSee('Checklist Lama')
            ->assertSee('Rekomendasi Lama')
            ->assertDontSee('Kilobar Baru')
            ->assertDontSee('Checklist Baru')
            ->assertDontSee('Rekomendasi Baru');
        $this->assertSame(1, substr_count($transactionDetails->getContent(), 'Rekomendasi Lama'));

        $this->get(BuybackTransactionDetails::getUrl(['record' => $newTransaction->getKey()]))
            ->assertOk()
            ->assertSee('Kilobar Baru')
            ->assertSee('Checklist Baru')
            ->assertSee('Rekomendasi Baru');

        $this->get(BuybackItemDetails::getUrl(['record' => $item->getKey()]))
            ->assertOk()
            ->assertSee('Kilobar Lama')
            ->assertSee('PROD-LAMA')
            ->assertSee('Checklist Lama')
            ->assertSee('Snapshot Department')
            ->assertDontSee('PROD-BARU');

        $this->get(BuybackItemDetails::getUrl(['record' => $newItem->getKey()]))
            ->assertOk()
            ->assertSee('Kilobar Baru')
            ->assertSee('PROD-BARU')
            ->assertSee('Checklist Baru');

        $transaction->update(['transaction_status' => 'completed']);
        $newTransaction->update(['transaction_status' => 'completed']);

        $this->get(route('buyback.transactions.receipt.device', [
            'transaction' => $transaction->getKey(),
        ]))
            ->assertOk()
            ->assertSee('Snapshot Channel')
            ->assertSee('Kilobar Lama')
            ->assertSee('Rekomendasi Lama')
            ->assertDontSee('Kilobar Baru')
            ->assertDontSee('Rekomendasi Baru');

        $this->get(route('buyback.transactions.receipt.device', [
            'transaction' => $newTransaction->getKey(),
        ]))
            ->assertOk()
            ->assertSee('Kilobar Baru')
            ->assertSee('Rekomendasi Baru');
    }

    public function test_used_buyback_master_data_cannot_be_deleted_through_model_actions(): void
    {
        $user = $this->signIn();
        $department = $user->department;
        $channel = Channel::query()->create([
            'channel_name' => 'Protected Channel',
            'status' => 'active',
        ]);
        $goldType = GoldType::query()->create([
            'type_name' => 'Protected Gold',
            'status' => 'active',
        ]);
        $transaction = BuybackTransaction::query()->create([
            'transaction_number' => 'BB-PROTECTED-001',
            'channel_id' => $channel->getKey(),
            'department_id' => $department->getKey(),
            'created_by' => $user->getKey(),
            'received_date' => now()->toDateString(),
            'letter_number' => 'PROTECTED-001',
            'expected_item_count' => 1,
            'transaction_status' => 'received',
        ]);
        $mapping = ChannelDepartment::query()->create([
            'channel_id' => $channel->getKey(),
            'department_id' => $department->getKey(),
            'status' => 'active',
        ]);
        $transaction->itemTypeTargets()->create([
            'gold_type_id' => $goldType->getKey(),
            'quantity' => 1,
        ]);
        $item = $transaction->items()->create([
            'gold_type_id' => $goldType->getKey(),
            'identification_method' => 'manual',
            'identification_code' => 'ITEM-PROTECTED-001',
            'item_status' => 'approved',
        ]);
        $checklist = InspectionChecklist::query()->create([
            'gold_type_id' => $goldType->getKey(),
            'checklist_name' => 'Protected checklist',
            'input_type' => 'number',
            'is_required' => true,
            'display_order' => 1,
            'status' => 'active',
        ]);
        $recommendation = InspectionRecommendation::query()->create([
            'minimum_score' => '0.00',
            'maximum_score' => '100.00',
            'recommendation_text' => 'Protected recommendation',
            'is_active' => true,
        ]);
        $inspection = Inspection::query()->create([
            'item_id' => $item->getKey(),
            'inspected_by' => $user->getKey(),
            'result_status' => 'approved',
            'recommendation_id' => $recommendation->getKey(),
            'recommendation_text_snapshot' => $recommendation->recommendation_text,
            'inspected_at' => now(),
        ]);
        DB::table('inspection_details')->insert([
            'inspection_id' => $inspection->getKey(),
            'checklist_id' => $checklist->getKey(),
            'checklist_name_snapshot' => $checklist->checklist_name,
            'result' => 'measured',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->assertFalse($channel->canBeDeleted());
        $this->assertFalse($goldType->canBeDeleted());
        $this->assertFalse($checklist->canBeDeleted());
        $this->assertFalse($recommendation->canBeDeleted());

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $goldTypeWithCounts = GoldType::query()
            ->withCount(['products', 'buybackItems', 'buybackTransactions', 'transactionTargets', 'inspectionChecklists'])
            ->findOrFail($goldType->getKey());
        $channelWithCounts = Channel::query()
            ->withCount(['buybackTransactions', 'departmentMappings'])
            ->findOrFail($channel->getKey());
        $mappingWithUsage = ChannelDepartment::query()
            ->addSelect([
                'used_transactions_count' => BuybackTransaction::query()
                    ->selectRaw('COUNT(*)')
                    ->whereColumn('buyback_transactions.department_id', 'channel_department.department_id'),
            ])
            ->findOrFail($mapping->getKey());

        Livewire::test(ListGoldTypes::class)
            ->assertTableColumnStateSet('usage_status', 'Sudah digunakan; tidak dapat dihapus.', record: $goldTypeWithCounts)
            ->assertTableActionHidden('delete', $goldTypeWithCounts);
        Livewire::test(ListChannels::class)
            ->assertTableColumnStateSet('usage_status', 'Sudah digunakan; tidak dapat dihapus.', record: $channelWithCounts)
            ->assertTableActionDoesNotExist('view')
            ->assertTableActionExists('edit')
            ->assertTableActionHidden('delete', $channelWithCounts);
        Livewire::test(ListPartners::class)
            ->assertTableActionHidden('delete', $mappingWithUsage);
        Livewire::test(ManualInspectionChecklistPage::class)
            ->assertSee('Nonaktifkan')
            ->assertDontSee('Hapus')
            ->assertDontSee('confirmChecklistDelete($wire, '.$checklist->getKey().')', false);
        Livewire::test(ManualInspectionChecklistPage::class)
            ->set('selectedGoldTypeId', $goldType->getKey())
            ->call('deleteChecklist', $checklist->getKey())
            ->assertDispatched(
                'sweet-alert',
                fn (string $event, array $params): bool => $params['title'] === 'Pemeriksaan tidak dapat dihapus',
            );
        Livewire::test(InspectionRecommendationsPage::class)
            ->assertSee('Sudah digunakan; tidak dapat dihapus')
            ->assertDontSee('confirmQcRecommendationDelete($wire, '.$recommendation->getKey().')', false);

        foreach ([$channel, $goldType, $mapping, $checklist, $recommendation] as $record) {
            try {
                $record->delete();
                $this->fail($record::class.' should reject deletion when referenced.');
            } catch (ValidationException) {
                $this->assertTrue($record->exists);
            }
        }

        $unusedChannel = Channel::query()->create([
            'channel_name' => 'Unused Channel',
            'status' => 'active',
        ]);
        $unusedGoldType = GoldType::query()->create([
            'type_name' => 'Unused Gold',
            'status' => 'active',
        ]);
        $unusedMapping = ChannelDepartment::query()->create([
            'channel_id' => $unusedChannel->getKey(),
            'department_id' => $department->getKey(),
            'status' => 'active',
        ]);
        $unusedChecklist = InspectionChecklist::query()->create([
            'gold_type_id' => $unusedGoldType->getKey(),
            'checklist_name' => 'Unused checklist',
            'input_type' => 'number',
            'is_required' => true,
            'display_order' => 1,
            'status' => 'active',
        ]);
        $unusedRecommendation = InspectionRecommendation::query()->create([
            'minimum_score' => '0.00',
            'maximum_score' => '100.00',
            'recommendation_text' => 'Unused recommendation',
            'is_active' => true,
        ]);
        $unusedMapping->delete();
        Livewire::test(ManualInspectionChecklistPage::class)
            ->set('selectedGoldTypeId', $unusedGoldType->getKey())
            ->assertSee('confirmChecklistDelete($wire, '.$unusedChecklist->getKey().')', false)
            ->call('deleteChecklist', $unusedChecklist->getKey())
            ->assertDispatched(
                'sweet-alert',
                fn (string $event, array $params): bool => $params['title'] === 'Pemeriksaan dihapus',
            )
            ->assertHasNoErrors();
        $unusedRecommendation->delete();
        $unusedChannel->delete();
        $unusedGoldType->delete();

        $this->assertDatabaseMissing('channels', ['channel_id' => $unusedChannel->getKey()]);
        $this->assertDatabaseMissing('gold_types', ['gold_type_id' => $unusedGoldType->getKey()]);
        $this->assertDatabaseMissing('channel_department', ['id' => $unusedMapping->getKey()]);
        $this->assertDatabaseMissing('inspection_checklists', ['checklist_id' => $unusedChecklist->getKey()]);
        $this->assertDatabaseMissing('inspection_recommendations', [
            'recommendation_id' => $unusedRecommendation->getKey(),
        ]);
    }

    public function test_reception_rejects_inactive_gold_types_even_when_submitted_directly(): void
    {
        $user = $this->signIn();
        $channel = Channel::query()->create([
            'channel_name' => 'Active Reception Channel',
            'status' => 'active',
        ]);
        $this->assignChannelToDepartment($channel->getKey(), (int) $user->department_id);
        $inactiveGoldType = GoldType::query()->create([
            'type_name' => 'Micro Minted',
            'status' => 'inactive',
        ]);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        Livewire::test(ReceiveBuybackTransaction::class)
            ->fillForm([
                'department_id' => $user->department_id,
                'channel_id' => $channel->getKey(),
                'received_date' => now()->toDateString(),
                'letter_number' => 'INACTIVE-GOLD-TYPE',
                'item_type_targets' => [[
                    'quantity' => 1,
                    'gold_type_id' => $inactiveGoldType->getKey(),
                ]],
            ])
            ->call('save')
            ->assertHasFormErrors(['item_type_targets.0.gold_type_id']);

        $this->assertDatabaseCount('buyback_transactions', 0);
    }

    public function test_reception_form_offers_active_gold_types_and_snapshots_the_selected_type(): void
    {
        $user = $this->signIn();
        $channel = Channel::query()->create([
            'channel_name' => 'Dynamic Gold Type Channel',
            'status' => 'active',
        ]);
        $this->assignChannelToDepartment($channel->getKey(), (int) $user->department_id);
        $activeGoldType = GoldType::query()->create([
            'type_name' => 'kilobar22',
            'status' => 'active',
            'minimum_weight' => '1001.000',
            'maximum_weight' => '2000.000',
        ]);
        $inactiveGoldType = GoldType::query()->create([
            'type_name' => 'Inactive Gold Type',
            'status' => 'inactive',
        ]);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        Livewire::test(ReceiveBuybackTransaction::class)
            ->assertFormFieldExists(
                'item_type_targets',
                function (Repeater $field) use ($activeGoldType, $inactiveGoldType): bool {
                    $containers = $field->getChildComponentContainers();
                    $container = reset($containers);

                    if ($container === false) {
                        return false;
                    }

                    $typeField = $container->getComponent(
                        fn ($component): bool => $component instanceof Select,
                    );

                    if (! $typeField instanceof Select) {
                        return false;
                    }

                    $options = $typeField->getOptions();

                    return ($options[$activeGoldType->getKey()] ?? null) === 'kilobar22 (1,001–2,000 gr)'
                        && ! array_key_exists($inactiveGoldType->getKey(), $options);
                },
            )
            ->fillForm([
                'department_id' => $user->department_id,
                'channel_id' => $channel->getKey(),
                'received_date' => now()->toDateString(),
                'letter_number' => 'DYNAMIC-GOLD-TYPE',
                'item_type_targets' => [[
                    'quantity' => 1,
                    'gold_type_id' => $activeGoldType->getKey(),
                ]],
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $transaction = BuybackTransaction::query()
            ->where('letter_number', 'DYNAMIC-GOLD-TYPE')
            ->firstOrFail();
        $target = $transaction->itemTypeTargets()->firstOrFail();

        $this->assertSame((int) $activeGoldType->getKey(), (int) $target->gold_type_id);
        $this->assertSame('kilobar22', $target->gold_type_name_snapshot);
        $this->assertSame(1001.0, (float) $target->minimum_weight_snapshot);
        $this->assertSame(2000.0, (float) $target->maximum_weight_snapshot);

        $activeGoldType->update([
            'type_name' => 'renamed kilobar22',
            'status' => 'inactive',
        ]);

        $this->assertSame('kilobar22', $target->fresh()->goldTypeNameForHistory());
    }

    public function test_buyback_master_primary_keys_cannot_be_changed(): void
    {
        $user = $this->signIn();
        $department = $user->department;
        $channel = Channel::query()->create([
            'channel_name' => 'Immutable Channel',
            'status' => 'active',
        ]);
        $goldType = GoldType::query()->create([
            'type_name' => 'Immutable Gold',
            'status' => 'active',
        ]);
        $mapping = ChannelDepartment::query()->create([
            'channel_id' => $channel->getKey(),
            'department_id' => $department->getKey(),
            'status' => 'active',
        ]);
        $checklist = InspectionChecklist::query()->create([
            'gold_type_id' => $goldType->getKey(),
            'checklist_name' => 'Immutable checklist',
            'input_type' => 'number',
            'is_required' => true,
            'display_order' => 1,
            'status' => 'active',
        ]);
        $recommendation = InspectionRecommendation::query()->create([
            'minimum_score' => '0.00',
            'maximum_score' => '100.00',
            'recommendation_text' => 'Immutable recommendation',
            'is_active' => true,
        ]);

        foreach ([$channel, $goldType, $mapping, $checklist, $recommendation] as $record) {
            $keyName = $record->getKeyName();
            $originalKey = $record->getKey();
            $record->setAttribute($keyName, (int) $originalKey + 1000);

            try {
                $record->save();
                $this->fail($record::class.' should reject primary key changes.');
            } catch (ValidationException) {
                $this->assertSame($originalKey, $record->fresh()->getKey());
            }
        }
    }

    public function test_permission_seeder_preserves_legacy_gold_product_permissions_and_assignments(): void
    {
        $this->createUser('active');
        $permission = AccessPermission::query()->create([
            'name' => 'gold-products.view',
            'guard_name' => 'web',
            'display_name' => 'Lihat produk emas',
        ]);
        $role = AccessRole::findOrCreate('Legacy Product Manager', 'web');
        $role->permissions()->attach($permission);

        app(PermissionRoleSeeder::class)->run();

        $this->assertDatabaseHas('access_permissions', [
            'name' => 'gold-products.view',
            'guard_name' => 'web',
        ]);
        $this->assertTrue($role->fresh()->permissions()->whereKey($permission->getKey())->exists());
    }

    public function test_permission_seeder_preserves_legacy_item_creation_permission_and_assignment(): void
    {
        $this->createUser('active');
        $permission = AccessPermission::query()->create([
            'name' => 'items.create',
            'guard_name' => 'web',
            'display_name' => 'Tambah barang buyback',
        ]);
        $role = AccessRole::findOrCreate('Legacy Item Creator', 'web');
        $role->permissions()->attach($permission);

        app(PermissionRoleSeeder::class)->run();

        $this->assertDatabaseHas('access_permissions', [
            'name' => 'items.create',
            'guard_name' => 'web',
        ]);
        $this->assertTrue($role->fresh()->permissions()->whereKey($permission->getKey())->exists());
    }

    public function test_permission_seeder_adds_defaults_without_replacing_existing_role_assignments(): void
    {
        $this->createUser('active');
        $permission = AccessPermission::query()->create([
            'name' => 'custom.export',
            'guard_name' => 'web',
            'display_name' => 'Ekspor data',
        ]);
        $operator = AccessRole::query()->where('name', 'Operator Buyback')->firstOrFail();
        $operator->givePermissionTo($permission);
        $checklistManager = AccessRole::findOrCreate('Existing Checklist Manager', 'web');
        $checklistManager->givePermissionTo('inspection.checklists.manage');

        app(PermissionRoleSeeder::class)->run();

        $operator = $operator->fresh();
        $checklistManager = $checklistManager->fresh();
        $this->assertTrue($operator->hasPermissionTo('custom.export'));
        $this->assertTrue($operator->hasPermissionTo('buyback.inspect'));
        $this->assertTrue($checklistManager->hasPermissionTo('inspection.checklists.manage'));
        $this->assertTrue($checklistManager->hasPermissionTo('inspection.recommendations.manage'));
        $this->assertDatabaseHas('access_permissions', [
            'name' => 'inspection.recommendations.manage',
            'guard_name' => 'web',
            'display_name' => 'Kelola rekomendasi QC',
        ]);
    }

    public function test_checklist_manager_creates_edits_deactivates_and_reactivates_items_individually(): void
    {
        $this->actingAs($this->createUser('active'));
        $goldTypeId = DB::table('gold_types')->insertGetId([
            'type_name' => 'Ring',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ], 'gold_type_id');
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $page = Livewire::test(ManualInspectionChecklistPage::class)
            ->assertSee('Buat pemeriksaan')
            ->assertSee('Pemeriksaan aktif')
            ->assertSee('Belum ada item aktif')
            ->call('startCreating')
            ->assertSet('inputType', 'select')
            ->assertDontSee('<option value="checkbox"', false)
            ->set('inputType', 'checkbox')
            ->call('saveChecklist')
            ->assertHasErrors('inputType')
            ->set('inputType', 'select')
            ->set('checklistName', 'Kondisi segel')
            ->set('description', 'Pastikan segel tertutup')
            ->set('isRequired', true)
            ->assertSet('responseOptions.0.weight_percentage', '0')
            ->call('saveChecklist')
            ->assertHasNoErrors()
            ->assertSee('manual-checklist-matrix', false)
            ->assertSee('manual-checklist-active-scale', false)
            ->assertSee('Kondisi segel')
            ->assertSee('Pastikan segel tertutup')
            ->assertSee('confirmChecklistDeactivation', false)
            ->assertSee('confirmChecklistDelete', false)
            ->assertSee('Hapus')
            ->assertDontSee('wire:confirm', false)
            ->assertSee('dark:bg-gray-900', false);

        $checklistId = (int) DB::table('inspection_checklists')
            ->where('gold_type_id', $goldTypeId)
            ->value('checklist_id');

        $this->assertDatabaseHas('inspection_checklists', [
            'checklist_id' => $checklistId,
            'gold_type_id' => $goldTypeId,
            'checklist_name' => 'Kondisi segel',
            'input_type' => 'select',
            'description' => 'Pastikan segel tertutup',
            'status' => 'active',
        ]);

        DB::table('inspection_checklists')
            ->where('checklist_id', $checklistId)
            ->update([
                'weight_percentage' => '35.00',
                'response_options' => json_encode([
                    ['label' => 'Ada dan kondisi baik', 'result' => 'pass', 'requires_note' => false, 'note_label' => null],
                    ['label' => 'Ada, tetapi rusak', 'result' => 'fail', 'requires_note' => true, 'note_label' => 'Alasan kerusakan'],
                    ['label' => 'Tidak ada', 'result' => 'fail', 'requires_note' => true, 'note_label' => 'Alasan tidak ada'],
                ]),
                'scale_options' => json_encode([
                    ['value' => 1, 'percentage' => '34.00', 'description' => 'Ada dan kondisi baik', 'result' => 'pass', 'requires_note' => false, 'note_label' => null],
                    ['value' => 2, 'percentage' => '33.50', 'description' => 'Ada, tetapi rusak', 'result' => 'fail', 'requires_note' => true, 'note_label' => 'Alasan kerusakan'],
                    ['value' => 3, 'percentage' => '0.00', 'description' => 'Tidak ada', 'result' => 'fail', 'requires_note' => true, 'note_label' => 'Alasan tidak ada'],
                ]),
            ]);

        $page
            ->call('editChecklist', $checklistId)
            ->assertSet('checklistName', 'Kondisi segel')
            ->assertSet('weightPercentage', '35')
            ->assertSet('scaleOptions.0.percentage', '34')
            ->assertSet('scaleOptions.1.percentage', '33.5')
            ->assertSet('scaleOptions.2.percentage', '0');
        $this->assertSame(4, substr_count($page->html(), 'fi-input-wrp-suffix'));

        $page
            ->assertSee('Bobot item (%)')
            ->assertSee('wire:model.live="inputType"', false)
            ->set('inputType', 'select')
            ->assertSee('Bagian 2')
            ->assertSet('responseOptions.0.label', 'Ada dan kondisi baik')
            ->assertSet('responseOptions.1.label', 'Ada, tetapi rusak')
            ->assertSet('responseOptions.2.label', 'Tidak ada')
            ->set('responseOptions.0.label', 'Sesuai')
            ->set('responseOptions.1.label', 'Tidak sesuai')
            ->call('saveChecklist')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('inspection_checklists', [
            'checklist_id' => $checklistId,
            'weight_percentage' => null,
            'response_options' => json_encode([
                ['label' => 'Sesuai', 'result' => 'pass', 'requires_note' => false, 'note_label' => null, 'weight_percentage' => '35.00'],
                ['label' => 'Tidak sesuai', 'result' => 'fail', 'requires_note' => true, 'note_label' => 'Alasan kerusakan', 'weight_percentage' => '35.00'],
                ['label' => 'Tidak ada', 'result' => 'fail', 'requires_note' => true, 'note_label' => 'Alasan tidak ada', 'weight_percentage' => '35.00'],
            ]),
            'weight_percentage' => '35.00',
        ]);

        preg_match('/<thead>(.*?)<\/thead>/s', $page->html(), $masterChecklistHeader);
        $masterChecklistHeaderText = strip_tags($masterChecklistHeader[1]);
        $this->assertStringNotContainsString('Sesuai', $masterChecklistHeaderText);
        $this->assertStringNotContainsString('Tidak sesuai', $masterChecklistHeaderText);

        $page
            ->call('editChecklist', $checklistId)
            ->set('inputType', 'number')
            ->set('checklistName', 'Kondisi kemasan')
            ->set('description', 'Dalam gram')
            ->set('weightPercentage', '100.01')
            ->call('saveChecklist')
            ->assertHasErrors('weightPercentage')
            ->set('weightPercentage', '42')
            ->assertSee('id="checklist-weight-percentage"', false)
            ->call('saveChecklist')
            ->assertHasNoErrors()
            ->assertSee('Kondisi kemasan')
            ->assertDontSee('Diisi saat QC')
            ->assertDontSee('Hasil ukur')
            ->assertDontSee('Input angka');

        $this->assertDatabaseHas('inspection_checklists', [
            'checklist_id' => $checklistId,
            'checklist_name' => 'Kondisi kemasan',
            'input_type' => 'number',
            'description' => 'Dalam gram',
            'weight_percentage' => '42.00',
            'status' => 'active',
        ]);

        $page
            ->call('editChecklist', $checklistId)
            ->assertSet('weightPercentage', '42');

        $page
            ->call('deactivateChecklist', $checklistId)
            ->assertSee('Pemeriksaan nonaktif')
            ->assertSee('Kondisi kemasan')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('inspection_checklists', [
            'checklist_id' => $checklistId,
            'status' => 'inactive',
        ]);

        $page
            ->call('reactivateChecklist', $checklistId)
            ->assertHasNoErrors()
            ->assertSee('Kondisi kemasan');

        $this->assertDatabaseHas('inspection_checklists', [
            'checklist_id' => $checklistId,
            'status' => 'active',
        ]);
    }

    public function test_checklist_order_is_saved_per_gold_type_and_used_in_qc(): void
    {
        $this->actingAs($this->createUser('active'));
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        [$transactionId, , $productId, $goldTypeId] = $this->createScannerTransaction(withProduct: true);
        $firstChecklist = InspectionChecklist::query()->create([
            'gold_type_id' => $goldTypeId,
            'checklist_name' => 'Pemeriksaan pertama',
            'input_type' => 'number',
            'display_order' => 1,
            'status' => 'active',
        ]);
        $secondChecklist = InspectionChecklist::query()->create([
            'gold_type_id' => $goldTypeId,
            'checklist_name' => 'Pemeriksaan kedua',
            'input_type' => 'number',
            'display_order' => 2,
            'status' => 'active',
        ]);
        $otherGoldTypeId = DB::table('gold_types')->insertGetId([
            'type_name' => 'Ring',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ], 'gold_type_id');
        $otherChecklist = InspectionChecklist::query()->create([
            'gold_type_id' => $otherGoldTypeId,
            'checklist_name' => 'Pemeriksaan jenis lain',
            'input_type' => 'number',
            'display_order' => 1,
            'status' => 'active',
        ]);

        $page = Livewire::test(ManualInspectionChecklistPage::class)
            ->set('selectedGoldTypeId', $goldTypeId)
            ->assertSee('draggable="true"', false)
            ->assertSee('⋮⋮')
            ->call('saveChecklistOrder', [
                $secondChecklist->getKey(),
                $firstChecklist->getKey(),
            ])
            ->assertHasNoErrors()
            ->assertSeeInOrder(['Pemeriksaan kedua', 'Pemeriksaan pertama']);

        $this->assertDatabaseHas('inspection_checklists', [
            'checklist_id' => $secondChecklist->getKey(),
            'sort_order' => 1,
        ]);
        $this->assertDatabaseHas('inspection_checklists', [
            'checklist_id' => $firstChecklist->getKey(),
            'sort_order' => 2,
        ]);
        $this->assertDatabaseHas('inspection_checklists', [
            'checklist_id' => $otherChecklist->getKey(),
            'sort_order' => 1,
        ]);

        $page->call('saveChecklistOrder', [
            $secondChecklist->getKey(),
            $otherChecklist->getKey(),
        ])->assertHasErrors('checklistOrder');

        $transaction = BuybackTransaction::query()->findOrFail($transactionId);
        $target = $transaction->itemTypeTargets()->create([
            'gold_type_id' => $goldTypeId,
            'quantity' => 1,
        ]);
        $itemId = DB::table('buyback_items')->insertGetId([
            'transaction_id' => $transactionId,
            'gold_type_id' => $goldTypeId,
            'gold_product_id' => $productId,
            'identification_method' => 'qr_link',
            'identification_code' => 'QC-CUSTOM-ORDER',
            'item_status' => 'pending',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $qcPage = Livewire::withQueryParams([
            'transaction' => $transactionId,
            'item' => $itemId,
        ])->test(InspectBuyback::class)
            ->assertSeeInOrder(['Pemeriksaan kedua', 'Pemeriksaan pertama']);

        $this->assertSame(
            [$secondChecklist->getKey(), $firstChecklist->getKey()],
            $qcPage->instance()->checklists->modelKeys(),
        );
        $this->assertSame(
            [$secondChecklist->getKey(), $firstChecklist->getKey()],
            collect($target->fresh()->inspection_checklists_snapshot)
                ->pluck('checklist_id')
                ->all(),
        );
    }

    public function test_checklist_manager_rejects_case_insensitive_duplicate_names(): void
    {
        $this->actingAs($this->createUser('active'));
        $goldTypeId = DB::table('gold_types')->insertGetId([
            'type_name' => 'Ring',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ], 'gold_type_id');
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $page = Livewire::test(ManualInspectionChecklistPage::class)
            ->set('selectedGoldTypeId', $goldTypeId)
            ->call('startCreating')
            ->set('checklistName', 'Kondisi segel')
            ->call('saveChecklist')
            ->assertHasNoErrors();

        $page
            ->call('startCreating')
            ->set('checklistName', 'kondisi SEGEL')
            ->call('saveChecklist')
            ->assertHasErrors('checklistName')
            ->assertSee('Nama pemeriksaan sudah pernah digunakan untuk jenis emas ini.');

        $this->assertDatabaseCount('inspection_checklists', 1);
    }

    public function test_checklist_manager_rejects_active_weights_above_100_percent(): void
    {
        $this->actingAs($this->createUser('active'));
        $goldTypeId = DB::table('gold_types')->insertGetId([
            'type_name' => 'Ring',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ], 'gold_type_id');
        DB::table('inspection_checklists')->insert([
            'gold_type_id' => $goldTypeId,
            'checklist_name' => 'Bobot pertama',
            'input_type' => 'number',
            'weight_percentage' => '50.00',
            'is_required' => true,
            'display_order' => 1,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $page = Livewire::test(ManualInspectionChecklistPage::class)
            ->set('selectedGoldTypeId', $goldTypeId)
            ->call('startCreating')
            ->set('inputType', 'number')
            ->set('checklistName', 'Bobot kedua')
            ->set('weightPercentageEnabled', true)
            ->set('weightPercentage', '55')
            ->call('saveChecklist')
            ->assertHasErrors('weightPercentage')
            ->assertSee('Total bobot item aktif tidak boleh melebihi 100%.');

        $this->assertDatabaseCount('inspection_checklists', 1);

        $page
            ->call('startCreating')
            ->set('inputType', 'number')
            ->set('checklistName', 'Bobot kedua')
            ->set('weightPercentageEnabled', true)
            ->set('weightPercentage', '50')
            ->call('saveChecklist')
            ->assertHasNoErrors();

        $this->assertSame(
            100.0,
            (float) DB::table('inspection_checklists')
                ->where('gold_type_id', $goldTypeId)
                ->where('status', 'active')
                ->sum('weight_percentage'),
        );
    }

    public function test_number_checklist_percentage_can_be_disabled_and_is_required_when_enabled(): void
    {
        $this->actingAs($this->createUser('active'));
        $goldTypeId = DB::table('gold_types')->insertGetId([
            'type_name' => 'Ring',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ], 'gold_type_id');
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $page = Livewire::test(ManualInspectionChecklistPage::class)
            ->set('selectedGoldTypeId', $goldTypeId)
            ->call('startCreating')
            ->set('inputType', 'number')
            ->set('checklistName', 'Hasil ukur tambahan')
            ->assertSet('weightPercentageEnabled', true)
            ->set('weightPercentageEnabled', false)
            ->assertSet('weightPercentage', null)
            ->assertSee('Skala Penilaian');

        $page->assertSee('id="checklist-weight-percentage"', false);

        $page->call('saveChecklist')->assertHasNoErrors();
        $checklistId = (int) DB::table('inspection_checklists')
            ->where('gold_type_id', $goldTypeId)
            ->where('checklist_name', 'Hasil ukur tambahan')
            ->value('checklist_id');

        $this->assertDatabaseHas('inspection_checklists', [
            'checklist_id' => $checklistId,
            'weight_percentage' => null,
        ]);

        DB::table('inspection_checklists')
            ->where('checklist_id', $checklistId)
            ->update(['weight_percentage' => '0.00']);

        $page
            ->call('editChecklist', $checklistId)
            ->assertSet('weightPercentageEnabled', false)
            ->assertSet('weightPercentage', null)
            ->assertSee('Skala Penilaian')
            ->assertSee('removeScaleOption(0)', false)
            ->call('saveChecklist')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('inspection_checklists', [
            'checklist_id' => $checklistId,
            'weight_percentage' => null,
        ]);

        DB::table('inspection_checklists')
            ->where('checklist_id', $checklistId)
            ->update(['weight_percentage' => '25.00']);

        $page
            ->call('editChecklist', $checklistId)
            ->assertSet('weightPercentageEnabled', true)
            ->assertSet('weightPercentage', '25')
            ->assertSee('Skala Penilaian')
            ->set('weightPercentageEnabled', false)
            ->assertSet('weightPercentage', null)
            ->assertSee('Skala Penilaian')
            ->call('saveChecklist')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('inspection_checklists', [
            'checklist_id' => $checklistId,
            'weight_percentage' => null,
        ]);

        $page
            ->call('editChecklist', $checklistId)
            ->assertSet('weightPercentageEnabled', false)
            ->set('weightPercentageEnabled', true)
            ->assertSet('weightPercentage', null)
            ->call('saveChecklist')
            ->assertHasErrors(['weightPercentage' => 'required']);

        $page->assertSee('id="checklist-weight-percentage"', false);
        $page->assertSee('wire:model="weightPercentage"', false);
        $dom = new \DOMDocument;
        @$dom->loadHTML($page->html());
        $percentageInput = $dom->getElementById('checklist-weight-percentage');
        $this->assertNotNull($percentageInput);
        $this->assertFalse($percentageInput->hasAttribute('disabled'));

        $page
            ->set('weightPercentage', '25')
            ->call('saveChecklist')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('inspection_checklists', [
            'checklist_id' => $checklistId,
            'weight_percentage' => '25.00',
        ]);
    }

    public function test_unscored_number_checklist_can_remove_scale_to_one_and_hide_the_section(): void
    {
        $this->actingAs($this->createUser('active'));
        $goldTypeId = DB::table('gold_types')->insertGetId([
            'type_name' => 'Ring',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ], 'gold_type_id');
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $page = Livewire::test(ManualInspectionChecklistPage::class)
            ->set('selectedGoldTypeId', $goldTypeId)
            ->call('startCreating')
            ->set('inputType', 'number')
            ->set('checklistName', 'kode EMA')
            ->set('weightPercentageEnabled', false)
            ->set('scaleOptions', array_slice(InspectionChecklist::defaultScaleOptions(), 0, 2))
            ->assertSee('Skala Penilaian')
            ->assertSee('wire:click="removeScaleOption(0)"', false)
            ->call('removeScaleOption', 0)
            ->assertSet('scaleOptions.0.value', 2)
            ->assertDontSee('Skala Penilaian')
            ->call('saveChecklist')
            ->assertHasNoErrors()
            ->assertDontSee('manual-checklist-active-scales', false);

        $checklist = InspectionChecklist::query()
            ->where('gold_type_id', $goldTypeId)
            ->where('checklist_name', 'kode EMA')
            ->firstOrFail();

        $this->assertNull($checklist->weight_percentage);
        $this->assertCount(1, $checklist->scale_options);
    }

    public function test_qc_recommendations_can_be_created_updated_validated_and_deleted(): void
    {
        $this->actingAs($this->createUser('active'));
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->assertFalse(Schema::hasColumn('inspection_recommendations', 'priority'));

        $page = Livewire::test(InspectionRecommendationsPage::class)
            ->assertSee('Master Rekomendasi QC')
            ->call('startCreating')
            ->assertSet('recommendationRules.0.minimum_score', '0')
            ->assertSet('recommendationRules.0.maximum_score', '100')
            ->assertSeeInOrder(['Label status', 'Skor minimum (%)', 'Skor maksimum inklusif (%)'])
            ->set('recommendationRules.0.minimum_score', '0')
            ->set('recommendationRules.0.maximum_score', '70')
            ->set('recommendationRules.0.recommendation_label', 'Perlu Catatan')
            ->set('recommendationRules.0.recommendation_text', 'Perlu pemeriksaan ulang')
            ->set('recommendationRules.0.color', 'warning')
            ->call('addRecommendationRule')
            ->set('recommendationRules.1.minimum_score', '70.02')
            ->set('recommendationRules.1.maximum_score', '100')
            ->set('recommendationRules.1.recommendation_label', 'Lolos / Layak')
            ->set('recommendationRules.1.recommendation_text', 'Hasil memenuhi standar')
            ->set('recommendationRules.1.color', 'success')
            ->set('recommendationRules.1.is_active', true)
            ->call('saveRecommendation')
            ->assertHasErrors('recommendationRules')
            ->assertSee('tanpa tumpang-tindih atau celah');

        $page
            ->set('recommendationRules.1.minimum_score', '70.01')
            ->call('saveRecommendation')
            ->assertHasNoErrors()
            ->assertSee('Perlu Catatan')
            ->assertSee('Lolos / Layak')
            ->assertSee('Perlu pemeriksaan ulang')
            ->assertSee('Rentang skor')
            ->assertSee('100%')
            ->assertSee('70%');

        $recommendationId = (int) DB::table('inspection_recommendations')
            ->where('recommendation_label', 'Perlu Catatan')
            ->value('recommendation_id');

        $this->assertDatabaseHas('inspection_recommendations', [
            'recommendation_id' => $recommendationId,
            'minimum_score' => '0.00',
            'maximum_score' => '70.00',
            'recommendation_label' => 'Perlu Catatan',
            'recommendation_text' => 'Perlu pemeriksaan ulang',
            'color' => 'warning',
            'is_active' => true,
        ]);

        $page
            ->call('editRecommendation', $recommendationId)
            ->assertSet('recommendationRules.0.recommendation_id', $recommendationId)
            ->set('recommendationRules.0.recommendation_label', 'Perlu Catatan Baru')
            ->set('recommendationRules.0.recommendation_text', 'Catatan diperbarui')
            ->call('saveRecommendation')
            ->assertHasNoErrors()
            ->assertSee('Perlu Catatan Baru')
            ->assertSee('Catatan diperbarui');

        $this->assertDatabaseHas('inspection_recommendations', [
            'recommendation_id' => $recommendationId,
            'recommendation_label' => 'Perlu Catatan Baru',
        ]);

        $page
            ->call('deleteRecommendation', $recommendationId)
            ->assertHasNoErrors();

        $this->assertDatabaseMissing('inspection_recommendations', [
            'recommendation_id' => $recommendationId,
        ]);
    }

    public function test_qc_recommendation_master_requires_recommendation_management_permission(): void
    {
        $user = $this->createUser('active');
        $role = AccessRole::findOrCreate('Checklist Only Test', 'web');
        $role->syncPermissions(['inspection.checklists.manage']);
        $user->syncRoles($role);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $this->actingAs($user)
            ->get('/admin/rekomendasi-qc')
            ->assertForbidden();

        $role->syncPermissions(['inspection.recommendations.manage']);
        $this->get('/admin/rekomendasi-qc')->assertOk();
        Livewire::test(InspectionRecommendationsPage::class)
            ->call('startCreating')
            ->assertSet('formOpen', true);
    }

    public function test_editing_legacy_checkbox_checklist_converts_it_to_questionnaire(): void
    {
        $this->actingAs($this->createUser('active'));
        $goldTypeId = DB::table('gold_types')->insertGetId([
            'type_name' => 'Legacy Checklist Test',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ], 'gold_type_id');
        $checklistId = DB::table('inspection_checklists')->insertGetId([
            'gold_type_id' => $goldTypeId,
            'checklist_name' => 'Kondisi lama',
            'input_type' => 'checkbox',
            'is_required' => true,
            'display_order' => 1,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ], 'checklist_id');
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $page = Livewire::test(ManualInspectionChecklistPage::class)
            ->set('selectedGoldTypeId', $goldTypeId)
            ->call('editChecklist', $checklistId)
            ->assertSet('inputType', 'select')
            ->assertDontSee('Jawaban lama (data yang sudah ada)')
            ->assertSee('Kondisi / skala')
            ->assertSee('Bagian 2')
            ->assertDontSee('Sesuai / tidak sesuai')
            ->call('saveChecklist')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('inspection_checklists', [
            'checklist_id' => $checklistId,
            'input_type' => 'select',
            'response_options' => json_encode([
                ['label' => 'Sesuai', 'result' => 'pass', 'requires_note' => false, 'note_label' => null, 'weight_percentage' => '0.00'],
                ['label' => 'Tidak sesuai', 'result' => 'fail', 'requires_note' => false, 'note_label' => null, 'weight_percentage' => '0.00'],
            ]),
        ]);
    }

    public function test_checklist_manager_saves_select_options_and_failure_reason_configuration(): void
    {
        $this->actingAs($this->createUser('active'));
        $goldTypeId = DB::table('gold_types')->insertGetId([
            'type_name' => 'Pendant',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ], 'gold_type_id');
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $page = Livewire::test(ManualInspectionChecklistPage::class)
            ->set('selectedGoldTypeId', $goldTypeId)
            ->call('startCreating')
            ->assertSee('manual-checklist-form-block', false)
            ->assertSee('manual-checklist-scale-table', false)
            ->assertSee('Nilai skala')
            ->assertDontSee('Hasil item')
            ->assertDontSee('Catatan wajib / label')
            ->assertDontSee('scaleOptions.0.result', false)
            ->assertDontSee('scaleOptions.0.requires_note', false)
            ->assertDontSee('scaleOptions.0.note_label', false)
            ->assertSee('scaleOptions.0.value', false)
            ->call('addScaleOption')
            ->assertSet('scaleOptions.5.result', 'pass')
            ->assertSet('scaleOptions.5.requires_note', false)
            ->call('startCreating')
            ->set('checklistName', 'Kondisi segel')
            ->set('inputType', 'select')
            ->set('description', 'Periksa segel dan kemasan.')
            ->set('responseOptions', [
                ['label' => 'Segel baik', 'result' => 'pass', 'requires_note' => false, 'note_label' => '', 'weight_percentage' => '60'],
                ['label' => 'Segel rusak', 'result' => 'fail', 'requires_note' => true, 'note_label' => 'Alasan kerusakan', 'weight_percentage' => '25'],
                ['label' => 'Segel tidak ada', 'result' => 'fail', 'requires_note' => true, 'note_label' => 'Alasan tidak ada', 'weight_percentage' => '15'],
            ])
            ->assertSee('scaleOptions.0.percentage', false)
            ->assertSee('Bobot item (%)')
            ->set('responseOptions.0.weight_percentage', '100.01')
            ->call('saveChecklist')
            ->assertHasErrors('responseOptions.0.weight_percentage')
            ->set('responseOptions.0.weight_percentage', '60')
            ->call('saveChecklist')
            ->assertHasNoErrors()
            ->assertSee('Segel baik')
            ->assertSee('Segel rusak')
            ->assertDontSee('Total bobot')
            ->assertDontSee('<option value="checkbox"', false);

        $this->assertDatabaseHas('inspection_checklists', [
            'gold_type_id' => $goldTypeId,
            'checklist_name' => 'Kondisi segel',
            'input_type' => 'select',
            'description' => 'Periksa segel dan kemasan.',
            'weight_percentage' => '60.00',
            'response_options' => json_encode([
                ['label' => 'Segel baik', 'result' => 'pass', 'requires_note' => false, 'note_label' => null, 'weight_percentage' => '60.00'],
                ['label' => 'Segel rusak', 'result' => 'fail', 'requires_note' => true, 'note_label' => 'Alasan kerusakan', 'weight_percentage' => '25.00'],
                ['label' => 'Segel tidak ada', 'result' => 'fail', 'requires_note' => true, 'note_label' => 'Alasan tidak ada', 'weight_percentage' => '15.00'],
            ]),
            'status' => 'active',
        ]);

        $checklistId = (int) DB::table('inspection_checklists')
            ->where('gold_type_id', $goldTypeId)
            ->value('checklist_id');

        $page
            ->call('editChecklist', $checklistId)
            ->assertSee('Kondisi / skala')
            ->assertSet('responseOptions.0.weight_percentage', '60.00')
            ->assertSet('responseOptions.1.weight_percentage', '25.00')
            ->assertSet('responseOptions.2.weight_percentage', '15.00')
            ->assertSet('scaleOptions.1.note_label', 'Alasan kerusakan')
            ->assertSet('scaleOptions.2.note_label', 'Alasan tidak ada');
    }

    public function test_user_without_checklist_permission_cannot_access_checklist_page(): void
    {
        $user = $this->createUser('active');
        $role = AccessRole::findOrCreate('No Checklist Permission', 'web');
        $role->syncPermissions(['dashboard.view']);
        $user->syncRoles($role);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $this->actingAs($user)
            ->get('/admin')
            ->assertOk()
            ->assertDontSee('Checklist Pemeriksaan');

        $this->get('/admin/checklist-pemeriksaan')
            ->assertForbidden();
    }

    public function test_user_with_checklist_management_permission_can_access_checklist_page(): void
    {
        $user = $this->createUser('active');
        $role = AccessRole::findOrCreate('Checklist Manager Test', 'web');
        $role->syncPermissions(['dashboard.view', 'inspection.checklists.manage']);
        $user->syncRoles($role);
        DB::table('gold_types')->insert([
            'type_name' => 'Checklist Test',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $this->actingAs($user);

        Livewire::test(ManualInspectionChecklistPage::class)
            ->assertSee('Buat pemeriksaan');
    }

    public function test_user_without_user_management_permission_cannot_open_user_resource(): void
    {
        $user = $this->createUser('active');
        $user->syncRoles('Operator Buyback');

        $this->actingAs($user)
            ->get('/admin/users')
            ->assertForbidden();
    }

    public function test_user_manager_without_role_assignment_permission_cannot_assign_roles(): void
    {
        $user = $this->createUser('active');
        $role = AccessRole::findOrCreate('User Manager Test', 'web');
        $role->syncPermissions(['users.view', 'users.create']);
        $user->syncRoles($role);
        $this->actingAs($user);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        Livewire::test(CreateUser::class)
            ->assertFormFieldIsHidden('roles');
    }

    public function test_used_transaction_cannot_be_deleted_but_unused_transaction_can(): void
    {
        [$transactionId, , , $goldTypeId] = $this->createScannerTransaction(withProduct: true);
        $itemId = DB::table('buyback_items')->insertGetId([
            'transaction_id' => $transactionId,
            'gold_type_id' => $goldTypeId,
            'identification_method' => 'qr_link',
            'identification_code' => 'DELETE-INSPECTED-ITEM',
            'item_status' => 'approved',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $inspectionId = DB::table('inspections')->insertGetId([
            'item_id' => $itemId,
            'inspected_by' => User::query()->where('email', 'panel-active@example.test')->value('user_id'),
            'result_status' => 'approved',
            'inspected_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $checklistId = DB::table('inspection_checklists')->insertGetId([
            'gold_type_id' => $goldTypeId,
            'checklist_name' => 'Delete test checklist',
            'is_required' => true,
            'display_order' => 1,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ], 'checklist_id');
        DB::table('inspection_details')->insert([
            'inspection_id' => $inspectionId,
            'checklist_id' => $checklistId,
            'checklist_name_snapshot' => 'Delete test checklist',
            'result' => 'pass',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $usedTransaction = BuybackTransaction::query()->findOrFail($transactionId);
        $usedItem = BuybackItem::query()->findOrFail($itemId);
        $this->assertFalse($usedTransaction->canBeDeleted());
        $this->assertFalse($usedItem->canBeDeleted());
        $editUsedTransactionPage = Livewire::test(EditBuybackTransaction::class, ['record' => $transactionId]);
        $usedItemsRepeater = $editUsedTransactionPage->instance()->form
            ->getComponent(fn ($component): bool => $component instanceof Repeater);
        $this->assertInstanceOf(Repeater::class, $usedItemsRepeater);
        $usedDeleteAction = $usedItemsRepeater->getDeleteAction()->component($usedItemsRepeater);
        $this->assertFalse($usedDeleteAction(['item' => "record-{$itemId}"])->isVisible());

        Livewire::test(ListBuybackTransactions::class)
            ->assertTableActionHidden('delete', $usedTransaction);

        try {
            $usedItem->delete();
            $this->fail('An inspected item should not be deletable.');
        } catch (ValidationException) {
            $this->assertDatabaseHas('buyback_items', ['item_id' => $itemId]);
        }

        try {
            $usedTransaction->deleteIfUnused();
            $this->fail('A transaction with recorded items should not be deletable.');
        } catch (ValidationException) {
            $this->assertDatabaseHas('inspection_details', ['inspection_id' => $inspectionId]);
            $this->assertDatabaseHas('inspections', ['inspection_id' => $inspectionId]);
            $this->assertDatabaseHas('buyback_items', ['item_id' => $itemId]);
            $this->assertDatabaseHas('buyback_transactions', ['transaction_id' => $transactionId]);
        }

        try {
            $usedTransaction->delete();
            $this->fail('A transaction with recorded items should not be deletable directly.');
        } catch (ValidationException) {
            $this->assertDatabaseHas('buyback_transactions', ['transaction_id' => $transactionId]);
        }

        $unusedTransaction = BuybackTransaction::query()->create([
            'transaction_number' => 'BB-DELETE-UNUSED',
            'channel_id' => $usedTransaction->channel_id,
            'department_id' => $usedTransaction->department_id,
            'created_by' => $usedTransaction->created_by,
            'received_date' => now()->toDateString(),
            'letter_number' => 'DELETE-UNUSED',
            'expected_item_count' => 0,
            'transaction_status' => 'received',
        ]);
        $this->assertTrue($unusedTransaction->canBeDeleted());
        $unusedItem = BuybackItem::query()->create([
            'transaction_id' => $unusedTransaction->getKey(),
            'gold_type_id' => $goldTypeId,
            'identification_method' => 'manual',
            'identification_code' => 'ITEM-DELETE-UNUSED',
            'item_status' => 'pending',
        ]);
        $this->assertTrue($unusedItem->canBeDeleted());
        $editUnusedTransactionPage = Livewire::test(EditBuybackTransaction::class, ['record' => $unusedTransaction->getKey()]);
        $unusedItemsRepeater = $editUnusedTransactionPage->instance()->form
            ->getComponent(fn ($component): bool => $component instanceof Repeater);
        $this->assertInstanceOf(Repeater::class, $unusedItemsRepeater);
        $unusedDeleteAction = $unusedItemsRepeater->getDeleteAction()->component($unusedItemsRepeater);
        $this->assertTrue($unusedDeleteAction(['item' => "record-{$unusedItem->getKey()}"])->isVisible());
        $unusedItem->delete();
        $this->assertDatabaseMissing('buyback_items', ['item_id' => $unusedItem->getKey()]);

        Livewire::test(ListBuybackTransactions::class)
            ->assertTableActionVisible('delete', $unusedTransaction)
            ->mountTableAction('delete', $unusedTransaction)
            ->callMountedTableAction()
            ->assertHasNoTableActionErrors();

        $this->assertDatabaseMissing('buyback_transactions', ['transaction_id' => $unusedTransaction->getKey()]);
    }

    public function test_transaction_list_keeps_in_progress_transactions_on_inspection_until_completion_is_explicit(): void
    {
        [$transactionId, , , $goldTypeId] = $this->createScannerTransaction(withProduct: true);
        app(GoldTypeSeeder::class)->run();
        DB::table('buyback_transactions')
            ->where('transaction_id', $transactionId)
            ->update(['expected_item_count' => 1]);
        $itemId = DB::table('buyback_items')->insertGetId([
            'transaction_id' => $transactionId,
            'gold_type_id' => $goldTypeId,
            'identification_method' => 'qr_link',
            'identification_code' => 'RESUME-QC-ITEM',
            'item_status' => 'pending',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $page = Livewire::test(ListBuybackTransactions::class);

        $page->assertSeeInOrder(['Lanjutkan', 'Lihat detail', 'Delete'])
            ->assertDontSee('Edit')
            ->assertSee(InspectBuyback::getUrl([
                'transaction' => $transactionId,
                'item' => $itemId,
            ]))
            ->assertTableActionVisible('viewDetails', BuybackTransaction::findOrFail($transactionId));

        DB::table('inspections')->insert([
            'item_id' => $itemId,
            'inspected_by' => User::query()->where('email', 'panel-active@example.test')->value('user_id'),
            'result_status' => 'approved',
            'inspected_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('buyback_items')
            ->where('item_id', $itemId)
            ->update(['item_status' => 'approved']);
        DB::table('buyback_transactions')
            ->where('transaction_id', $transactionId)
            ->update(['transaction_status' => 'in_progress']);

        $page = Livewire::test(ListBuybackTransactions::class);
        $page
            ->assertSee('Lanjutkan')
            ->assertSee(InspectBuyback::getUrl([
                'transaction' => $transactionId,
                'item' => $itemId,
            ]))
            ->assertDontSee(CompleteBuyback::getUrl(['transaction' => $transactionId]));

        $this->get(InspectBuyback::getUrl([
            'transaction' => $transactionId,
            'item' => $itemId,
        ]))
            ->assertOk()
            ->assertSee('Lanjut ke penyelesaian')
            ->assertSee(CompleteBuyback::getUrl(['transaction' => $transactionId]));

        $this->get(CompleteBuyback::getUrl(['transaction' => $transactionId]))
            ->assertOk();

        $this->assertDatabaseHas('buyback_transactions', [
            'transaction_id' => $transactionId,
            'transaction_status' => 'in_inspection',
        ]);

        Livewire::test(ListBuybackTransactions::class)
            ->assertSee('Lanjutkan')
            ->assertSee(CompleteBuyback::getUrl(['transaction' => $transactionId]))
            ->assertDontSee(InspectBuyback::getUrl([
                'transaction' => $transactionId,
                'item' => $itemId,
            ]));
    }

    public function test_transaction_list_resumes_verification_after_receipt_information_is_saved(): void
    {
        [$transactionId] = $this->createScannerTransaction();
        DB::table('buyback_transactions')
            ->where('transaction_id', $transactionId)
            ->update(['expected_item_count' => 2]);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        Livewire::test(ListBuybackTransactions::class)
            ->assertSee('Lanjutkan')
            ->assertSee(VerifyBuyback::getUrl(['transaction' => $transactionId]));
    }

    public function test_transaction_list_resumes_goldbar_reception_in_manual_inspection(): void
    {
        [$transactionId] = $this->createScannerTransaction();
        $goldTypes = $this->createSupportedReceptionGoldTypes();
        DB::table('buyback_transactions')
            ->where('transaction_id', $transactionId)
            ->update(['expected_item_count' => 1]);
        DB::table('buyback_transaction_type_targets')->insert([
            'transaction_id' => $transactionId,
            'gold_type_id' => $goldTypes['kilobar'],
            'quantity' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        Livewire::test(ListBuybackTransactions::class)
            ->assertSee('Lanjutkan')
            ->assertSee(InspectBuyback::getUrl([
                'transaction' => $transactionId,
                'item' => 0,
            ]))
            ->assertDontSee(VerifyBuyback::getUrl(['transaction' => $transactionId]));
    }

    public function test_role_permissions_are_grouped_and_saved_from_their_categories(): void
    {
        $user = $this->createUser('active');
        $this->actingAs($user);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        Livewire::test(CreateAccessRole::class)
            ->assertFormFieldExists('permission_groups.dashboard')
            ->assertFormFieldExists('permission_groups.buyback')
            ->assertFormFieldExists('permission_groups.master_data')
            ->assertFormFieldExists('permission_groups.access_management')
            ->fillForm([
                'name' => 'Role Kategori Test',
                'guard_name' => 'web',
                'status' => 'active',
                'permission_groups' => [
                    'dashboard' => ['dashboard.view'],
                    'buyback' => ['buyback.scan'],
                    'master_data' => [
                        'inspection.checklists.manage',
                        'inspection.recommendations.manage',
                    ],
                    'access_management' => [],
                ],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $role = AccessRole::query()->where('name', 'Role Kategori Test')->firstOrFail();
        $operator = AccessRole::query()->where('name', 'Operator Buyback')->firstOrFail();
        $inspector = AccessRole::query()->where('name', 'Pemeriksa QC')->firstOrFail();

        $this->assertTrue($role->hasPermissionTo('dashboard.view'));
        $this->assertTrue($role->hasPermissionTo('buyback.scan'));
        $this->assertTrue($role->hasPermissionTo('inspection.checklists.manage'));
        $this->assertTrue($role->hasPermissionTo('inspection.recommendations.manage'));
        $this->assertArrayHasKey('buyback.inspect', RoleResource::permissionOptionsForCategory('buyback'));
        $this->assertArrayHasKey('transactions.view', RoleResource::permissionOptionsForCategory('buyback'));
        $this->assertArrayHasKey('items.view', RoleResource::permissionOptionsForCategory('buyback'));
        $this->assertArrayHasKey('partners.view', RoleResource::permissionOptionsForCategory('master_data'));
        $this->assertArrayHasKey('partners.create', RoleResource::permissionOptionsForCategory('master_data'));
        $this->assertArrayHasKey('partners.update', RoleResource::permissionOptionsForCategory('master_data'));
        $this->assertArrayNotHasKey('partners.delete', RoleResource::permissionOptionsForCategory('master_data'));
        $this->assertArrayNotHasKey('transactions.delete', RoleResource::permissionOptionsForCategory('buyback'));
        $this->assertArrayNotHasKey('items.delete', RoleResource::permissionOptionsForCategory('buyback'));
        $this->assertNotContains('partners.delete', RoleResource::selectedPermissionNames([
            'master_data' => ['partners.delete'],
        ]));
        $this->assertArrayHasKey('inspection.checklists.manage', RoleResource::permissionOptionsForCategory('master_data'));
        $this->assertArrayHasKey('inspection.recommendations.manage', RoleResource::permissionOptionsForCategory('master_data'));
        $this->assertFalse($role->hasPermissionTo('buyback.inspect'));
        $this->assertTrue($operator->hasPermissionTo('buyback.inspect'));
        $this->assertTrue($inspector->hasPermissionTo('buyback.inspect'));
        $this->assertFalse($operator->hasPermissionTo('inspection.checklists.manage'));
        $this->assertFalse($inspector->hasPermissionTo('inspection.checklists.manage'));

        $this->get(RoleResource::getUrl('edit', ['record' => $role]))
            ->assertOk()
            ->assertSee('Data Master')
            ->assertSee('Kelola rekomendasi QC');
    }

    public function test_role_view_shows_permissions_as_read_only_checkboxes_with_assigned_permissions_checked(): void
    {
        $user = $this->createUser('active');
        AccessPermission::query()->create([
            'name' => 'legacy.audit',
            'guard_name' => 'web',
            'display_name' => 'Izin lama',
        ]);
        $role = AccessRole::findOrCreate('Role Detail Test', 'web');
        $role->syncPermissions([
            'dashboard.view',
            'transactions.view',
            'items.view',
            'buyback.inspect',
            'inspection.checklists.manage',
            'inspection.recommendations.manage',
            'legacy.audit',
        ]);

        $this->actingAs($user);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        Livewire::test(ListRoles::class)
            ->mountTableAction('view', $role)
            ->assertTableActionDataSet([
                'view_permission_groups' => [
                    'dashboard' => ['dashboard.view'],
                    'buyback' => ['items.view', 'transactions.view', 'buyback.inspect'],
                    'master_data' => [
                        'inspection.checklists.manage',
                        'inspection.recommendations.manage',
                    ],
                    'access_management' => [],
                    'other' => ['legacy.audit'],
                ],
            ])
            ->assertFormFieldIsDisabled('view_permission_groups.dashboard', 'mountedTableActionForm')
            ->assertSee('Lihat dashboard')
            ->assertSee('Lihat transaksi, detail bobot QC, dan receipt buyback')
            ->assertSee('Lihat barang buyback dan detail bobot QC per barang')
            ->assertSee('Periksa kondisi dan bobot QC emas')
            ->assertSee('Kelola rekomendasi QC')
            ->assertSee('Izin lama')
            ->assertSee('Selesaikan transaksi buyback');
    }

    public function test_empty_resource_row_area_has_no_action_or_edit_url(): void
    {
        $user = $this->createUser('active');
        $role = AccessRole::findOrCreate('Role Row Test', 'web');

        $this->actingAs($user);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $roleTable = Livewire::test(ListRoles::class)->instance()->getTable();
        $userTable = Livewire::test(ListUsers::class)->instance()->getTable();

        $this->assertNull($roleTable->getRecordAction($role));
        $this->assertNull($roleTable->getRecordUrl($role));
        $this->assertNull($userTable->getRecordAction($user));
        $this->assertNull($userTable->getRecordUrl($user));
    }

    public function test_recent_transactions_widget_rows_have_no_click_action_or_url(): void
    {
        $this->createUser('active');
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $table = Livewire::test(RecentBuybackTransactions::class)
            ->instance()
            ->getTable();

        $transaction = new BuybackTransaction;

        $this->assertNull($table->getRecordAction($transaction));
        $this->assertNull($table->getRecordUrl($transaction));
    }

    public function test_recent_transactions_widget_shows_only_five_latest_without_pagination(): void
    {
        $user = $this->createUser('active');
        $this->actingAs($user);
        $now = now();
        $channelIds = [];

        foreach (['Recent Widget Main', 'Recent Widget Old'] as $channelName) {
            $channelIds[] = DB::table('channels')->insertGetId([
                'channel_name' => $channelName,
                'status' => 'active',
                'created_at' => $now,
                'updated_at' => $now,
            ], 'channel_id');
        }
        foreach ($channelIds as $channelId) {
            $this->assignChannelToDepartment($channelId, (int) $user->department_id);
        }

        $transactions = [];

        foreach (range(1, 8) as $index) {
            $channelId = $index === 1 ? $channelIds[1] : $channelIds[0];
            $transaction = $this->createDashboardTransaction(
                $user,
                $channelId,
                sprintf('BB-RECENT-%02d', $index),
                'received',
            );
            DB::table('buyback_transactions')
                ->where('transaction_id', $transaction->transaction_id)
                ->update([
                    'received_date' => $now->copy()->subDays(8 - $index)->toDateString(),
                    'transaction_status' => $index === 8 ? 'completed' : 'received',
                ]);
            $transactions[$index] = $transaction->fresh();
        }

        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $widget = Livewire::test(RecentBuybackTransactions::class)
            ->assertCanSeeTableRecords(array_slice($transactions, 3, 5, true))
            ->assertCanNotSeeTableRecords(array_slice($transactions, 0, 3, true))
            ->assertSeeInOrder([
                'BB-RECENT-08',
                'BB-RECENT-07',
                'BB-RECENT-06',
                'BB-RECENT-05',
                'BB-RECENT-04',
            ])
            ->assertSee('Pelaksana')
            ->assertSee('Lihat detail')
            ->assertTableActionVisible('viewDetails', $transactions[8])
            ->assertTableActionVisible('viewDetails', $transactions[7])
            ->assertSee(BuybackTransactionDetails::getUrl([
                'record' => $transactions[8]->getKey(),
                'from' => 'dashboard',
            ]), false);

        $this->get(BuybackTransactionDetails::getUrl([
            'record' => $transactions[8]->getKey(),
            'from' => 'dashboard',
        ]))
            ->assertOk()
            ->assertSee('href="'.Dashboard::getUrl().'"', false)
            ->assertSee('Kembali ke dashboard');

        $this->assertCount(5, $widget->instance()->getTableRecords());
        $columnLabels = array_values(array_map(
            fn ($column): ?string => $column->getLabel(),
            $widget->instance()->getTable()->getColumns(),
        ));
        $this->assertSame([
            'Nomor Transaksi',
            'Channel',
            'Pelaksana',
            'Tanggal Penerimaan',
            'Nomor Surat',
            'Jumlah Barang',
            'Status',
            'Peringatan',
            'Catatan QC',
        ], $columnLabels);
        $this->assertStringNotContainsString('fi-ta-pagination', $widget->html());
        $this->assertStringNotContainsString('Per page', $widget->html());

        Livewire::test(RecentBuybackTransactions::class)
            ->searchTable('BB-RECENT-01')
            ->assertCountTableRecords(1)
            ->assertCanSeeTableRecords([$transactions[1]]);

        Livewire::test(RecentBuybackTransactions::class, [
            'filters' => [
                'department_id' => $user->department_id,
                'channel_id' => $channelIds[1],
            ],
        ])
            ->assertSee('BB-RECENT-01')
            ->assertDontSee('BB-RECENT-08');
    }

    public function test_weight_discrepancy_widget_only_shows_items_above_the_tolerance(): void
    {
        [$transactionId, , , $goldTypeId] = $this->createScannerTransaction(withProduct: true);
        app(InspectionChecklistSeeder::class)->run();
        $checklistId = $this->checklistId($goldTypeId, 'Berat Emas');
        $now = now();
        $items = [];

        foreach ([
            ['code' => 'WEIGHT-DIFF-ABOVE', 'qr' => '10.000', 'qc' => '10.011', 'result' => 'fail'],
            ['code' => 'WEIGHT-DIFF-AT-LIMIT', 'qr' => '10.000', 'qc' => '10.010', 'result' => 'pass'],
            ['code' => 'WEIGHT-DIFF-BELOW', 'qr' => '10.000', 'qc' => '10.009', 'result' => 'pass'],
            ['code' => 'WEIGHT-DIFF-NO-QC', 'qr' => '10.000', 'qc' => null, 'result' => null],
        ] as $testCase) {
            $itemId = DB::table('buyback_items')->insertGetId([
                'transaction_id' => $transactionId,
                'gold_type_id' => $goldTypeId,
                'identification_method' => 'barcode',
                'identification_code' => $testCase['code'],
                'production_code_snapshot' => $testCase['code'],
                'weight_snapshot' => $testCase['qr'],
                'item_status' => $testCase['result'] === 'fail' ? 'rejected' : 'approved',
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            if ($testCase['qc'] === null) {
                continue;
            }

            $inspectionId = DB::table('inspections')->insertGetId([
                'item_id' => $itemId,
                'inspected_by' => auth()->id(),
                'result_status' => $testCase['result'] === 'fail' ? 'rejected' : 'approved',
                'inspected_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ], 'inspection_id');
            DB::table('inspection_details')->insert([
                'inspection_id' => $inspectionId,
                'checklist_id' => $checklistId,
                'checklist_name_snapshot' => 'Berat Emas',
                'result' => $testCase['result'],
                'manual_value' => $testCase['qc'],
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $items[$testCase['code']] = $itemId;
        }

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $visibleItems = BuybackItem::query()
            ->whereIn('item_id', [$items['WEIGHT-DIFF-ABOVE']])
            ->get();
        $hiddenItems = BuybackItem::query()
            ->whereIn('item_id', [
                $items['WEIGHT-DIFF-AT-LIMIT'],
                $items['WEIGHT-DIFF-BELOW'],
            ])
            ->get();

        Livewire::test(WeightDiscrepancies::class)
            ->assertCountTableRecords(1)
            ->assertCanSeeTableRecords($visibleItems)
            ->assertCanNotSeeTableRecords($hiddenItems)
            ->assertSee('WEIGHT-DIFF-ABOVE')
            ->assertSee('0,011 g')
            ->assertSee('Ditolak')
            ->assertDontSee('WEIGHT-DIFF-NO-QC');

        $this->get('/admin')
            ->assertOk()
            ->assertSeeInOrder([
                'Riwayat Transaksi Buyback Terbaru',
            ])
            ->assertDontSee('Rekap Selisih Berat QR vs QC (di atas 0,010 g)')
            ->assertDontSee('WEIGHT-DIFF-ABOVE')
            ->assertDontSee('WEIGHT-DIFF-AT-LIMIT');
    }

    public function test_dashboard_monitoring_shows_status_counts_and_filters_transactions(): void
    {
        $user = $this->createUser('active');
        $otherUser = $this->createUser('inactive');
        $now = now();
        $channelIds = [];

        foreach (['Channel Monitor A', 'Channel Monitor B'] as $channelName) {
            $channelIds[] = DB::table('channels')->insertGetId([
                'channel_name' => $channelName,
                'status' => 'active',
                'created_at' => $now,
                'updated_at' => $now,
            ], 'channel_id');
        }
        foreach ($channelIds as $channelId) {
            $this->assignChannelToDepartment($channelId, (int) $user->department_id);
        }

        $transactionIds = [];

        foreach ([
            [
                'transaction_number' => 'BB-MONITOR-001',
                'channel_id' => $channelIds[0],
                'created_by' => $user->user_id,
                'received_date' => '2026-10-25',
                'transaction_status' => 'received',
            ],
            [
                'transaction_number' => 'BB-MONITOR-002',
                'channel_id' => $channelIds[1],
                'created_by' => $otherUser->user_id,
                'received_date' => '2026-10-15',
                'transaction_status' => 'completed',
            ],
        ] as $transaction) {
            $transactionIds[] = DB::table('buyback_transactions')->insertGetId([
                ...$transaction,
                'letter_number' => $transaction['transaction_number'],
                'expected_item_count' => 1,
                'created_at' => $now,
                'updated_at' => $now,
            ], 'transaction_id');
        }

        $goldTypeId = DB::table('gold_types')->insertGetId([
            'type_name' => 'Gold Monitor',
            'status' => 'active',
            'created_at' => $now,
            'updated_at' => $now,
        ], 'gold_type_id');
        DB::table('buyback_items')->insert([
            'transaction_id' => $transactionIds[0],
            'gold_type_id' => $goldTypeId,
            'identification_method' => 'barcode',
            'identification_code' => 'MONITOR-ITEM-001',
            'item_status' => 'pending',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($user);

        Livewire::test(BuybackStats::class)
            ->assertSeeInOrder([
                'Total Transaksi',
                '2',
                'Menunggu Verifikasi',
                '1',
                'Transaksi Tertunda',
                '0',
                'Sedang Diproses',
                '0',
                'Barang Ditolak',
                '0',
                'Selesai',
                '1',
            ])
            ->assertSee('Transaksi yang menunggu verifikasi')
            ->assertSee('Belum diperbarui selama lebih dari 24 jam')
            ->assertSee('Transaksi sedang dalam pemeriksaan atau penyelesaian')
            ->assertDontSee('Total Barang Terverifikasi')
            ->assertDontSee('Belum Diperiksa');

        $transactions = BuybackTransaction::query()
            ->whereIn('transaction_id', $transactionIds)
            ->get();

        Livewire::test(RecentBuybackTransactions::class, [
            'filters' => [
                'department_id' => $user->department_id,
                'channel_id' => $channelIds[0],
            ],
        ])
            ->assertSee('BB-MONITOR-001')
            ->assertDontSee('BB-MONITOR-002');

        Livewire::test(RecentBuybackTransactions::class)
            ->filterTable('created_by', $user->user_id)
            ->assertCanSeeTableRecords([$transactions->firstWhere('transaction_id', $transactionIds[0])])
            ->assertCanNotSeeTableRecords([$transactions->firstWhere('transaction_id', $transactionIds[1])]);

        Livewire::test(RecentBuybackTransactions::class)
            ->filterTable('received_date', [
                'from' => '2026-10-20',
                'until' => '2026-10-30',
            ])
            ->assertCanSeeTableRecords([$transactions->firstWhere('transaction_id', $transactionIds[0])])
            ->assertCanNotSeeTableRecords([$transactions->firstWhere('transaction_id', $transactionIds[1])])
            ->assertSee('1 belum diperiksa');
    }

    public function test_dashboard_data_and_performer_options_are_scoped_to_non_admin_department(): void
    {
        $now = now();
        $mis = Department::query()->create([
            'department_name' => 'MIS',
            'status' => 'active',
        ]);
        $retail = Department::query()->create([
            'department_name' => 'Retail',
            'status' => 'active',
        ]);
        $operator = $this->createUser('active');
        $operatorRole = Role::query()->firstOrCreate(
            ['role_name' => 'Operator Buyback'],
            ['status' => 'active'],
        );
        $operator->update([
            'email' => 'joni.mis@example.test',
            'full_name' => 'Joni Hendrawan',
            'department_id' => $mis->department_id,
            'role_id' => $operatorRole->role_id,
        ]);
        $operator->syncRoles('Operator Buyback');
        $misColleague = $this->createUser('pending');
        $misColleague->update([
            'email' => 'mis.colleague@example.test',
            'department_id' => $mis->department_id,
        ]);

        $retailUser = $this->createUser('inactive');
        $retailUser->update([
            'email' => 'retail.operator@example.test',
            'department_id' => $retail->department_id,
        ]);

        $channelId = DB::table('channels')->insertGetId([
            'channel_name' => 'Dashboard Department Scope',
            'status' => 'active',
            'created_at' => $now,
            'updated_at' => $now,
        ], 'channel_id');
        $this->assignChannelToDepartment($channelId, $mis->department_id);
        $misTransaction = $this->createDashboardTransaction(
            $operator,
            $channelId,
            'BB-DASH-MIS',
            'received',
        );
        $retailTransaction = $this->createDashboardTransaction(
            $retailUser,
            $channelId,
            'BB-DASH-RETAIL',
            'completed',
        );
        $goldTypeId = DB::table('gold_types')->insertGetId([
            'type_name' => 'Dashboard Gold',
            'status' => 'active',
            'created_at' => $now,
            'updated_at' => $now,
        ], 'gold_type_id');
        DB::table('buyback_items')->insert([
            [
                'transaction_id' => $misTransaction->transaction_id,
                'gold_type_id' => $goldTypeId,
                'identification_method' => 'barcode',
                'identification_code' => 'DASH-MIS-ITEM',
                'weight_snapshot' => null,
                'item_status' => 'pending',
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'transaction_id' => $retailTransaction->transaction_id,
                'gold_type_id' => $goldTypeId,
                'identification_method' => 'barcode',
                'identification_code' => 'DASH-RETAIL-ITEM',
                'weight_snapshot' => '10.000',
                'item_status' => 'rejected',
                'created_at' => $now,
                'updated_at' => $now,
            ],
        ]);

        app(InspectionChecklistSeeder::class)->run();
        $retailItemId = DB::table('buyback_items')
            ->where('identification_code', 'DASH-RETAIL-ITEM')
            ->value('item_id');
        $inspectionId = DB::table('inspections')->insertGetId([
            'item_id' => $retailItemId,
            'inspected_by' => $retailUser->user_id,
            'result_status' => 'rejected',
            'inspected_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ], 'inspection_id');
        DB::table('inspection_details')->insert([
            'inspection_id' => $inspectionId,
            'checklist_id' => $this->checklistId($goldTypeId, 'Berat Emas'),
            'checklist_name_snapshot' => 'Berat Emas',
            'result' => 'fail',
            'manual_value' => '10.020',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($operator);

        Livewire::test(BuybackStats::class)
            ->assertSeeInOrder([
                'Total Transaksi',
                '1',
                'Menunggu Verifikasi',
                '1',
                'Transaksi Tertunda',
                '0',
                'Sedang Diproses',
                '0',
                'Barang Ditolak',
                '0',
                'Selesai',
                '0',
            ])
            ->assertDontSee('Total Barang Terverifikasi')
            ->assertDontSee('Belum Diperiksa');

        $table = Livewire::test(RecentBuybackTransactions::class)
            ->assertTableFilterHidden('department_id')
            ->assertTableFilterVisible('channel_id')
            ->assertTableFilterVisible('created_by')
            ->assertCanSeeTableRecords([$misTransaction])
            ->assertCanNotSeeTableRecords([$retailTransaction]);

        $this->assertSame(
            [$channelId => 'Dashboard Department Scope'],
            $table->instance()->getTable()->getFilter('channel_id')->getOptions(),
        );
        $this->assertSame(
            [$operator->user_id, $misColleague->user_id],
            array_keys($table->instance()->getTable()->getFilter('created_by')->getOptions()),
        );

        Livewire::test(WeightDiscrepancies::class)
            ->assertCountTableRecords(0)
            ->assertDontSee('DASH-RETAIL-ITEM');

        $this->get('/admin')
            ->assertOk()
            ->assertSee('BB-DASH-MIS')
            ->assertSee('Channel')
            ->assertDontSee('BB-DASH-RETAIL')
            ->assertDontSee('DASH-RETAIL-ITEM')
            ->assertDontSee('Rekap Selisih Berat QR vs QC (di atas 0,010 g)');
        Livewire::test(Dashboard::class)
            ->assertFormFieldIsHidden('department_id', 'filtersForm')
            ->assertFormFieldIsVisible('channel_id', 'filtersForm')
            ->assertFormFieldExists(
                'channel_id',
                'filtersForm',
                fn (Select $field): bool => $field->getOptions() === [
                    $channelId => 'Dashboard Department Scope',
                ],
            );

        Livewire::test(BuybackStats::class, [
            'filters' => [
                'department_id' => $retail->department_id,
                'channel_id' => $channelId,
            ],
        ])
            ->assertSeeInOrder([
                'Total Transaksi',
                '1',
                'Menunggu Verifikasi',
                '1',
                'Transaksi Tertunda',
                '0',
                'Sedang Diproses',
                '0',
                'Barang Ditolak',
                '0',
                'Selesai',
                '0',
            ]);
        Livewire::test(RecentBuybackTransactions::class, [
            'filters' => [
                'department_id' => $retail->department_id,
                'channel_id' => $channelId,
            ],
        ])
            ->assertSee('BB-DASH-MIS')
            ->assertDontSee('BB-DASH-RETAIL');

        Livewire::test(RecentBuybackTransactions::class)
            ->set('tableFilters.department_id.value', $retail->department_id)
            ->assertCanNotSeeTableRecords([$retailTransaction]);
    }

    public function test_dashboard_administrators_see_all_departments_and_filter_performers_by_department(): void
    {
        $now = now();
        $admin = $this->createUser('active');
        $mis = Department::query()->create([
            'department_name' => 'MIS',
            'status' => 'active',
        ]);
        $retail = Department::query()->create([
            'department_name' => 'Retail',
            'status' => 'active',
        ]);
        $misUser = $this->createUser('inactive');
        $misUser->update([
            'email' => 'mis.operator@example.test',
            'full_name' => 'MIS Operator',
            'department_id' => $mis->department_id,
        ]);
        $retailUser = $this->createUser('pending');
        $retailUser->update([
            'email' => 'retail.operator@example.test',
            'full_name' => 'Retail Operator',
            'department_id' => $retail->department_id,
        ]);
        $performerRole = Role::query()->create([
            'role_name' => 'Recent History Performer',
            'status' => 'active',
        ]);
        $performerAccessRole = AccessRole::findOrCreate('Recent History Performer', 'web');
        foreach ([$misUser, $retailUser] as $performer) {
            $performer->update([
                'role_id' => $performerRole->role_id,
                'status' => 'active',
            ]);
            $performer->syncRoles($performerAccessRole);
        }
        $channelId = DB::table('channels')->insertGetId([
            'channel_name' => 'Dashboard Admin Scope',
            'status' => 'active',
            'created_at' => $now,
            'updated_at' => $now,
        ], 'channel_id');
        $this->assignChannelToDepartment($channelId, $mis->department_id);
        $this->assignChannelToDepartment($channelId, $retail->department_id);
        $misTransaction = $this->createDashboardTransaction(
            $misUser,
            $channelId,
            'BB-ADMIN-MIS',
            'received',
        );
        $retailTransaction = $this->createDashboardTransaction(
            $retailUser,
            $channelId,
            'BB-ADMIN-RETAIL',
            'completed',
        );

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($admin);

        Livewire::test(BuybackStats::class)
            ->assertSeeInOrder([
                'Total Transaksi',
                '2',
                'Menunggu Verifikasi',
                '1',
                'Transaksi Tertunda',
                '0',
                'Sedang Diproses',
                '0',
                'Barang Ditolak',
                '0',
                'Selesai',
                '1',
            ])
            ->assertDontSee('Total Barang Terverifikasi')
            ->assertDontSee('Belum Diperiksa');

        $goldTypeId = DB::table('gold_types')->insertGetId([
            'type_name' => 'Dashboard QC',
            'status' => 'active',
            'created_at' => $now,
            'updated_at' => $now,
        ], 'gold_type_id');
        DB::table('buyback_items')->insert([
            'transaction_id' => $retailTransaction->transaction_id,
            'gold_type_id' => $goldTypeId,
            'identification_method' => 'barcode',
            'identification_code' => 'BB-ADMIN-QC-ITEM',
            'item_status' => 'rejected',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $table = Livewire::test(RecentBuybackTransactions::class)
            ->assertTableFilterVisible('stale')
            ->assertTableFilterVisible('department_id')
            ->assertTableFilterVisible('channel_id')
            ->assertTableFilterVisible('created_by')
            ->assertTableFilterVisible('transaction_status')
            ->assertTableFilterVisible('received_date')
            ->assertCanSeeTableRecords([$misTransaction, $retailTransaction]);
        $getFilterSelect = fn (string $name): Select => $table->instance()
            ->getTable()
            ->getFilter($name)
            ->getFormSchema()[0];

        $this->assertSame(
            [
                'transaction_number',
                'channel_name_snapshot',
                'creator.full_name',
                'received_date',
                'letter_number',
                'items_count',
                'transaction_status',
                'workflow_delay',
                'rejected_items_count',
            ],
            array_keys($table->instance()->getTable()->getColumns()),
        );
        $this->assertSame(
            [
                'Nomor Transaksi',
                'Channel',
                'Pelaksana',
                'Tanggal Penerimaan',
                'Nomor Surat',
                'Jumlah Barang',
                'Status',
                'Peringatan',
                'Catatan QC',
            ],
            array_values(array_map(
                fn ($column): ?string => $column->getLabel(),
                $table->instance()->getTable()->getColumns(),
            )),
        );
        $this->assertSame('Detail', $table->instance()->getTable()->getActionsColumnLabel());
        $table
            ->assertTableColumnStateSet('rejected_items_count', 1, record: $retailTransaction->getKey())
            ->assertSee('1 barang ditolak')
            ->assertTableActionExists('viewDetails');

        $this->assertSame(
            ['stale', 'department_id', 'channel_id', 'created_by', 'transaction_status', 'received_date'],
            array_keys($table->instance()->getTable()->getFilters(withHidden: true)),
        );
        $this->assertSame(
            ['Tertunda 24 jam', 'Departemen', 'Channel', 'Pelaksana', 'Status', 'Tanggal'],
            array_values(array_map(
                fn ($filter): ?string => $filter->getLabel(),
                $table->instance()->getTable()->getFilters(withHidden: true),
            )),
        );
        $this->assertSame(
            ['Dari tanggal', 'Sampai tanggal'],
            array_map(
                fn ($field): ?string => $field->getLabel(),
                $table->instance()->getTable()->getFilter('received_date')->getFormSchema(),
            ),
        );
        $this->assertSame(
            [$mis->department_id => 'MIS', $retail->department_id => 'Retail'],
            $table->instance()->getTable()->getFilter('department_id')->getOptions(),
        );
        $this->assertSame([], $table->instance()->getTable()->getFilter('channel_id')->getOptions());
        $this->assertSame([], $table->instance()->getTable()->getFilter('created_by')->getOptions());
        $this->assertSame([], $getFilterSelect('channel_id')->getOptions());
        $this->assertSame([], $getFilterSelect('created_by')->getOptions());

        $table->set('tableFilters.department_id.value', $mis->department_id);
        $this->assertSame(
            [$channelId => 'Dashboard Admin Scope'],
            $table->instance()->getTable()->getFilter('channel_id')->getOptions(),
        );
        $this->assertSame(
            [$misUser->user_id => 'MIS Operator'],
            $table->instance()->getTable()->getFilter('created_by')->getOptions(),
        );
        $this->assertSame(
            [$misUser->user_id => 'MIS Operator'],
            $getFilterSelect('created_by')->getOptions(),
        );
        $this->assertSame(
            [$misUser->user_id => 'MIS Operator'],
            $getFilterSelect('created_by')->getSearchResults('MIS'),
        );

        $table
            ->set('tableFilters.channel_id.value', $channelId)
            ->set('tableFilters.created_by.value', $misUser->user_id);
        $this->assertSame(
            [$misUser->user_id => 'MIS Operator'],
            $getFilterSelect('created_by')->getSearchResults('MIS'),
        );
        $table->set('tableFilters.department_id.value', $retail->department_id);
        $this->assertNull($table->get('tableFilters.channel_id.value'));
        $this->assertNull($table->get('tableFilters.created_by.value'));
        $this->assertSame(
            [$channelId => 'Dashboard Admin Scope'],
            $table->instance()->getTable()->getFilter('channel_id')->getOptions(),
        );
        $this->assertSame(
            [$retailUser->user_id => 'Retail Operator'],
            $table->instance()->getTable()->getFilter('created_by')->getOptions(),
        );
        $this->assertSame(
            [$retailUser->user_id => 'Retail Operator'],
            $getFilterSelect('created_by')->getSearchResults('Retail'),
        );
        $table
            ->assertCanSeeTableRecords([$retailTransaction])
            ->assertCanNotSeeTableRecords([$misTransaction]);

        Livewire::test(RecentBuybackTransactions::class, [
            'filters' => ['department_id' => $mis->department_id, 'channel_id' => null],
        ])
            ->assertSee('BB-ADMIN-MIS')
            ->assertDontSee('BB-ADMIN-RETAIL');
    }

    public function test_dashboard_department_and_channel_filters_reactively_scope_statistics_and_history(): void
    {
        $now = now();
        $mis = Department::query()->create([
            'department_name' => 'Business Operation',
            'status' => 'active',
        ]);
        $retail = Department::query()->create([
            'department_name' => 'Retail',
            'status' => 'active',
        ]);
        $administratorDepartment = Department::query()->create([
            'department_name' => 'MIS',
            'status' => 'active',
        ]);
        $legacyAdministratorDepartment = Department::query()->create([
            'department_name' => 'Legacy Administrator Office',
            'status' => 'active',
        ]);
        $admin = $this->createUser('active');
        $admin->update(['department_id' => $administratorDepartment->department_id]);
        $legacyAdmin = $this->createUser('suspended');
        $legacyAdminRole = Role::query()->firstOrCreate(
            ['role_name' => 'Administrator'],
            ['status' => 'active'],
        );
        $legacyAdmin->syncRoles([]);
        $legacyAdmin->update([
            'department_id' => $legacyAdministratorDepartment->department_id,
            'role_id' => $legacyAdminRole->role_id,
        ]);
        $mixedDepartment = Department::query()->create([
            'department_name' => 'Operations with Admin',
            'status' => 'active',
        ]);
        $mixedAdmin = $this->createUser('inactive');
        $mixedAdmin->update(['department_id' => $mixedDepartment->department_id]);
        $operatorLegacyRole = Role::query()->firstOrCreate(
            ['role_name' => 'Dashboard Operator'],
            ['status' => 'active'],
        );
        $operatorAccessRole = AccessRole::findOrCreate('Dashboard Operator', 'web');
        $operator = $this->createUser('mixed-operator');
        $operator->update([
            'department_id' => $mixedDepartment->department_id,
            'role_id' => $operatorLegacyRole->role_id,
        ]);
        $operator->syncRoles($operatorAccessRole);

        $misChannelId = DB::table('channels')->insertGetId([
            'channel_name' => 'Dashboard MIS Channel',
            'status' => 'active',
            'created_at' => $now,
            'updated_at' => $now,
        ], 'channel_id');
        $retailChannelId = DB::table('channels')->insertGetId([
            'channel_name' => 'Dashboard Retail Channel',
            'status' => 'active',
            'created_at' => $now,
            'updated_at' => $now,
        ], 'channel_id');
        $inactiveChannelId = DB::table('channels')->insertGetId([
            'channel_name' => 'Dashboard Inactive Channel',
            'status' => 'inactive',
            'created_at' => $now,
            'updated_at' => $now,
        ], 'channel_id');
        $inactiveMappingChannelId = DB::table('channels')->insertGetId([
            'channel_name' => 'Dashboard Inactive Mapping Channel',
            'status' => 'active',
            'created_at' => $now,
            'updated_at' => $now,
        ], 'channel_id');
        $this->assignChannelToDepartment($misChannelId, $mis->department_id);
        $this->assignChannelToDepartment($retailChannelId, $retail->department_id);
        $this->assignChannelToDepartment($inactiveChannelId, $mis->department_id);
        $this->assignChannelToDepartment($inactiveMappingChannelId, $mis->department_id);
        DB::table('channel_department')
            ->where('channel_id', $inactiveMappingChannelId)
            ->update(['status' => 'inactive']);

        $misTransaction = $this->createDashboardTransaction(
            $admin,
            $misChannelId,
            'BB-FILTER-MIS',
            'received',
        );
        $misTransaction->update(['department_id' => $mis->department_id]);
        $retailTransaction = $this->createDashboardTransaction(
            $admin,
            $retailChannelId,
            'BB-FILTER-RETAIL',
            'completed',
        );
        $retailTransaction->update(['department_id' => $retail->department_id]);

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($admin);

        $this->get('/admin')
            ->assertOk()
            ->assertSee('Filter monitoring')
            ->assertSee('Departemen')
            ->assertSee('Channel');
        $dashboardFilters = Livewire::test(Dashboard::class)
            ->assertFormFieldIsVisible('department_id', 'filtersForm')
            ->assertFormFieldIsVisible('channel_id', 'filtersForm')
            ->assertFormFieldIsDisabled('channel_id', 'filtersForm');
        Livewire::test(Dashboard::class, [
            'filters' => [
                'department_id' => $administratorDepartment->department_id,
                'channel_id' => $misChannelId,
            ],
        ])
            ->assertSet('filters.department_id', null)
            ->assertSet('filters.channel_id', null);
        $monitoringFields = $dashboardFilters->instance()->getFiltersForm()->getFlatFields(withHidden: true);
        $this->assertSame(['department_id', 'channel_id'], array_keys($monitoringFields));
        $this->assertSame(
            ['Departemen', 'Channel'],
            array_values(array_map(
                fn ($field): ?string => $field->getLabel(),
                $monitoringFields,
            )),
        );
        $this->assertArrayNotHasKey('stale', $dashboardFilters->get('filters') ?? []);
        $dashboardFilters->assertFormFieldExists(
            'department_id',
            'filtersForm',
            fn (Select $field): bool => ! array_key_exists(
                $administratorDepartment->department_id,
                $field->getOptions(),
            )
                && ! array_key_exists(
                    $legacyAdministratorDepartment->department_id,
                    $field->getOptions(),
                )
                && array_key_exists($mis->department_id, $field->getOptions())
                && array_key_exists($retail->department_id, $field->getOptions())
                && array_key_exists($mixedDepartment->department_id, $field->getOptions()),
        );
        $dashboardFilters->assertFormFieldExists(
            'channel_id',
            'filtersForm',
            fn (Select $field): bool => $field->getOptions() === [],
        );
        $dashboardFilters->set('filters.department_id', $mis->department_id);
        $dashboardFilters->assertFormFieldIsEnabled('channel_id', 'filtersForm');
        $dashboardFilters->assertSee('Business Operation');
        $dashboardFilters->assertFormFieldExists(
            'channel_id',
            'filtersForm',
            fn (Select $field): bool => $field->getOptions() === [
                $misChannelId => 'Dashboard MIS Channel',
            ],
        );
        $dashboardFilters
            ->set('filters.channel_id', $misChannelId)
            ->set('filters.department_id', null);
        $this->assertNull($dashboardFilters->get('filters.channel_id'));
        $dashboardFilters->assertFormFieldIsDisabled('channel_id', 'filtersForm');
        $dashboardFilters->assertFormFieldExists(
            'channel_id',
            'filtersForm',
            fn (Select $field): bool => $field->getOptions() === [],
        );
        $dashboardFilters->set('filters.department_id', $retail->department_id);
        $dashboardFilters->assertFormFieldIsEnabled('channel_id', 'filtersForm');
        $dashboardFilters->assertFormFieldExists(
            'channel_id',
            'filtersForm',
            fn (Select $field): bool => $field->getOptions() === [
                $retailChannelId => 'Dashboard Retail Channel',
            ],
        );

        $historyFilters = Livewire::test(RecentBuybackTransactions::class);
        $this->assertSame(
            ['stale', 'department_id', 'channel_id', 'created_by', 'transaction_status', 'received_date'],
            array_keys($historyFilters->instance()->getTable()->getFilters(withHidden: true)),
        );
        $departmentOptions = $historyFilters->instance()->getTable()->getFilter('department_id')->getOptions();
        $this->assertSame('Business Operation', $departmentOptions[$mis->department_id]);
        $this->assertSame('Retail', $departmentOptions[$retail->department_id]);
        $this->assertSame('Operations with Admin', $departmentOptions[$mixedDepartment->department_id]);
        $this->assertArrayNotHasKey($administratorDepartment->department_id, $departmentOptions);
        $this->assertArrayNotHasKey($legacyAdministratorDepartment->department_id, $departmentOptions);
        $this->assertSame([], $historyFilters->instance()->getTable()->getFilter('channel_id')->getOptions());
        $this->assertSame([], $historyFilters->instance()->getTable()->getFilter('created_by')->getOptions());
        $historyFilters->filterTable('department_id', $mis->department_id);
        $this->assertSame(
            [$misChannelId => 'Dashboard MIS Channel'],
            $historyFilters->instance()->getTable()->getFilter('channel_id')->getOptions(),
        );
        $this->assertSame(
            [$admin->user_id => $admin->full_name],
            $historyFilters->instance()->getTable()->getFilter('created_by')->getOptions(),
        );
        $historyFilters
            ->filterTable('channel_id', $misChannelId)
            ->assertCanSeeTableRecords([$misTransaction])
            ->assertCanNotSeeTableRecords([$retailTransaction]);

        $historyWithDashboardScope = Livewire::test(RecentBuybackTransactions::class, [
            'filters' => [
                'department_id' => $retail->department_id,
                'channel_id' => $retailChannelId,
            ],
        ]);
        $this->assertSame(
            [$retail->department_id => 'Retail'],
            $historyWithDashboardScope->instance()->getTable()->getFilter('department_id')->getOptions(),
        );
        $this->assertSame(
            [$retailChannelId => 'Dashboard Retail Channel'],
            $historyWithDashboardScope->instance()->getTable()->getFilter('channel_id')->getOptions(),
        );
        $this->assertSame(
            [$admin->user_id => $admin->full_name],
            $historyWithDashboardScope->instance()->getTable()->getFilter('created_by')->getOptions(),
        );
        $historyWithDashboardScope
            ->filterTable('department_id', $retail->department_id)
            ->filterTable('channel_id', $retailChannelId)
            ->assertCanSeeTableRecords([$retailTransaction])
            ->assertCanNotSeeTableRecords([$misTransaction]);

        Livewire::test(BuybackStats::class, [
            'filters' => [
                'department_id' => $mis->department_id,
                'channel_id' => $misChannelId,
            ],
        ])
            ->assertSeeInOrder([
                'Total Transaksi',
                '1',
                'Menunggu Verifikasi',
                '1',
                'Transaksi Tertunda',
                '0',
                'Sedang Diproses',
                '0',
                'Barang Ditolak',
                '0',
                'Selesai',
                '0',
            ]);
        Livewire::test(RecentBuybackTransactions::class, [
            'filters' => [
                'department_id' => $mis->department_id,
                'channel_id' => $misChannelId,
            ],
        ])
            ->assertSee('BB-FILTER-MIS')
            ->assertDontSee('BB-FILTER-RETAIL');

        Livewire::test(BuybackStats::class, [
            'filters' => [
                'department_id' => $retail->department_id,
                'channel_id' => $retailChannelId,
            ],
        ])->assertSeeInOrder([
            'Total Transaksi',
            '1',
            'Menunggu Verifikasi',
            '0',
            'Transaksi Tertunda',
            '0',
            'Sedang Diproses',
            '0',
            'Barang Ditolak',
            '0',
            'Selesai',
            '1',
        ]);
        Livewire::test(RecentBuybackTransactions::class, [
            'filters' => [
                'department_id' => $retail->department_id,
                'channel_id' => $retailChannelId,
            ],
        ])->assertSee('BB-FILTER-RETAIL')
            ->assertDontSee('BB-FILTER-MIS');

        Livewire::test(BuybackStats::class, [
            'filters' => [
                'department_id' => $mis->department_id,
                'channel_id' => $retailChannelId,
            ],
        ])->assertSeeInOrder([
            'Total Transaksi',
            '0',
            'Menunggu Verifikasi',
            '0',
        ]);

        Livewire::test(BuybackStats::class, [
            'filters' => ['channel_id' => $retailChannelId],
        ])->assertSeeInOrder([
            'Total Transaksi',
            '1',
            'Menunggu Verifikasi',
            '0',
            'Transaksi Tertunda',
            '0',
            'Sedang Diproses',
            '0',
            'Barang Ditolak',
            '0',
            'Selesai',
            '1',
        ]);

        $operator = $this->createUser('pending');
        $operatorRole = Role::query()->firstOrCreate(
            ['role_name' => 'Dashboard Operator'],
            ['status' => 'active'],
        );
        $operatorAccessRole = AccessRole::findOrCreate('Dashboard Operator', 'web');
        $operatorAccessRole->syncPermissions(['dashboard.view']);
        $operator->update([
            'department_id' => $mis->department_id,
            'role_id' => $operatorRole->role_id,
            'status' => 'active',
        ]);
        $operator->syncRoles($operatorAccessRole);
        $this->actingAs($operator);

        $this->get('/admin')
            ->assertOk()
            ->assertSee('Channel')
            ->assertDontSee('BB-FILTER-RETAIL');
        Livewire::test(Dashboard::class)
            ->assertFormFieldIsHidden('department_id', 'filtersForm')
            ->assertFormFieldIsVisible('channel_id', 'filtersForm')
            ->assertFormFieldIsEnabled('channel_id', 'filtersForm')
            ->assertFormFieldExists(
                'channel_id',
                'filtersForm',
                fn (Select $field): bool => $field->getOptions() === [
                    $misChannelId => 'Dashboard MIS Channel',
                ],
            );
        $operatorHistoryFilters = Livewire::test(RecentBuybackTransactions::class)
            ->assertTableFilterHidden('department_id')
            ->assertTableFilterVisible('channel_id')
            ->assertTableFilterVisible('created_by');
        $this->assertSame(
            [$misChannelId => 'Dashboard MIS Channel'],
            $operatorHistoryFilters->instance()->getTable()->getFilter('channel_id')->getOptions(),
        );

        Livewire::test(BuybackStats::class, [
            'filters' => [
                'department_id' => $retail->department_id,
                'channel_id' => $misChannelId,
            ],
        ])
            ->assertSeeInOrder([
                'Total Transaksi',
                '1',
                'Menunggu Verifikasi',
                '1',
                'Transaksi Tertunda',
                '0',
                'Sedang Diproses',
                '0',
                'Barang Ditolak',
                '0',
                'Selesai',
                '0',
            ]);
        Livewire::test(RecentBuybackTransactions::class, [
            'filters' => [
                'department_id' => $retail->department_id,
                'channel_id' => $misChannelId,
            ],
        ])
            ->assertSee('BB-FILTER-MIS')
            ->assertDontSee('BB-FILTER-RETAIL');
    }

    public function test_transaction_tables_count_expected_goldbar_units_with_scanned_items(): void
    {
        $user = $this->createUser('active');
        $this->actingAs($user);
        app(GoldTypeSeeder::class)->run();
        $now = now();
        $channelId = DB::table('channels')->insertGetId([
            'channel_name' => 'Channel Item Count Test',
            'status' => 'active',
            'created_at' => $now,
            'updated_at' => $now,
        ], 'channel_id');
        $goldTypeIds = DB::table('gold_types')
            ->whereIn('type_name', ['Micro Minted', 'Minted', 'Kilobar'])
            ->pluck('gold_type_id', 'type_name');
        $transactions = [];

        foreach (['received', 'completed'] as $status) {
            $transaction = $this->createDashboardTransaction(
                $user,
                $channelId,
                "BB-ITEM-COUNT-{$status}",
                $status,
            );
            $transaction->update([
                'expected_item_count' => 6,
            ]);
            $transactions[$status] = $transaction;

            DB::table('buyback_transaction_type_targets')->insert([
                [
                    'transaction_id' => $transaction->getKey(),
                    'gold_type_id' => $goldTypeIds['Micro Minted'],
                    'quantity' => 2,
                    'gold_type_name_snapshot' => 'Micro Minted',
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
                [
                    'transaction_id' => $transaction->getKey(),
                    'gold_type_id' => $goldTypeIds['Minted'],
                    'quantity' => 2,
                    'gold_type_name_snapshot' => 'Minted',
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
                [
                    'transaction_id' => $transaction->getKey(),
                    'gold_type_id' => $goldTypeIds['Kilobar'],
                    'quantity' => 2,
                    'gold_type_name_snapshot' => 'Kilobar',
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
            ]);

            $scannedItems = [
                ['gold_type_id' => $goldTypeIds['Micro Minted'], 'identification_code' => "MICRO-{$status}-1"],
                ['gold_type_id' => $goldTypeIds['Micro Minted'], 'identification_code' => "MICRO-{$status}-2"],
                ['gold_type_id' => $goldTypeIds['Minted'], 'identification_code' => "MINTED-{$status}-1"],
                ['gold_type_id' => $goldTypeIds['Minted'], 'identification_code' => "MINTED-{$status}-2"],
            ];
            DB::table('buyback_items')->insert(array_map(
                fn (array $item): array => array_merge($item, [
                    'transaction_id' => $transaction->getKey(),
                    'identification_method' => 'barcode',
                    'item_status' => 'pending',
                    'created_at' => $now,
                    'updated_at' => $now,
                ]),
                $scannedItems,
            ));
        }

        $this->assertSame(4, $transactions['received']->items()->count());
        $this->assertSame(4, $transactions['completed']->items()->count());

        Filament::setCurrentPanel(Filament::getPanel('admin'));

        Livewire::test(ListBuybackTransactions::class)
            ->assertTableColumnStateSet('items_count', 6, record: $transactions['received']);
        Livewire::test(ListBuybackItems::class)
            ->assertTableColumnStateSet('items_count', 6, record: $transactions['completed']);
        Livewire::test(RecentBuybackTransactions::class)
            ->assertTableColumnStateSet('items_count', 6, record: $transactions['received']);
    }

    public function test_transaction_status_labels_and_filters_cover_all_persisted_statuses(): void
    {
        $user = $this->createUser('active');
        $this->actingAs($user);
        $now = now();
        $channelId = DB::table('channels')->insertGetId([
            'channel_name' => 'Channel Status Test',
            'status' => 'active',
            'created_at' => $now,
            'updated_at' => $now,
        ], 'channel_id');
        $transactionIds = [];
        $persistedStatuses = collect(BuybackTransaction::TRANSACTION_STATUS_GROUPS)
            ->flatMap(fn (array $group): array => $group['statuses'])
            ->all();

        foreach ($persistedStatuses as $index => $status) {
            $transactionIds[] = DB::table('buyback_transactions')->insertGetId([
                'transaction_number' => "BB-STATUS-{$index}",
                'channel_id' => $channelId,
                'created_by' => $user->user_id,
                'received_date' => $now->toDateString(),
                'letter_number' => "LETTER-STATUS-{$index}",
                'expected_item_count' => 0,
                'transaction_status' => $status,
                'created_at' => $now,
                'updated_at' => $now,
            ], 'transaction_id');
        }

        $transactions = BuybackTransaction::query()
            ->whereIn('transaction_id', $transactionIds)
            ->get();

        $this->assertSame([
            'received' => 'Menunggu Verifikasi',
            'in_progress' => 'Sedang Diproses',
            'completed' => 'Selesai',
        ], BuybackTransaction::transactionStatusFilterOptions());
        $this->assertSame('Menunggu Verifikasi', BuybackTransaction::transactionStatusLabel('draft'));
        $this->assertSame('Menunggu Verifikasi', BuybackTransaction::transactionStatusLabel('received'));
        $this->assertSame('Sedang Diproses', BuybackTransaction::transactionStatusLabel('in_progress'));
        $this->assertSame('Sedang Diproses', BuybackTransaction::transactionStatusLabel('in_inspection'));
        $this->assertSame('Selesai', BuybackTransaction::transactionStatusLabel('completed'));
        $this->assertSame('warning', BuybackTransaction::transactionStatusColor('received'));
        $this->assertSame('primary', BuybackTransaction::transactionStatusColor('in_inspection'));
        $this->assertSame('success', BuybackTransaction::transactionStatusColor('completed'));

        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $activeTransactions = $transactions
            ->reject(fn (BuybackTransaction $transaction): bool => in_array(
                $transaction->transaction_status,
                BuybackTransaction::TRANSACTION_STATUS_GROUPS['completed']['statuses'],
                true,
            ));
        $completedTransactions = $transactions->filter(fn (BuybackTransaction $transaction): bool => in_array(
            $transaction->transaction_status,
            BuybackTransaction::TRANSACTION_STATUS_GROUPS['completed']['statuses'],
            true,
        ));

        $activeTransactionsPage = Livewire::test(ListBuybackTransactions::class)
            ->assertCanSeeTableRecords($activeTransactions)
            ->assertCanNotSeeTableRecords($completedTransactions)
            ->assertTableActionVisible('viewDetails', $activeTransactions->first())
            ->assertTableColumnVisible('department_name_snapshot')
            ->assertTableFilterVisible('department_id')
            ->assertTableColumnStateSet('department_name_snapshot', $user->department->department_name, record: $activeTransactions->first())
            ->assertTableColumnStateSet('creator.full_name', $user->full_name, record: $activeTransactions->first())
            ->assertSee('Menunggu Verifikasi')
            ->assertSee('Sedang Diproses');
        $this->assertSame(
            [
                'transaction_number',
                'department_name_snapshot',
                'channel_name_snapshot',
                'creator.full_name',
                'received_date',
                'letter_number',
                'items_count',
                'transaction_status',
                'workflow_delay',
                'rejected_items_count',
            ],
            array_keys($activeTransactionsPage->instance()->getTable()->getColumns()),
        );
        $this->assertSame(
            [
                'Nomor Transaksi',
                'Departemen',
                'Channel',
                'Pelaksana',
                'Tanggal Penerimaan',
                'Nomor Surat',
                'Jumlah Barang',
                'Status',
                'Peringatan',
                'Catatan QC',
            ],
            array_values(array_map(
                fn ($column): ?string => $column->getLabel(),
                $activeTransactionsPage->instance()->getTable()->getColumns(),
            )),
        );
        $this->assertSame('Detail', $activeTransactionsPage->instance()->getTable()->getActionsColumnLabel());
        $this->assertSame(
            ['stale', 'department_id', 'channel_id', 'created_by', 'transaction_status', 'received_date'],
            array_keys($activeTransactionsPage->instance()->getTable()->getFilters(withHidden: true)),
        );
        $this->assertSame(
            [
                'Tertunda lebih dari 24 jam',
                'Departemen',
                'Channel',
                'Pelaksana',
                'Status',
                'Tanggal',
            ],
            array_values(array_map(
                fn ($filter): ?string => $filter->getLabel(),
                $activeTransactionsPage->instance()->getTable()->getFilters(withHidden: true),
            )),
        );
        $this->assertSame(
            ['Dari tanggal', 'Sampai tanggal'],
            array_map(
                fn ($field): ?string => $field->getLabel(),
                $activeTransactionsPage->instance()->getTable()->getFilter('received_date')->getFormSchema(),
            ),
        );
        $this->assertSame(
            ['received' => 'Menunggu Verifikasi', 'in_progress' => 'Sedang Diproses'],
            $activeTransactionsPage->instance()->getTable()->getFilter('transaction_status')->getOptions(),
        );

        $this->assertSame('Buyback Selesai', BuybackItemResource::getNavigationLabel());
        $this->assertSame('Transaksi Buyback Selesai', BuybackItemResource::getPluralModelLabel());

        $completedTransactionsPage = Livewire::test(ListBuybackItems::class)
            ->assertCanSeeTableRecords($completedTransactions)
            ->assertCanNotSeeTableRecords($activeTransactions)
            ->assertSee('Transaksi Buyback Selesai')
            ->assertSee('Selesai')
            ->assertTableColumnVisible('department_name')
            ->assertTableFilterVisible('department_id')
            ->assertTableColumnStateSet('department_name', $user->department->department_name, record: $completedTransactions->first())
            ->assertTableColumnStateSet('creator.full_name', $user->full_name, record: $completedTransactions->first())
            ->assertTableActionVisible('viewDetails', $completedTransactions->first())
            ->assertSeeInOrder([
                'Nomor Transaksi',
                'Departemen',
                'Channel',
                'Pelaksana',
                'Tanggal Penerimaan',
                'Nomor Surat',
                'Jumlah Barang',
                'Status',
                'Catatan QC',
            ])
            ->assertSee('Lihat detail');
        $completedDetailsUrl = BuybackTransactionDetails::getUrl([
            'record' => $completedTransactions->first()->getKey(),
            'from' => 'completed',
        ]);
        $this->assertStringContainsString($completedDetailsUrl, $completedTransactionsPage->html());
        $this->get($completedDetailsUrl)
            ->assertOk()
            ->assertSee('href="'.BuybackItemResource::getUrl('index').'"', false)
            ->assertSee('Kembali ke daftar transaksi selesai');

        $this->assertSame(
            [
                'transaction_number',
                'department_name',
                'channel_name_snapshot',
                'creator.full_name',
                'received_date',
                'letter_number',
                'items_count',
                'transaction_status',
                'rejected_items_count',
            ],
            array_keys($completedTransactionsPage->instance()->getTable()->getColumns()),
        );
        $this->assertSame(
            [
                'Nomor Transaksi',
                'Departemen',
                'Channel',
                'Pelaksana',
                'Tanggal Penerimaan',
                'Nomor Surat',
                'Jumlah Barang',
                'Status',
                'Catatan QC',
            ],
            array_values(array_map(
                fn ($column): ?string => $column->getLabel(),
                $completedTransactionsPage->instance()->getTable()->getColumns(),
            )),
        );
        $this->assertSame('Detail', $completedTransactionsPage->instance()->getTable()->getActionsColumnLabel());
        $this->assertSame(
            ['department_id', 'channel_id', 'created_by', 'received_date'],
            array_keys($completedTransactionsPage->instance()->getTable()->getFilters(withHidden: true)),
        );
        $this->assertSame(
            ['Departemen', 'Channel', 'Pelaksana', 'Tanggal'],
            array_values(array_map(
                fn ($filter): ?string => $filter->getLabel(),
                $completedTransactionsPage->instance()->getTable()->getFilters(withHidden: true),
            )),
        );
        $this->assertSame(
            ['Dari tanggal', 'Sampai tanggal'],
            array_map(
                fn ($field): ?string => $field->getLabel(),
                $completedTransactionsPage->instance()->getTable()->getFilter('received_date')->getFormSchema(),
            ),
        );

        Livewire::test(RecentBuybackTransactions::class)
            ->assertCanSeeTableRecords($transactions)
            ->assertSee('Menunggu Verifikasi')
            ->assertSee('Sedang Diproses')
            ->assertSee('Selesai');

        foreach (BuybackTransaction::TRANSACTION_STATUS_GROUPS as $filterValue => $group) {
            $matchingTransactions = $transactions
                ->filter(fn (BuybackTransaction $transaction): bool => in_array(
                    $transaction->transaction_status,
                    $group['statuses'],
                    true,
                ));
            $otherTransactions = $transactions->reject(fn (BuybackTransaction $transaction): bool => in_array(
                $transaction->transaction_status,
                $group['statuses'],
                true,
            ));

            if ($filterValue === 'completed') {
                Livewire::test(ListBuybackTransactions::class)
                    ->filterTable('transaction_status', $filterValue)
                    ->assertCountTableRecords(0);
            } else {
                Livewire::test(ListBuybackTransactions::class)
                    ->filterTable('transaction_status', $filterValue)
                    ->assertCanSeeTableRecords($matchingTransactions)
                    ->assertCanNotSeeTableRecords($otherTransactions);
            }

            Livewire::test(RecentBuybackTransactions::class)
                ->filterTable('transaction_status', $filterValue)
                ->assertCanSeeTableRecords($matchingTransactions)
                ->assertCanNotSeeTableRecords($otherTransactions);
        }
    }

    public function test_completed_and_active_transaction_lists_scope_operator_department_but_not_admin(): void
    {
        $mis = Department::query()->create([
            'department_name' => 'MIS',
            'status' => 'active',
        ]);
        $retail = Department::query()->create([
            'department_name' => 'Retail',
            'status' => 'active',
        ]);
        $operator = $this->createUser('active');
        $operator->update(['full_name' => 'MIS Operator']);
        $legacyOperatorRole = Role::query()->firstOrCreate(
            ['role_name' => 'Operator BB'],
            ['status' => 'active'],
        );
        $operatorRole = AccessRole::findOrCreate('Operator Buyback', 'web');
        $operatorRole->syncPermissions(['items.view', 'transactions.view']);
        $operator->update([
            'department_id' => $mis->department_id,
            'role_id' => $legacyOperatorRole->role_id,
        ]);
        $operator->syncRoles($operatorRole);

        $retailUser = $this->createUser('inactive');
        $retailUser->update([
            'department_id' => $retail->department_id,
            'full_name' => 'Retail Operator',
            'status' => 'active',
        ]);
        $administratorDepartment = Department::query()->create([
            'department_name' => 'MIS Admin Only',
            'status' => 'active',
        ]);
        $departmentAdministrator = User::query()->create([
            'department_id' => $administratorDepartment->department_id,
            'role_id' => Role::query()->where('role_name', 'Administrator')->value('role_id'),
            'full_name' => 'MIS Department Administrator',
            'email' => 'mis.department.admin@example.test',
            'password_hash' => 'test-password',
            'status' => 'active',
        ]);
        $departmentAdministrator->assignRole('Administrator');
        $channelId = DB::table('channels')->insertGetId([
            'channel_name' => 'Completed Department Scope',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ], 'channel_id');
        $this->assignChannelToDepartment($channelId, $mis->department_id);
        $this->assignChannelToDepartment($channelId, $retail->department_id);
        $retailOnlyChannelId = DB::table('channels')->insertGetId([
            'channel_name' => 'Retail-only Channel',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ], 'channel_id');
        $this->assignChannelToDepartment($retailOnlyChannelId, $retail->department_id);
        $ownCompleted = $this->createDashboardTransaction($operator, $channelId, 'BB-MIS-DONE', 'completed');
        $otherCompleted = $this->createDashboardTransaction($retailUser, $channelId, 'BB-RETAIL-DONE', 'completed');
        $ownActive = $this->createDashboardTransaction($operator, $channelId, 'BB-MIS-ACTIVE', 'received');
        $otherActive = $this->createDashboardTransaction($retailUser, $channelId, 'BB-RETAIL-ACTIVE', 'received');
        $retailOnlyTransaction = $this->createDashboardTransaction(
            $retailUser,
            $retailOnlyChannelId,
            'BB-RETAIL-CHANNEL-ONLY',
            'received',
        );
        $retailOnlyCompleted = $this->createDashboardTransaction(
            $retailUser,
            $retailOnlyChannelId,
            'BB-RETAIL-CHANNEL-COMPLETED',
            'completed',
        );
        $departmentAssignedActive = $this->createDashboardTransaction(
            $operator,
            $channelId,
            'BB-RETAIL-ASSIGNED',
            'received',
        );
        $departmentAssignedActive->update(['department_id' => $retail->department_id]);
        $adminTransaction = $this->createDashboardTransaction(
            $departmentAdministrator,
            $channelId,
            'BB-ADMIN-CREATED',
            'received',
        );
        $adminTransaction->update(['department_id' => $mis->department_id]);

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($operator);

        $operatorTransactionFilters = Livewire::test(ListBuybackTransactions::class);
        $this->assertSame(
            [$channelId => 'Completed Department Scope'],
            $operatorTransactionFilters->instance()->getTable()->getFilter('channel_id')->getOptions(),
        );
        $this->assertSame(
            [$operator->user_id => 'MIS Operator'],
            $operatorTransactionFilters->instance()->getTable()->getFilter('created_by')->getOptions(),
        );
        $operatorCompletedFilters = Livewire::test(ListBuybackItems::class);
        $this->assertSame(
            [$channelId => 'Completed Department Scope'],
            $operatorCompletedFilters->instance()->getTable()->getFilter('channel_id')->getOptions(),
        );
        $this->assertSame(
            [$operator->user_id => 'MIS Operator'],
            $operatorCompletedFilters->instance()->getTable()->getFilter('created_by')->getOptions(),
        );
        Livewire::test(ListBuybackItems::class)
            ->assertTableColumnHidden('department_name')
            ->assertTableFilterHidden('department_id')
            ->assertCanSeeTableRecords([$ownCompleted])
            ->assertCanNotSeeTableRecords([$otherCompleted, $ownActive, $otherActive, $departmentAssignedActive]);
        Livewire::test(ListBuybackTransactions::class)
            ->assertTableColumnHidden('department_name_snapshot')
            ->assertTableFilterHidden('department_id')
            ->assertCanSeeTableRecords([$ownActive])
            ->assertCanNotSeeTableRecords([
                $otherActive,
                $ownCompleted,
                $otherCompleted,
                $departmentAssignedActive,
            ]);

        $retailUser->update(['role_id' => $legacyOperatorRole->role_id]);
        $retailUser->syncRoles($operatorRole);
        $this->actingAs($retailUser);

        Livewire::test(ListBuybackItems::class)
            ->assertTableColumnHidden('department_name')
            ->assertTableFilterHidden('department_id')
            ->assertCanSeeTableRecords([$otherCompleted])
            ->assertCanNotSeeTableRecords([$ownCompleted]);
        Livewire::test(ListBuybackTransactions::class)
            ->assertTableColumnHidden('department_name_snapshot')
            ->assertTableFilterHidden('department_id')
            ->assertCanSeeTableRecords([$otherActive, $departmentAssignedActive])
            ->assertCanNotSeeTableRecords([$ownActive]);

        $admin = $this->createUser('pending');
        $admin->update(['status' => 'active']);
        $this->actingAs($admin);

        $transactionFilters = Livewire::test(ListBuybackTransactions::class);
        $getTransactionFilterSelect = fn (string $name): Select => $transactionFilters->instance()
            ->getTable()
            ->getFilter($name)
            ->getForm()
            ->getComponents()[0];
        $this->assertSame(
            [$mis->department_id => 'MIS', $retail->department_id => 'Retail'],
            $transactionFilters->instance()->getTable()->getFilter('department_id')->getOptions(),
        );
        $this->assertArrayNotHasKey(
            $administratorDepartment->department_id,
            $transactionFilters->instance()->getTable()->getFilter('department_id')->getOptions(),
        );
        $this->assertSame(
            [],
            $getTransactionFilterSelect('channel_id')->getOptions(),
        );
        $this->assertSame(
            [],
            $getTransactionFilterSelect('created_by')->getOptions(),
        );
        $transactionFilters->filterTable('department_id', $mis->department_id);
        $this->assertSame(
            [$channelId => 'Completed Department Scope'],
            $getTransactionFilterSelect('channel_id')->getOptions(),
        );
        $this->assertSame(
            [$operator->user_id => 'MIS Operator'],
            $getTransactionFilterSelect('created_by')->getOptions(),
        );
        $transactionFilters
            ->filterTable('channel_id', $channelId)
            ->filterTable('created_by', $operator->user_id)
            ->set('tableFilters.department_id.value', $retail->department_id);
        $this->assertNull($transactionFilters->get('tableFilters.channel_id.value'));
        $this->assertNull($transactionFilters->get('tableFilters.created_by.value'));
        $this->assertSame(
            [
                $channelId => 'Completed Department Scope',
                $retailOnlyChannelId => 'Retail-only Channel',
            ],
            $getTransactionFilterSelect('channel_id')->getOptions(),
        );
        $this->assertSame(
            [
                $operator->user_id => 'MIS Operator',
                $retailUser->user_id => 'Retail Operator',
            ],
            $getTransactionFilterSelect('created_by')->getOptions(),
        );
        $transactionFilters->filterTable('channel_id', $retailOnlyChannelId);
        $this->assertSame(
            [$retailUser->user_id => 'Retail Operator'],
            $getTransactionFilterSelect('created_by')->getOptions(),
        );
        $transactionFilters
            ->assertCanSeeTableRecords([$retailOnlyTransaction])
            ->assertCanNotSeeTableRecords([$otherActive, $departmentAssignedActive])
            ->filterTable('created_by', $retailUser->user_id)
            ->assertCanSeeTableRecords([$retailOnlyTransaction])
            ->assertCanNotSeeTableRecords([$otherActive]);

        $completedTransactionFilters = Livewire::test(ListBuybackItems::class);
        $this->assertSame(
            [$mis->department_id => 'MIS', $retail->department_id => 'Retail'],
            $completedTransactionFilters->instance()->getTable()->getFilter('department_id')->getOptions(),
        );
        $this->assertArrayNotHasKey(
            $administratorDepartment->department_id,
            $completedTransactionFilters->instance()->getTable()->getFilter('department_id')->getOptions(),
        );
        $this->assertSame(
            [
                $channelId => 'Completed Department Scope',
                $retailOnlyChannelId => 'Retail-only Channel',
            ],
            $completedTransactionFilters->instance()->getTable()->getFilter('channel_id')->getOptions(),
        );
        $this->assertSame(
            [$operator->user_id => 'MIS Operator', $retailUser->user_id => 'Retail Operator'],
            $completedTransactionFilters->instance()->getTable()->getFilter('created_by')->getOptions(),
        );
        $completedTransactionFilters->filterTable('department_id', $mis->department_id);
        $this->assertSame(
            [$channelId => 'Completed Department Scope'],
            $completedTransactionFilters->instance()->getTable()->getFilter('channel_id')->getOptions(),
        );
        $completedTransactionFilters->filterTable('department_id', $retail->department_id);
        $completedTransactionFilters->filterTable('channel_id', $retailOnlyChannelId)
            ->assertCanSeeTableRecords([$retailOnlyCompleted])
            ->assertCanNotSeeTableRecords([$otherCompleted]);
        $this->assertSame(
            [$retailUser->user_id => 'Retail Operator'],
            $completedTransactionFilters->instance()->getTable()->getFilter('created_by')->getOptions(),
        );
        $completedTransactionFilters
            ->filterTable('created_by', $retailUser->user_id)
            ->assertCanSeeTableRecords([$retailOnlyCompleted]);

        Livewire::test(ListBuybackItems::class)
            ->assertCanSeeTableRecords([$ownCompleted, $otherCompleted])
            ->assertTableColumnVisible('department_name')
            ->assertTableFilterVisible('department_id')
            ->assertTableColumnStateSet('department_name', 'MIS', record: $ownCompleted)
            ->assertTableColumnStateSet('department_name', 'Retail', record: $otherCompleted)
            ->filterTable('department_id', $retail->department_id)
            ->assertCanSeeTableRecords([$otherCompleted])
            ->assertCanNotSeeTableRecords([$ownCompleted]);
        Livewire::test(ListBuybackTransactions::class)
            ->assertCanSeeTableRecords([$ownActive, $otherActive, $departmentAssignedActive])
            ->assertTableColumnVisible('department_name_snapshot')
            ->assertTableFilterVisible('department_id')
            ->assertTableColumnStateSet('department_name_snapshot', 'MIS', record: $ownActive)
            ->assertTableColumnStateSet('department_name_snapshot', 'Retail', record: $otherActive)
            ->assertTableColumnStateSet('department_name_snapshot', 'Retail', record: $departmentAssignedActive)
            ->filterTable('department_id', $retail->department_id)
            ->assertCanSeeTableRecords([$otherActive, $departmentAssignedActive])
            ->assertCanNotSeeTableRecords([$ownActive]);

        $namedAdmin = $this->createUser('suspended');
        $legacyAdminRole = Role::query()->firstOrCreate(
            ['role_name' => 'Admin'],
            ['status' => 'active'],
        );
        $adminRole = AccessRole::findOrCreate('Admin', 'web');
        $adminRole->syncPermissions(['items.view', 'transactions.view']);
        $namedAdmin->update([
            'role_id' => $legacyAdminRole->role_id,
            'status' => 'active',
        ]);
        $namedAdmin->syncRoles($adminRole);

        $this->actingAs($namedAdmin);
        Livewire::test(ListBuybackItems::class)
            ->assertTableColumnVisible('department_name')
            ->assertTableFilterVisible('department_id')
            ->assertCanSeeTableRecords([$ownCompleted, $otherCompleted]);
        Livewire::test(ListBuybackTransactions::class)
            ->assertTableColumnVisible('department_name_snapshot')
            ->assertTableFilterVisible('department_id')
            ->assertCanSeeTableRecords([$ownActive, $otherActive]);
    }

    public function test_completed_transaction_list_filters_by_received_date_with_channel_search_and_reset(): void
    {
        $user = $this->createUser('active');
        $now = now();
        $channelIds = [];

        foreach (['Completed Date A', 'Completed Date B'] as $channelName) {
            $channelId = DB::table('channels')->insertGetId([
                'channel_name' => $channelName,
                'status' => 'active',
                'created_at' => $now,
                'updated_at' => $now,
            ], 'channel_id');
            $channelIds[] = $channelId;
            $this->assignChannelToDepartment($channelId, (int) $user->department_id);
        }
        $legacyOperatorRole = Role::query()->firstOrCreate(
            ['role_name' => 'Completed Filter Operator'],
            ['status' => 'active'],
        );
        $operatorRole = AccessRole::findOrCreate('Completed Filter Operator', 'web');
        $operatorRole->syncPermissions(['items.view']);
        $user->update(['role_id' => $legacyOperatorRole->role_id]);
        $user->syncRoles($operatorRole);

        $todayTransaction = $this->createDashboardTransaction(
            $user,
            $channelIds[0],
            'BB-COMPLETED-DATE-001',
            'completed',
        );
        $yesterdayTransaction = $this->createDashboardTransaction(
            $user,
            $channelIds[1],
            'BB-COMPLETED-DATE-002',
            'completed',
        );
        DB::table('buyback_transactions')
            ->where('transaction_id', $yesterdayTransaction->transaction_id)
            ->update(['received_date' => $now->copy()->subDay()->toDateString()]);

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($user);

        Livewire::test(ListBuybackItems::class)
            ->assertCanSeeTableRecords([$todayTransaction, $yesterdayTransaction])
            ->filterTable('received_date', [
                'from' => $now->toDateString(),
                'until' => $now->toDateString(),
            ])
            ->assertCanSeeTableRecords([$todayTransaction])
            ->assertCanNotSeeTableRecords([$yesterdayTransaction])
            ->filterTable('channel_id', $channelIds[0])
            ->searchTable('BB-COMPLETED-DATE-001')
            ->assertCountTableRecords(1)
            ->assertCanSeeTableRecords([$todayTransaction])
            ->removeTableFilters()
            ->searchTable('')
            ->assertCanSeeTableRecords([$todayTransaction, $yesterdayTransaction]);
    }

    public function test_transaction_list_searches_channel_snapshots_channels_and_performers(): void
    {
        $user = $this->createUser('active');
        $now = now();
        $channelIds = [];

        foreach (['Channel Search A', 'Marketplace Search'] as $channelName) {
            $channelId = DB::table('channels')->insertGetId([
                'channel_name' => $channelName,
                'status' => 'active',
                'created_at' => $now,
                'updated_at' => $now,
            ], 'channel_id');
            $channelIds[] = $channelId;
            $this->assignChannelToDepartment($channelId, (int) $user->department_id);
        }

        $snapshotChannelTransaction = $this->createDashboardTransaction(
            $user,
            $channelIds[0],
            'BB-SEARCH-CHANNEL-001',
            'received',
        );
        DB::table('buyback_transactions')
            ->where('transaction_id', $snapshotChannelTransaction->transaction_id)
            ->update([
                'channel_name_snapshot' => 'Historical BSI Channel',
                'created_by' => null,
            ]);

        $relationChannelTransaction = $this->createDashboardTransaction(
            $user,
            $channelIds[1],
            'BB-SEARCH-CHANNEL-002',
            'received',
        );

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($user);

        Livewire::test(ListBuybackTransactions::class)
            ->searchTable('historical bsi')
            ->assertCountTableRecords(1)
            ->assertCanSeeTableRecords([$snapshotChannelTransaction])
            ->searchTable('marketplace')
            ->assertCountTableRecords(1)
            ->assertCanSeeTableRecords([$relationChannelTransaction])
            ->searchTable('Panel Test User')
            ->assertCountTableRecords(1)
            ->assertCanSeeTableRecords([$relationChannelTransaction]);
    }

    public function test_dashboard_recent_transactions_can_search_by_performer(): void
    {
        $user = $this->createUser('active');
        $user->update(['full_name' => 'Budi Hartono']);
        $now = now();
        $channelId = DB::table('channels')->insertGetId([
            'channel_name' => 'Dashboard Search Channel',
            'status' => 'active',
            'created_at' => $now,
            'updated_at' => $now,
        ], 'channel_id');
        $this->assignChannelToDepartment($channelId, (int) $user->department_id);
        $matchingTransaction = $this->createDashboardTransaction(
            $user,
            $channelId,
            'BB-DASHBOARD-SEARCH-001',
            'received',
        );
        $otherTransaction = $this->createDashboardTransaction(
            $user,
            $channelId,
            'BB-DASHBOARD-SEARCH-002',
            'received',
        );
        DB::table('buyback_transactions')
            ->where('transaction_id', $otherTransaction->transaction_id)
            ->update(['created_by' => null]);

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($user);

        Livewire::test(RecentBuybackTransactions::class)
            ->searchTable('budi')
            ->assertCountTableRecords(1)
            ->assertCanSeeTableRecords([$matchingTransaction]);
    }

    public function test_completed_transaction_list_searches_channel_and_performer(): void
    {
        $user = $this->createUser('active');
        $now = now();
        $channelIds = [];

        foreach (['Channel Search A', 'Marketplace Search'] as $channelName) {
            $channelId = DB::table('channels')->insertGetId([
                'channel_name' => $channelName,
                'status' => 'active',
                'created_at' => $now,
                'updated_at' => $now,
            ], 'channel_id');
            $channelIds[] = $channelId;
            $this->assignChannelToDepartment($channelId, (int) $user->department_id);
        }

        $snapshotChannelTransaction = $this->createDashboardTransaction(
            $user,
            $channelIds[0],
            'BB-COMPLETED-SEARCH-001',
            'completed',
        );
        DB::table('buyback_transactions')
            ->where('transaction_id', $snapshotChannelTransaction->transaction_id)
            ->update([
                'channel_name_snapshot' => 'Historical BSI Channel',
                'created_by' => null,
            ]);
        $relationChannelTransaction = $this->createDashboardTransaction(
            $user,
            $channelIds[1],
            'BB-COMPLETED-SEARCH-002',
            'completed',
        );
        $letterNumberOnlyTransaction = $this->createDashboardTransaction(
            $user,
            $channelIds[1],
            'BB-COMPLETED-SEARCH-003',
            'completed',
        );
        DB::table('buyback_transactions')
            ->where('transaction_id', $letterNumberOnlyTransaction->transaction_id)
            ->update([
                'channel_name_snapshot' => 'Mandiri',
                'letter_number' => 'BB-BSI-12-2026-002',
                'created_by' => null,
            ]);

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($user);

        Livewire::test(ListBuybackItems::class)
            ->searchTable('historical bsi')
            ->assertCountTableRecords(1)
            ->assertCanSeeTableRecords([$snapshotChannelTransaction])
            ->searchTable('marketplace')
            ->assertCountTableRecords(1)
            ->assertCanSeeTableRecords([$relationChannelTransaction])
            ->searchTable('Panel Test User')
            ->assertCountTableRecords(1)
            ->assertCanSeeTableRecords([$relationChannelTransaction])
            ->searchTable('BSI')
            ->assertCountTableRecords(1)
            ->assertCanSeeTableRecords([$snapshotChannelTransaction])
            ->assertCanNotSeeTableRecords([$letterNumberOnlyTransaction])
            ->searchTable('')
            ->searchTableColumns(['letter_number' => 'BB-BSI'])
            ->assertCountTableRecords(1)
            ->assertCanSeeTableRecords([$letterNumberOnlyTransaction]);
    }

    public function test_transaction_list_filters_by_channel_with_other_filters_and_reset(): void
    {
        $user = $this->createUser('active');
        $now = now();
        $staleStatusUpdatedAt = $now->copy()->subHours(30);
        $departmentId = DB::table('departments')->insertGetId([
            'department_name' => 'Channel Filter Department',
            'status' => 'active',
            'created_at' => $now,
            'updated_at' => $now,
        ], 'department_id');
        $channelIds = [];

        foreach (['Channel Filter A', 'Channel Filter B'] as $channelName) {
            $channelId = DB::table('channels')->insertGetId([
                'channel_name' => $channelName,
                'status' => 'active',
                'created_at' => $now,
                'updated_at' => $now,
            ], 'channel_id');
            $channelIds[] = $channelId;
            $this->assignChannelToDepartment($channelId, $departmentId);
        }

        $transactionIds = [];

        foreach ($channelIds as $index => $channelId) {
            $transactionIds[] = DB::table('buyback_transactions')->insertGetId([
                'transaction_number' => 'BB-CHANNEL-FILTER-00'.($index + 1),
                'channel_id' => $channelId,
                'department_id' => $departmentId,
                'created_by' => $user->user_id,
                'received_date' => $now->copy()->subDays($index)->toDateString(),
                'letter_number' => 'LETTER-CHANNEL-FILTER-00'.($index + 1),
                'expected_item_count' => 0,
                'transaction_status' => 'received',
                'status_updated_at' => $staleStatusUpdatedAt,
                'created_at' => $staleStatusUpdatedAt,
                'updated_at' => $staleStatusUpdatedAt,
            ], 'transaction_id');
        }

        $transactions = BuybackTransaction::query()
            ->whereIn('transaction_id', $transactionIds)
            ->get()
            ->keyBy('channel_id');

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($user);

        Livewire::test(ListBuybackTransactions::class)
            ->assertCanSeeTableRecords($transactions)
            ->filterTable('received_date', [
                'from' => $now->toDateString(),
                'until' => $now->toDateString(),
            ])
            ->filterTable('department_id', $departmentId)
            ->assertCanSeeTableRecords([$transactions->get($channelIds[0])])
            ->assertCanNotSeeTableRecords([$transactions->get($channelIds[1])])
            ->filterTable('channel_id', $channelIds[0])
            ->assertCanSeeTableRecords([$transactions->get($channelIds[0])])
            ->assertCanNotSeeTableRecords([$transactions->get($channelIds[1])])
            ->filterTable('transaction_status', 'received')
            ->filterTable('stale', true)
            ->searchTable('BB-CHANNEL-FILTER-001')
            ->assertCountTableRecords(1)
            ->assertCanSeeTableRecords([$transactions->get($channelIds[0])])
            ->removeTableFilters()
            ->searchTable('')
            ->assertCanSeeTableRecords($transactions);
    }

    public function test_stale_transactions_are_flagged_and_can_be_filtered(): void
    {
        $user = $this->createUser('active');
        $now = now();
        $this->travelTo($now);
        $channelId = DB::table('channels')->insertGetId([
            'channel_name' => 'Channel Tertunda',
            'status' => 'active',
            'created_at' => $now,
            'updated_at' => $now,
        ], 'channel_id');
        $goldTypeId = DB::table('gold_types')->insertGetId([
            'type_name' => 'Gold Tertunda',
            'status' => 'active',
            'created_at' => $now,
            'updated_at' => $now,
        ], 'gold_type_id');
        $staleStatusUpdatedAt = $now->copy()->subHours(30);
        $recentStatusUpdatedAt = $now->copy()->subHours(2);
        $transactionIds = [];

        foreach ([
            [
                'transaction_number' => 'BB-STALE-001',
                'transaction_status' => 'received',
                'created_at' => $staleStatusUpdatedAt,
                'updated_at' => $staleStatusUpdatedAt,
                'status_updated_at' => $staleStatusUpdatedAt,
            ],
            [
                'transaction_number' => 'BB-STALE-002',
                'transaction_status' => 'in_progress',
                'created_at' => $staleStatusUpdatedAt,
                'updated_at' => $staleStatusUpdatedAt,
                'status_updated_at' => $staleStatusUpdatedAt,
            ],
            [
                'transaction_number' => 'BB-STALE-003',
                'transaction_status' => 'completed',
                'created_at' => $staleStatusUpdatedAt,
                'updated_at' => $staleStatusUpdatedAt,
                'status_updated_at' => $staleStatusUpdatedAt,
            ],
            [
                'transaction_number' => 'BB-STALE-004',
                'transaction_status' => 'in_progress',
                'created_at' => $staleStatusUpdatedAt,
                'updated_at' => $recentStatusUpdatedAt,
                'status_updated_at' => $recentStatusUpdatedAt,
            ],
            [
                'transaction_number' => 'BB-STALE-005',
                'transaction_status' => 'received',
                'created_at' => $staleStatusUpdatedAt,
                'updated_at' => $now->copy()->subHours(24),
                'status_updated_at' => $now->copy()->subHours(24),
            ],
        ] as $transaction) {
            $transactionIds[] = DB::table('buyback_transactions')->insertGetId([
                ...$transaction,
                'channel_id' => $channelId,
                'created_by' => $user->user_id,
                'received_date' => $now->toDateString(),
                'letter_number' => $transaction['transaction_number'],
                'expected_item_count' => 1,
            ], 'transaction_id');
        }

        DB::table('buyback_items')->insert([
            'transaction_id' => $transactionIds[1],
            'gold_type_id' => $goldTypeId,
            'identification_method' => 'barcode',
            'identification_code' => 'STALE-ITEM-RECENT-ACTIVITY',
            'item_status' => 'pending',
            'created_at' => $staleStatusUpdatedAt,
            'updated_at' => $now->copy()->subMinutes(30),
        ]);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $transactions = BuybackTransaction::query()
            ->whereIn('transaction_id', $transactionIds)
            ->get();

        $this->actingAs($user);

        $this->assertSame(2, BuybackTransaction::stale()->count());

        Livewire::test(BuybackStats::class)
            ->assertSeeInOrder(['Transaksi Tertunda', '2']);

        Livewire::test(RecentBuybackTransactions::class)
            ->assertSee('BB-STALE-001')
            ->assertSee('BB-STALE-002')
            ->assertSee('BB-STALE-004')
            ->assertSee('BB-STALE-005')
            ->assertSee('Tertunda (>24 jam)');

        $table = Livewire::test(RecentBuybackTransactions::class)
            ->assertTableFilterVisible('stale')
            ->assertTableFilterVisible('department_id')
            ->assertTableFilterVisible('channel_id')
            ->assertTableFilterVisible('created_by')
            ->assertTableFilterVisible('transaction_status')
            ->assertTableFilterVisible('received_date');
        $table
            ->assertTableColumnExists('workflow_delay')
            ->assertTableColumnStateSet(
                'workflow_delay',
                'Tertunda (>24 jam)',
                record: $transactions->firstWhere('transaction_number', 'BB-STALE-001'),
            );
        $this->assertSame(
            ['stale', 'department_id', 'channel_id', 'created_by', 'transaction_status', 'received_date'],
            array_keys($table->instance()->getTable()->getFilters(withHidden: true)),
        );

        Livewire::test(RecentBuybackTransactions::class)
            ->filterTable('stale', true)
            ->assertCountTableRecords(2)
            ->assertSee('BB-STALE-001')
            ->assertSee('BB-STALE-002')
            ->assertDontSee('BB-STALE-003')
            ->assertDontSee('BB-STALE-004')
            ->assertDontSee('BB-STALE-005');

        Livewire::test(ListBuybackTransactions::class)
            ->assertSee('BB-STALE-001')
            ->assertSee('BB-STALE-002')
            ->assertSee('BB-STALE-004')
            ->assertSee('BB-STALE-005')
            ->assertDontSee('BB-STALE-003')
            ->assertSee('Tertunda (>24 jam)')
            ->filterTable('stale', true)
            ->assertCountTableRecords(2)
            ->assertSee('BB-STALE-001')
            ->assertSee('BB-STALE-002')
            ->assertDontSee('BB-STALE-003')
            ->assertDontSee('BB-STALE-004')
            ->assertDontSee('BB-STALE-005');
    }

    public function test_transaction_stage_timestamp_only_changes_when_status_changes(): void
    {
        $user = $this->createUser('active');
        $channelId = DB::table('channels')->insertGetId([
            'channel_name' => 'Channel Timestamp',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ], 'channel_id');
        $transaction = BuybackTransaction::query()->create([
            'transaction_number' => 'BB-STAGE-TIMESTAMP',
            'channel_id' => $channelId,
            'created_by' => $user->user_id,
            'received_date' => now()->toDateString(),
            'letter_number' => 'SURAT-001',
            'expected_item_count' => 1,
            'transaction_status' => 'received',
        ]);
        $initialStageTimestamp = $transaction->status_updated_at;

        $transaction->update(['letter_number' => 'SURAT-UPDATED']);

        $this->assertTrue($transaction->fresh()->status_updated_at->equalTo($initialStageTimestamp));

        $this->travelTo($initialStageTimestamp->copy()->addSeconds(2));
        $transaction->update(['transaction_status' => 'in_progress']);

        $this->assertTrue($transaction->fresh()->status_updated_at->greaterThan($initialStageTimestamp));
    }

    public function test_recent_transaction_details_link_opens_a_full_transaction_details_page(): void
    {
        [$transactionId, , , $goldTypeId] = $this->createScannerTransaction(withProduct: true);
        DB::table('buyback_transactions')
            ->where('transaction_id', $transactionId)
            ->update([
                'transaction_number' => 'BB-DETAIL-001',
                'letter_number' => 'SURAT-DETAIL-001',
            ]);
        $itemId = DB::table('buyback_items')->insertGetId([
            'transaction_id' => $transactionId,
            'gold_type_id' => $goldTypeId,
            'identification_method' => 'qr_link',
            'identification_code' => 'ITEM-DETAIL-001',
            'production_code_snapshot' => 'PROD-DETAIL-001',
            'ema_code_snapshot' => 'EMA-DETAIL-001',
            'weight_snapshot' => '10.500',
            'item_status' => 'approved',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $inspectionId = DB::table('inspections')->insertGetId([
            'item_id' => $itemId,
            'inspected_by' => auth()->id(),
            'result_status' => 'approved',
            'inspected_at' => '2026-12-01 14:18:00',
            'created_at' => now(),
            'updated_at' => now(),
        ], 'inspection_id');
        $checklistId = DB::table('inspection_checklists')->insertGetId([
            'gold_type_id' => $goldTypeId,
            'checklist_name' => 'Berat Emas',
            'is_required' => true,
            'display_order' => 1,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ], 'checklist_id');
        DB::table('inspection_details')->insert([
            'inspection_id' => $inspectionId,
            'checklist_id' => $checklistId,
            'checklist_name_snapshot' => 'Berat Emas',
            'result' => 'measured',
            'manual_value' => '9.875',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $dashboardDetailsUrl = BuybackTransactionDetails::getUrl([
            'record' => $transactionId,
            'from' => 'dashboard',
        ]);
        $detailsUrl = BuybackTransactionDetails::getUrl([
            'record' => $transactionId,
            'from' => 'transactions',
        ]);

        $this->get('/admin')
            ->assertOk()
            ->assertSee($dashboardDetailsUrl, false);

        $this->get('/admin/buyback-transactions')
            ->assertOk()
            ->assertSee('Lihat detail')
            ->assertSee($detailsUrl, false);

        $response = $this->get($detailsUrl);
        $response
            ->assertOk()
            ->assertSee('href="'.BuybackTransactionResource::getUrl('index').'"', false)
            ->assertSee('Ringkasan transaksi dan seluruh barang yang tercatat.')
            ->assertDontSee('Cetak Dokumen')
            ->assertDontSee(route('buyback.transactions.receipt.device', [
                'transaction' => $transactionId,
            ]), false)
            ->assertDontSee('Kelola / Setting MPDM')
            ->assertDontSee('Master Data Printer (MPDM)')
            ->assertSee('Kembali ke Daftar Transaksi')
            ->assertSee('/admin/buyback-transactions', false)
            ->assertSee('Channel')
            ->assertSee('BB-DETAIL-001')
            ->assertSee('SURAT-DETAIL-001')
            ->assertSee('Menunggu Verifikasi')
            ->assertSee('buyback-detail-badge is-warning', false)
            ->assertSee('Rincian barang')
            ->assertSeeInOrder([
                '<th>Barang / identitas</th>',
                '<th>Jenis emas</th>',
                '<th>Berat Standar/QC</th>',
                '<th>Selisih</th>',
                '<th>Status</th>',
                '<th>Hasil bobot QC</th>',
                '<th>Rekomendasi bobot</th>',
            ], false)
            ->assertSee('ITEM-DETAIL-001')
            ->assertSee('PROD-DETAIL-001')
            ->assertSee('EMA-DETAIL-001')
            ->assertSee('01 Dec 2026 14.18')
            ->assertSee('<span>10,5 g</span>', false)
            ->assertSee('<small>QC: 9,875 g</small>', false)
            ->assertSee('buyback-detail-weight-difference is-over-tolerance', false)
            ->assertSee('0,625 g')
            ->assertSee('aria-label="Selisih di atas toleransi: 0,625 g"', false)
            ->assertDontSee('Kadar')
            ->assertSee('Lolos')
            ->assertSee('Berat Emas');

        $document = new \DOMDocument;
        @$document->loadHTML($response->getContent());
        $recommendationLabels = (new \DOMXPath($document))
            ->query('//*[contains(concat(" ", normalize-space(@class), " "), " buyback-detail-recommendation ")]');
        $this->assertSame(
            '-',
            trim($recommendationLabels->item(0)->textContent),
        );
    }

    public function test_transaction_details_show_goldbar_standard_weight_when_qr_weight_is_missing(): void
    {
        [$transactionId] = $this->createScannerTransaction();
        $goldTypeId = $this->createSupportedReceptionGoldTypes()['kilobar'];
        $now = now();
        $itemId = DB::table('buyback_items')->insertGetId([
            'transaction_id' => $transactionId,
            'gold_type_id' => $goldTypeId,
            'identification_method' => 'manual',
            'identification_code' => 'EMA-00000',
            'weight_snapshot' => null,
            'item_status' => 'approved',
            'created_at' => $now,
            'updated_at' => $now,
        ], 'item_id');
        $inspectionId = DB::table('inspections')->insertGetId([
            'item_id' => $itemId,
            'inspected_by' => auth()->id(),
            'result_status' => 'approved',
            'inspected_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ], 'inspection_id');
        $checklistId = DB::table('inspection_checklists')->insertGetId([
            'gold_type_id' => $goldTypeId,
            'checklist_name' => 'Berat Emas',
            'is_required' => true,
            'display_order' => 1,
            'status' => 'active',
            'created_at' => $now,
            'updated_at' => $now,
        ], 'checklist_id');
        DB::table('inspection_details')->insert([
            'inspection_id' => $inspectionId,
            'checklist_id' => $checklistId,
            'checklist_name_snapshot' => 'Berat Emas',
            'result' => 'pass',
            'manual_value' => '249.000',
            'standard_weight_snapshot' => '250.000',
            'weight_difference_snapshot' => '1.000',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $this->get(BuybackTransactionDetails::getUrl(['record' => $transactionId]))
            ->assertOk()
            ->assertSee('<th>Berat Standar/QC</th>', false)
            ->assertSee('<span>250 g</span>', false)
            ->assertSee('<small>QC: 249 g</small>', false);
    }

    public function test_transaction_details_show_active_qc_recommendation_or_dash_when_unavailable(): void
    {
        [$transactionId, , , $goldTypeId] = $this->createScannerTransaction(withProduct: true);
        $now = now();
        $matchedItemId = DB::table('buyback_items')->insertGetId([
            'transaction_id' => $transactionId,
            'gold_type_id' => $goldTypeId,
            'identification_method' => 'qr_link',
            'identification_code' => 'ITEM-QC-RECOMMENDATION-MATCH',
            'item_status' => 'approved',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $unmatchedItemId = DB::table('buyback_items')->insertGetId([
            'transaction_id' => $transactionId,
            'gold_type_id' => $goldTypeId,
            'identification_method' => 'qr_link',
            'identification_code' => 'ITEM-QC-RECOMMENDATION-UNMATCHED',
            'item_status' => 'approved',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        DB::table('buyback_items')->insert([
            'transaction_id' => $transactionId,
            'gold_type_id' => $goldTypeId,
            'identification_method' => 'qr_link',
            'identification_code' => 'ITEM-QC-RECOMMENDATION-EMPTY',
            'item_status' => 'pending',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        DB::table('inspections')->insert([
            [
                'item_id' => $matchedItemId,
                'inspected_by' => auth()->id(),
                'result_status' => 'approved',
                'recommendation_score' => '85.00',
                'inspected_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'item_id' => $unmatchedItemId,
                'inspected_by' => auth()->id(),
                'result_status' => 'approved',
                'recommendation_score' => '50.00',
                'inspected_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ],
        ]);
        InspectionRecommendation::query()->create([
            'minimum_score' => '80.00',
            'maximum_score' => '90.00',
            'recommendation_text' => 'Rekomendasi aktif untuk skor 85.',
            'is_active' => true,
        ]);
        InspectionRecommendation::query()->create([
            'minimum_score' => '0.00',
            'maximum_score' => '100.00',
            'recommendation_text' => 'Rekomendasi nonaktif tidak ditampilkan.',
            'is_active' => false,
        ]);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $response = $this->get(BuybackTransactionDetails::getUrl(['record' => $transactionId]));
        $response
            ->assertOk()
            ->assertSee('<th>Rekomendasi bobot</th>', false)
            ->assertSee('Rekomendasi aktif untuk skor 85.')
            ->assertDontSee('Rekomendasi nonaktif tidak ditampilkan.');
        $document = new \DOMDocument;
        @$document->loadHTML($response->getContent());
        $recommendationLabels = (new \DOMXPath($document))
            ->query('//*[contains(concat(" ", normalize-space(@class), " "), " buyback-detail-recommendation ")]');

        $this->assertSame(
            ['Rekomendasi aktif untuk skor 85.', '-'],
            array_map(
                fn (\DOMNode $node): string => trim($node->textContent),
                iterator_to_array($recommendationLabels),
            ),
        );
    }

    public function test_buyback_transactions_are_sorted_by_received_date_then_newest_id_by_default(): void
    {
        [$olderTransactionId] = $this->createScannerTransaction();
        DB::table('buyback_transactions')
            ->where('transaction_id', $olderTransactionId)
            ->update([
                'transaction_number' => 'BB-00121',
                'received_date' => '2026-10-19',
            ]);
        $now = now();
        $channelId = DB::table('buyback_transactions')
            ->where('transaction_id', $olderTransactionId)
            ->value('channel_id');

        foreach ([
            ['BB-00122', '2026-10-20'],
            ['BB-00123', '2026-10-20'],
        ] as [$transactionNumber, $receivedDate]) {
            DB::table('buyback_transactions')->insert([
                'transaction_number' => $transactionNumber,
                'channel_id' => $channelId,
                'created_by' => null,
                'received_date' => $receivedDate,
                'letter_number' => "SURAT-{$transactionNumber}",
                'expected_item_count' => 0,
                'transaction_status' => 'received',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $this->get('/admin/buyback-transactions')
            ->assertOk()
            ->assertSeeInOrder(['BB-00123', 'BB-00122', 'BB-00121']);
    }

    public function test_transaction_details_trim_trailing_zeroes_from_qr_and_qc_weights(): void
    {
        [$transactionId, , , $goldTypeId] = $this->createScannerTransaction(withProduct: true);
        $now = now();
        $itemId = DB::table('buyback_items')->insertGetId([
            'transaction_id' => $transactionId,
            'gold_type_id' => $goldTypeId,
            'identification_method' => 'qr_link',
            'identification_code' => 'ITEM-WEIGHT-001',
            'weight_snapshot' => '5.000',
            'item_status' => 'pending',
            'created_at' => $now,
            'updated_at' => $now,
        ], 'item_id');
        $inspectionId = DB::table('inspections')->insertGetId([
            'item_id' => $itemId,
            'inspected_by' => auth()->id(),
            'result_status' => 'approved',
            'inspected_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ], 'inspection_id');
        $checklistId = DB::table('inspection_checklists')->insertGetId([
            'gold_type_id' => $goldTypeId,
            'checklist_name' => 'Berat Emas',
            'is_required' => true,
            'display_order' => 1,
            'status' => 'active',
            'created_at' => $now,
            'updated_at' => $now,
        ], 'checklist_id');
        DB::table('inspection_details')->insert([
            'inspection_id' => $inspectionId,
            'checklist_id' => $checklistId,
            'checklist_name_snapshot' => 'Berat Emas',
            'result' => 'pass',
            'manual_value' => '4.990',
            'standard_weight_snapshot' => '5.000',
            'weight_difference_snapshot' => '0.010',
            'tolerance_minimum_snapshot' => '0.000',
            'tolerance_maximum_snapshot' => '1.000',
            'scale_value_snapshot' => 1,
            'scale_percentage_snapshot' => '80.00',
            'score_snapshot' => '80.0000',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $detailsResponse = $this->get(BuybackTransactionDetails::getUrl(['record' => $transactionId]));
        $detailsResponse
            ->assertOk()
            ->assertSee('<span>5 g</span>', false)
            ->assertSee('<small>QC: 4,99 g</small>', false)
            ->assertSee('0,01 g')
            ->assertSee('buyback-detail-weight-difference is-within-tolerance', false)
            ->assertDontSee('Selisih di atas toleransi')
            ->assertDontSee('5,000 g')
            ->assertDontSee('4,990 g')
            ->assertSee('Skor 80,00')
            ->assertDontSee('Skor 80,00%');
        $this->assertMatchesRegularExpression(
            '/Toleransi\s*0\s*–\s*1 g/',
            strip_tags($detailsResponse->getContent()),
        );

        $itemDetailsResponse = $this->get(BuybackItemDetails::getUrl(['record' => $itemId]));
        $itemDetailsResponse
            ->assertOk()
            ->assertSee('4,99 g')
            ->assertSee('Skor 80,00')
            ->assertDontSee('Skor 80,00%');
        $this->assertMatchesRegularExpression(
            '/Standar\s*5 g\s*·\s*Selisih\s*0,01 g\s*·\s*Toleransi\s*0\s*–\s*1 g/',
            strip_tags($itemDetailsResponse->getContent()),
        );
    }

    public function test_transaction_details_show_dash_when_qr_or_qc_weight_is_unavailable(): void
    {
        [$transactionId, , , $goldTypeId] = $this->createScannerTransaction(withProduct: true);
        $now = now();
        $missingQrItemId = DB::table('buyback_items')->insertGetId([
            'transaction_id' => $transactionId,
            'gold_type_id' => $goldTypeId,
            'identification_method' => 'qr_link',
            'identification_code' => 'ITEM-WEIGHT-MISSING-QR',
            'weight_snapshot' => null,
            'item_status' => 'pending',
            'created_at' => $now,
            'updated_at' => $now,
        ], 'item_id');
        DB::table('buyback_items')->insert([
            'transaction_id' => $transactionId,
            'gold_type_id' => $goldTypeId,
            'identification_method' => 'qr_link',
            'identification_code' => 'ITEM-WEIGHT-MISSING-QC',
            'weight_snapshot' => '5.000',
            'item_status' => 'pending',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $inspectionId = DB::table('inspections')->insertGetId([
            'item_id' => $missingQrItemId,
            'inspected_by' => auth()->id(),
            'result_status' => 'approved',
            'inspected_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ], 'inspection_id');
        $checklistId = DB::table('inspection_checklists')->insertGetId([
            'gold_type_id' => $goldTypeId,
            'checklist_name' => 'Berat Emas',
            'is_required' => true,
            'display_order' => 1,
            'status' => 'active',
            'created_at' => $now,
            'updated_at' => $now,
        ], 'checklist_id');
        DB::table('inspection_details')->insert([
            'inspection_id' => $inspectionId,
            'checklist_id' => $checklistId,
            'checklist_name_snapshot' => 'Berat Emas',
            'result' => 'measured',
            'manual_value' => '5.100',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $response = $this->get(BuybackTransactionDetails::getUrl(['record' => $transactionId]));

        $response
            ->assertOk()
            ->assertSee('ITEM-WEIGHT-MISSING-QR')
            ->assertSee('ITEM-WEIGHT-MISSING-QC')
            ->assertDontSee('NaN')
            ->assertDontSee('buyback-detail-weight-difference is-over-tolerance');

        $this->assertSame(
            2,
            substr_count($response->getContent(), 'buyback-detail-weight-difference is-unavailable">—</span>'),
        );
    }

    public function test_transaction_details_show_weight_totals_per_gold_type_and_overall(): void
    {
        [$transactionId, , , $mintedTypeId] = $this->createScannerTransaction(withProduct: true);
        app(GoldTypeSeeder::class)->run();

        $microTypeId = (int) DB::table('gold_types')
            ->whereRaw('LOWER(type_name) = ?', ['micro minted'])
            ->value('gold_type_id');
        $kilobarTypeId = (int) DB::table('gold_types')
            ->whereRaw('LOWER(type_name) = ?', ['kilobar'])
            ->value('gold_type_id');
        $now = now();

        DB::table('buyback_items')->insert([
            [
                'transaction_id' => $transactionId,
                'gold_type_id' => $microTypeId,
                'identification_method' => 'qr_link',
                'identification_code' => 'TOTAL-MICRO-001',
                'weight_snapshot' => '0.200',
                'item_status' => 'approved',
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'transaction_id' => $transactionId,
                'gold_type_id' => $mintedTypeId,
                'identification_method' => 'qr_link',
                'identification_code' => 'TOTAL-SMALL-001',
                'weight_snapshot' => '10.500',
                'item_status' => 'approved',
                'created_at' => $now,
                'updated_at' => $now,
            ],
        ]);
        $goldbarItemId = DB::table('buyback_items')->insertGetId([
            'transaction_id' => $transactionId,
            'gold_type_id' => $kilobarTypeId,
            'identification_method' => 'manual',
            'identification_code' => 'TOTAL-GOLDBAR-001',
            'ema_code_snapshot' => 'EMA-TOTAL-001',
            'item_status' => 'approved',
            'created_at' => $now,
            'updated_at' => $now,
        ], 'item_id');
        $inspectionId = DB::table('inspections')->insertGetId([
            'item_id' => $goldbarItemId,
            'inspected_by' => auth()->id(),
            'result_status' => 'approved',
            'inspected_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ], 'inspection_id');
        $weightChecklistId = DB::table('inspection_checklists')->insertGetId([
            'gold_type_id' => $kilobarTypeId,
            'checklist_name' => 'Berat Emas',
            'is_required' => true,
            'display_order' => 1,
            'status' => 'active',
            'created_at' => $now,
            'updated_at' => $now,
        ], 'checklist_id');
        DB::table('inspection_details')->insert([
            'inspection_id' => $inspectionId,
            'checklist_id' => $weightChecklistId,
            'checklist_name_snapshot' => 'Berat Emas',
            'result' => 'measured',
            'manual_value' => '250.000',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $detailsUrl = BuybackTransactionDetails::getUrl(['record' => $transactionId]);

        $this->get($detailsUrl)
            ->assertOk()
            ->assertSee('Rincian barang')
            ->assertDontSee('<th>Keaslian</th>', false)
            ->assertDontSee('<td>Minted</td>', false)
            ->assertSee('Jumlah total per jenis emas')
            ->assertSee('Micro Goldbar')
            ->assertSee('Small Goldbar')
            ->assertSee('Goldbar')
            ->assertSee('<strong>EMA-TOTAL-001</strong>', false)
            ->assertDontSee('TOTAL-GOLDBAR-001')
            ->assertSee('0,2 g')
            ->assertSee('10,5 g')
            ->assertSee('250 g')
            ->assertSeeInOrder([
                '<th>Total keseluruhan</th>',
                '<td>3</td>',
                '<th>260,7 g</th>',
            ], false)
            ->assertSee('Total keseluruhan')
            ->assertSee('260,7 g');
    }

    public function test_printer_management_api_is_removed_and_receipt_printing_remains_available(): void
    {
        [$transactionId] = $this->createScannerTransaction();
        $role = AccessRole::findOrCreate('Transaction Viewer Test', 'web');
        $role->syncPermissions(['transactions.view']);
        auth()->user()->syncRoles($role);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $this->getJson('/admin/mpdm/printers')->assertNotFound();
        $this->postJson('/admin/mpdm/printers', [])->assertNotFound();
        $this->putJson('/admin/mpdm/printers/1', [])->assertNotFound();

        $this->get(BuybackTransactionDetails::getUrl(['record' => $transactionId]))
            ->assertOk()
            ->assertDontSee('Cetak Dokumen');

        $printer = Printer::query()->create([
            'name' => 'Printer Test',
            'connection_type' => 'usb',
            'paper_width' => '58mm',
            'driver_type' => 'pdf',
            'is_default' => true,
            'status' => 'active',
        ]);

        foreach (['received', 'in_progress', 'in_inspection'] as $status) {
            DB::table('buyback_transactions')
                ->where('transaction_id', $transactionId)
                ->update(['transaction_status' => $status]);

            $this->get(route('buyback.transactions.receipt.device', [
                'transaction' => $transactionId,
            ]))->assertForbidden();
            $this->get(route('buyback.transactions.receipt', [
                'transaction' => $transactionId,
                'printer' => $printer->getKey(),
            ]))->assertForbidden();
        }

        DB::table('buyback_transactions')
            ->where('transaction_id', $transactionId)
            ->update(['transaction_status' => 'completed']);

        $this->get(BuybackTransactionDetails::getUrl(['record' => $transactionId]))
            ->assertOk()
            ->assertSee('Cetak Dokumen');
        $this->get(route('buyback.transactions.receipt.device', [
            'transaction' => $transactionId,
        ]))->assertOk();
        $this->get(route('buyback.transactions.receipt', [
            'transaction' => $transactionId,
            'printer' => $printer->getKey(),
        ]))->assertOk();
    }

    public function test_buyback_document_uses_a4_layout_and_transaction_data(): void
    {
        [$transactionId, , , $goldTypeId] = $this->createScannerTransaction(withProduct: true);
        DB::table('buyback_transactions')
            ->where('transaction_id', $transactionId)
            ->update([
                'transaction_number' => 'BB-RECEIPT-001',
                'expected_item_count' => 1,
                'transaction_status' => 'completed',
            ]);
        $this->get(route('buyback.transactions.receipt.device', [
            'transaction' => $transactionId,
        ]))
            ->assertOk()
            ->assertSee('size: A4 portrait', false)
            ->assertSee('Dokumen Transaksi Buyback')
            ->assertDontSee('class="items-table"', false)
            ->assertDontSee('NOTA BUYBACK');

        DB::table('buyback_items')->insert([
            'transaction_id' => $transactionId,
            'gold_type_id' => $goldTypeId,
            'identification_method' => 'barcode',
            'identification_code' => 'RECEIPT-ITEM-001',
            'production_code_snapshot' => 'PROD-RECEIPT-001',
            'sku_snapshot' => 'SKU-RECEIPT-001',
            'weight_snapshot' => '12.500',
            'item_status' => 'pending',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $kilobarTypeId = DB::table('gold_types')->insertGetId([
            'type_name' => 'Kilobar',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ], 'gold_type_id');
        DB::table('buyback_items')->insert([
            'transaction_id' => $transactionId,
            'gold_type_id' => $kilobarTypeId,
            'identification_method' => 'manual',
            'identification_code' => 'KILOBAR-RECEIPT-INTERNAL',
            'ema_code_snapshot' => 'EMA-RECEIPT-001',
            'item_status' => 'approved',
            'created_at' => now(),
            'updated_at' => now(),
        ], 'item_id');
        $kilobarItemId = (int) DB::table('buyback_items')
            ->where('transaction_id', $transactionId)
            ->where('ema_code_snapshot', 'EMA-RECEIPT-001')
            ->value('item_id');
        $inspectionId = DB::table('inspections')->insertGetId([
            'item_id' => $kilobarItemId,
            'inspected_by' => auth()->id(),
            'result_status' => 'approved',
            'inspected_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ], 'inspection_id');
        $weightChecklistId = DB::table('inspection_checklists')->insertGetId([
            'gold_type_id' => $kilobarTypeId,
            'checklist_name' => 'Berat Emas',
            'is_required' => true,
            'display_order' => 1,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ], 'checklist_id');
        DB::table('inspection_details')->insert([
            'inspection_id' => $inspectionId,
            'checklist_id' => $weightChecklistId,
            'checklist_name_snapshot' => 'Berat Emas',
            'result' => 'measured',
            'manual_value' => '1000.000',
            'standard_weight_snapshot' => '1000.000',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $printer = Printer::query()->create([
            'name' => 'Printer Kasir',
            'connection_type' => 'usb',
            'paper_width' => '58mm',
            'driver_type' => 'pdf',
            'is_default' => true,
            'status' => 'active',
        ]);

        $this->get(route('buyback.transactions.receipt', [
            'transaction' => $transactionId,
            'printer' => $printer->getKey(),
        ]))
            ->assertOk()
            ->assertSee('BB-RECEIPT-001')
            ->assertSeeInOrder([
                '<span>No. Surat</span>',
                '<span>Tanggal</span>',
                '<span>Channel</span>',
                '<span>Pelaksana</span>',
            ], false)
            ->assertSee('<span>Channel</span><strong>BSI</strong>', false)
            ->assertSee('<span>No. Surat</span><strong>BSI/BB/SCAN-001</strong>', false)
            ->assertSee('<span>Pemeriksa</span>', false)
            ->assertSee('Panel Test User')
            ->assertSeeInOrder([
                '<span> Mengetahui</span>',
                '<div class="document-signature-line"></div>',
                '<span>Pemeriksa</span>',
                '<strong>Panel Test User</strong>',
            ], false)
            ->assertSee('class="document-signature-line"', false)
            ->assertSee('PROD-RECEIPT-001')
            ->assertSee('max-width: 210mm;', false)
            ->assertSee('padding: 14mm;', false)
            ->assertSee('.document-closing {', false)
            ->assertSee('break-inside: avoid;', false)
            ->assertSee('<section class="document-closing" aria-label="Ringkasan dan pengesahan transaksi">', false)
            ->assertSee('padding: 9px 7px;', false)
            ->assertDontSee('padding: 4px 5px;', false)
            ->assertSee('.document-meta {', false)
            ->assertSee('margin: 12px 0 16px;', false)
            ->assertSee('.document-item-results {', false)
            ->assertSee('grid-template-columns: minmax(0, 1fr);', false)
            ->assertSeeInOrder([
                '@media (max-width: 760px)',
                '@media print',
                '.document-item-results {',
                'grid-template-columns: minmax(0, 1fr);',
            ], false)
            ->assertSee('<table class="items-table document-item-result-table">', false)
            ->assertSeeInOrder([
                '<h2 class="document-section-title">Barang Lolos</h2>',
                '<th>No.</th>',
                '<th>SKU</th>',
                '<th>Barang</th>',
                '<th>Berat QC</th>',
                '<th>Hasil bobot QC</th>',
                '<th>Rekomendasi</th>',
                '<strong class="item-code">EMA-RECEIPT-001</strong>',
                '<h2 class="document-section-title">Barang Tidak Lolos</h2>',
                '<th>No.</th>',
                '<th>SKU</th>',
                '<th>Barang</th>',
                '<th>Berat QC</th>',
                '<th>Hasil bobot QC</th>',
                '<th>Rekomendasi</th>',
                '<td rowspan="1">1</td>',
                '<td rowspan="1">SKU-RECEIPT-001</td>',
                '<strong class="item-code">PROD-RECEIPT-001</strong>',
                'Belum diperiksa',
                '<h2 class="document-section-title">Total Barang</h2>',
            ], false)
            ->assertDontSee('<h2 class="document-section-title">Daftar Barang</h2>', false)
            ->assertSee('<h2 class="document-section-title">Total Barang</h2>', false)
            ->assertDontSee('Daftar Micro/Small Goldbar')
            ->assertDontSee('Daftar Goldbar')
            ->assertSee('<th>Jenis Emas</th>', false)
            ->assertSee('<th>SKU</th>', false)
            ->assertSee('<th>Jumlah</th>', false)
            ->assertSee('<th>Berat Standar</th>', false)
            ->assertSee('<th>Berat Hasil Pemeriksaan</th>', false)
            ->assertSee('<td>Small Goldbar</td>', false)
            ->assertSee('<td>Goldbar</td>', false)
            ->assertSee('<th>Total keseluruhan</th>', false)
            ->assertSeeInOrder([
                '<td>Small Goldbar</td>',
                '<td>1</td>',
                '<td>12,5 g</td>',
                '<td>—</td>',
                '<td>Goldbar</td>',
                '<td>1</td>',
                '<td>1.000 g</td>',
                '<td>1.000 g</td>',
                '<th>Total keseluruhan</th>',
                '<th>2</th>',
                '<th>1.012,5 g</th>',
                '<th>1.000 g</th>',
            ], false)
            ->assertDontSee('Total Micro/Small Goldbar:')
            ->assertDontSee('Total Goldbar:')
            ->assertDontSee('KILOBAR-RECEIPT-INTERNAL')
            ->assertDontSee('1.000,000 g')
            ->assertSee('12,5 g')
            ->assertDontSee('Kadar')
            ->assertSee('size: A4 portrait', false);

        $printer->update(['status' => 'inactive']);

        $this->get(route('buyback.transactions.receipt', [
            'transaction' => $transactionId,
            'printer' => $printer->getKey(),
        ]))->assertNotFound();
    }

    public function test_buyback_receipt_shows_saved_qc_recommendation_score_for_approved_items(): void
    {
        [$transactionId, , , $goldTypeId] = $this->createScannerTransaction(withProduct: true);
        DB::table('buyback_transactions')
            ->where('transaction_id', $transactionId)
            ->update(['transaction_status' => 'completed']);
        app(InspectionChecklistSeeder::class)->run();
        $weightChecklistId = $this->checklistId($goldTypeId, 'Berat Emas');
        $now = now();
        $itemId = DB::table('buyback_items')->insertGetId([
            'transaction_id' => $transactionId,
            'gold_type_id' => $goldTypeId,
            'identification_method' => 'qr_link',
            'identification_code' => 'RECEIPT-WEIGHT-SCORE',
            'weight_snapshot' => '1.000',
            'item_status' => 'approved',
            'created_at' => $now,
            'updated_at' => $now,
        ], 'item_id');
        DB::table('inspections')->insert([
            'item_id' => $itemId,
            'inspected_by' => auth()->id(),
            'result_status' => 'approved',
            'recommendation_score' => '73.50',
            'inspected_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $rejectedItemId = DB::table('buyback_items')->insertGetId([
            'transaction_id' => $transactionId,
            'gold_type_id' => $goldTypeId,
            'identification_method' => 'qr_link',
            'identification_code' => 'RECEIPT-REJECTED-WEIGHT-SCORE',
            'weight_snapshot' => '0.500',
            'item_status' => 'rejected',
            'created_at' => $now,
            'updated_at' => $now,
        ], 'item_id');
        $unmatchedItemId = DB::table('buyback_items')->insertGetId([
            'transaction_id' => $transactionId,
            'gold_type_id' => $goldTypeId,
            'identification_method' => 'qr_link',
            'identification_code' => 'RECEIPT-UNMATCHED-WEIGHT-SCORE',
            'item_status' => 'rejected',
            'created_at' => $now,
            'updated_at' => $now,
        ], 'item_id');
        DB::table('buyback_items')->insert([
            'transaction_id' => $transactionId,
            'gold_type_id' => $goldTypeId,
            'identification_method' => 'qr_link',
            'identification_code' => 'RECEIPT-EMPTY-WEIGHT-SCORE',
            'weight_snapshot' => '0.500',
            'item_status' => 'pending',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        DB::table('inspections')->insert([
            'item_id' => $rejectedItemId,
            'inspected_by' => auth()->id(),
            'result_status' => 'rejected',
            'recommendation_score' => '0.00',
            'inspected_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        DB::table('inspections')->insert([
            'item_id' => $unmatchedItemId,
            'inspected_by' => auth()->id(),
            'result_status' => 'rejected',
            'recommendation_score' => '50.00',
            'inspected_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        DB::table('inspection_details')->insert([
            [
                'inspection_id' => DB::table('inspections')->where('item_id', $itemId)->value('inspection_id'),
                'checklist_id' => $weightChecklistId,
                'checklist_name_snapshot' => 'Berat Emas',
                'result' => 'measured',
                'manual_value' => '1.015',
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'inspection_id' => DB::table('inspections')->where('item_id', $rejectedItemId)->value('inspection_id'),
                'checklist_id' => $weightChecklistId,
                'checklist_name_snapshot' => 'Berat Emas',
                'result' => 'measured',
                'manual_value' => '0.505',
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'inspection_id' => DB::table('inspections')->where('item_id', $unmatchedItemId)->value('inspection_id'),
                'checklist_id' => $weightChecklistId,
                'checklist_name_snapshot' => 'Berat Emas',
                'result' => 'measured',
                'manual_value' => '0.750',
                'created_at' => $now,
                'updated_at' => $now,
            ],
        ]);
        InspectionRecommendation::query()->create([
            'minimum_score' => '70.00',
            'maximum_score' => '75.00',
            'recommendation_text' => 'Rekomendasi untuk bobot lolos.',
            'is_active' => true,
        ]);
        InspectionRecommendation::query()->create([
            'minimum_score' => '0.00',
            'maximum_score' => '0.00',
            'recommendation_text' => 'Rekomendasi untuk bobot nol.',
            'is_active' => true,
        ]);
        InspectionRecommendation::query()->create([
            'minimum_score' => '0.00',
            'maximum_score' => '100.00',
            'recommendation_text' => 'Rekomendasi nonaktif tidak ditampilkan.',
            'is_active' => false,
        ]);

        $html = $this->get(route('buyback.transactions.receipt.device', [
            'transaction' => $transactionId,
        ]))
            ->assertOk()
            ->assertSee('<th>Hasil bobot QC</th>', false)
            ->assertSee('<th>Rekomendasi</th>', false)
            ->assertSee('<td>73,5 / 100</td>', false)
            ->assertSee('<td>0 / 100</td>', false)
            ->assertSee('<td>50 / 100</td>', false)
            ->assertSee('<td>-</td>', false)
            ->assertSee('Selisih: 0,015 g')
            ->assertSee('Selisih: 0,005 g')
            ->assertSee('Selisih: —')
            ->assertSee('document-weight-difference is-over-tolerance', false)
            ->assertSee('document-weight-difference is-within-tolerance', false)
            ->assertSee('Rekomendasi untuk bobot lolos.')
            ->assertSee('Rekomendasi untuk bobot nol.')
            ->assertDontSee('Rekomendasi nonaktif tidak ditampilkan.')
            ->getContent();

        $this->assertSame(2, substr_count($html, 'Selisih: —'));
    }

    public function test_transaction_document_groups_items_with_the_same_sku_and_numbers_each_sku_once(): void
    {
        [$transactionId, , , $goldTypeId] = $this->createScannerTransaction(withProduct: true);
        DB::table('buyback_transactions')
            ->where('transaction_id', $transactionId)
            ->update(['transaction_status' => 'completed']);
        $now = now();

        foreach (['PROD-SKU-ITEM-001', 'PROD-SKU-ITEM-002'] as $productionCode) {
            DB::table('buyback_items')->insert([
                'transaction_id' => $transactionId,
                'gold_type_id' => $goldTypeId,
                'identification_method' => 'qr_link',
                'identification_code' => $productionCode,
                'production_code_snapshot' => $productionCode,
                'sku_snapshot' => 'SKU-SHARED-001',
                'weight_snapshot' => '0.250',
                'item_status' => 'pending',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        $html = $this->get(route('buyback.transactions.receipt.device', [
            'transaction' => $transactionId,
        ]))
            ->assertOk()
            ->assertSeeInOrder([
                'Barang Lolos',
                'Belum ada barang yang lolos.',
                'Barang Tidak Lolos',
                '<td rowspan="2">1</td>',
                '<td rowspan="2">',
                'SKU-SHARED-001',
                'PROD-SKU-ITEM-001',
                'PROD-SKU-ITEM-002',
                'Belum diperiksa',
                'Total Barang',
            ], false)
            ->getContent();

        $this->assertSame(1, substr_count($html, '<td rowspan="2">1</td>'));
        $this->assertSame(1, substr_count($html, 'SKU-SHARED-001'));
        $this->assertStringNotContainsString('Daftar Barang', $html);
        $this->assertSame(2, substr_count($html, '<th>No.</th>'));
        $this->assertStringNotContainsString('2 barang', $html);
    }

    public function test_buyback_document_hides_qr_weight_column_for_kilobar_only_transactions(): void
    {
        [$transactionId] = $this->createScannerTransaction();
        DB::table('buyback_transactions')
            ->where('transaction_id', $transactionId)
            ->update(['transaction_status' => 'completed']);
        $now = now();
        $kilobarTypeId = DB::table('gold_types')->insertGetId([
            'type_name' => 'Kilobar',
            'status' => 'active',
            'created_at' => $now,
            'updated_at' => $now,
        ], 'gold_type_id');
        DB::table('buyback_items')->insert([
            'transaction_id' => $transactionId,
            'gold_type_id' => $kilobarTypeId,
            'identification_method' => 'manual',
            'identification_code' => 'KILOBAR-ONLY-INTERNAL',
            'ema_code_snapshot' => 'EMA-KILOBAR-ONLY',
            'item_status' => 'approved',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $this->get(route('buyback.transactions.receipt.device', [
            'transaction' => $transactionId,
        ]))
            ->assertOk()
            ->assertDontSee('<th>Berat pada Data Produk</th>', false)
            ->assertSee('Barang Tidak Lolos')
            ->assertDontSee('Daftar Goldbar')
            ->assertDontSee('Daftar Barang')
            ->assertSeeInOrder([
                '<h2 class="document-section-title">Barang Lolos</h2>',
                '<td colspan="6" class="document-empty-cell">Belum ada barang yang lolos.</td>',
                '<h2 class="document-section-title">Barang Tidak Lolos</h2>',
                '<strong class="item-code">EMA-KILOBAR-ONLY</strong>',
                'Goldbar',
                'Belum diperiksa',
                '<td>—</td>',
                '<th>Total keseluruhan</th>',
                '<th>1</th>',
                '<th>—</th>',
            ], false);
    }

    public function test_buyback_document_shows_no_inspection_weight_for_micro_goldbar(): void
    {
        [$transactionId] = $this->createScannerTransaction();
        DB::table('buyback_transactions')
            ->where('transaction_id', $transactionId)
            ->update(['transaction_status' => 'completed']);
        $goldTypeIds = $this->createSupportedReceptionGoldTypes();
        $itemId = DB::table('buyback_items')->insertGetId([
            'transaction_id' => $transactionId,
            'gold_type_id' => $goldTypeIds['micro minted'],
            'identification_method' => 'barcode',
            'identification_code' => 'MICRO-QC-WEIGHT-001',
            'sku_snapshot' => 'SKU-MICRO-QC-001',
            'weight_snapshot' => '0.250',
            'item_status' => 'approved',
            'created_at' => now(),
            'updated_at' => now(),
        ], 'item_id');
        $inspectionId = DB::table('inspections')->insertGetId([
            'item_id' => $itemId,
            'inspected_by' => auth()->id(),
            'result_status' => 'approved',
            'inspected_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ], 'inspection_id');
        $checklistId = DB::table('inspection_checklists')->insertGetId([
            'gold_type_id' => $goldTypeIds['micro minted'],
            'checklist_name' => 'Berat Emas',
            'is_required' => true,
            'display_order' => 1,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ], 'checklist_id');
        DB::table('inspection_details')->insert([
            'inspection_id' => $inspectionId,
            'checklist_id' => $checklistId,
            'checklist_name_snapshot' => 'Berat Emas',
            'result' => 'measured',
            'manual_value' => '0.200',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->get(route('buyback.transactions.receipt.device', [
            'transaction' => $transactionId,
        ]))
            ->assertOk()
            ->assertSee(
                '<td colspan="6" class="document-empty-cell">Tidak ada barang yang ditolak atau menunggu pemeriksaan.</td>',
                false,
            )
            ->assertSeeInOrder([
                '<td>Micro Goldbar</td>',
                '<td>1</td>',
                '<td>0,25 g</td>',
                '<td>—</td>',
            ], false);
    }

    public function test_permission_seeder_preserves_legacy_printer_management_permission_and_assignment(): void
    {
        $this->createUser('active');
        $permission = AccessPermission::query()->create([
            'name' => 'printers.manage',
            'guard_name' => 'web',
            'display_name' => 'Kelola konfigurasi printer',
        ]);
        $role = AccessRole::findOrCreate('Legacy Printer Manager', 'web');
        $role->permissions()->attach($permission);

        app(PermissionRoleSeeder::class)->run();

        $this->assertDatabaseHas('access_permissions', [
            'name' => 'printers.manage',
            'guard_name' => 'web',
        ]);
        $this->assertTrue($role->fresh()->permissions()->whereKey($permission->getKey())->exists());
    }

    public function test_user_without_transaction_detail_permission_is_forbidden_from_the_details_page(): void
    {
        $user = $this->createUser('active');
        [$transactionId] = $this->createScannerTransaction();
        $user->syncRoles(AccessRole::findOrCreate('No Transaction Detail Access', 'web'));
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $this->actingAs($user)
            ->get(BuybackTransactionDetails::getUrl(['record' => $transactionId]))
            ->assertForbidden();
    }

    public function test_completed_transaction_list_preserves_standalone_item_details(): void
    {
        [$transactionId, , , $goldTypeId] = $this->createScannerTransaction(withProduct: true);
        DB::table('buyback_transactions')
            ->where('transaction_id', $transactionId)
            ->update(['transaction_status' => 'completed']);
        $role = AccessRole::findOrCreate('Buyback Item Viewer Test', 'web');
        $role->syncPermissions(['items.view']);
        auth()->user()->syncRoles($role);
        $itemId = DB::table('buyback_items')->insertGetId([
            'transaction_id' => $transactionId,
            'gold_type_id' => $goldTypeId,
            'identification_method' => 'barcode',
            'identification_code' => 'ITEM-VIEW-001',
            'production_code_snapshot' => 'PROD-VIEW-001',
            'ema_code_snapshot' => 'EMA-VIEW-001',
            'weight_snapshot' => '5.000',
            'authenticity_snapshot' => 'Minted',
            'item_status' => 'pending',
            'created_at' => now(),
            'updated_at' => now(),
        ], 'item_id');
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $detailsUrl = BuybackItemDetails::getUrl(['record' => $itemId]);

        $this->get('/admin/buyback-items')
            ->assertOk()
            ->assertSee('Transaksi Buyback Selesai')
            ->assertSee('BB-20261019-SCAN-001')
            ->assertSee('Selesai')
            ->assertDontSee('ITEM-VIEW-001')
            ->assertDontSee('New buyback item');

        $this->get('/admin/buyback-items/create')
            ->assertNotFound();

        $this->get($detailsUrl)
            ->assertOk()
            ->assertSee('Detail Barang Buyback')
            ->assertSee('Kembali ke transaksi buyback selesai')
            ->assertSee('/admin/buyback-items', false)
            ->assertSee('ITEM-VIEW-001')
            ->assertSee('BB-20261019-SCAN-001')
            ->assertSee('Small Goldbar')
            ->assertSee('PROD-VIEW-001')
            ->assertSee('EMA-VIEW-001')
            ->assertSee('5 g')
            ->assertDontSee('Kadar')
            ->assertSee('Belum diperiksa')
            ->assertSee('Barang ini belum memiliki hasil pemeriksaan QC.');

    }

    public function test_user_without_buyback_item_permission_is_forbidden_from_item_details_page(): void
    {
        [$transactionId, , , $goldTypeId] = $this->createScannerTransaction(withProduct: true);
        $itemId = DB::table('buyback_items')->insertGetId([
            'transaction_id' => $transactionId,
            'gold_type_id' => $goldTypeId,
            'identification_method' => 'manual',
            'identification_code' => 'ITEM-FORBIDDEN-001',
            'item_status' => 'pending',
            'created_at' => now(),
            'updated_at' => now(),
        ], 'item_id');
        $user = $this->createUser('restricted');
        $user->syncRoles(AccessRole::findOrCreate('No Buyback Item Access', 'web'));
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $this->actingAs($user)
            ->get(BuybackItemDetails::getUrl(['record' => $itemId]))
            ->assertForbidden();
    }

    public function test_completed_transaction_list_does_not_show_item_identifiers(): void
    {
        [$transactionId] = $this->createScannerTransaction();
        DB::table('buyback_transactions')
            ->where('transaction_id', $transactionId)
            ->update(['transaction_status' => 'completed']);
        $now = now();
        $kilobarTypeId = DB::table('gold_types')->insertGetId([
            'type_name' => 'Kilobar',
            'status' => 'active',
            'created_at' => $now,
            'updated_at' => $now,
        ], 'gold_type_id');
        DB::table('buyback_items')->insert([
            'transaction_id' => $transactionId,
            'gold_type_id' => $kilobarTypeId,
            'identification_method' => 'manual',
            'identification_code' => 'KILOBAR-INTERNAL-001',
            'ema_code_snapshot' => 'EMA-123456',
            'item_status' => 'approved',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $this->get('/admin/buyback-items')
            ->assertOk()
            ->assertSee('BB-20261019-SCAN-001')
            ->assertSee('Selesai')
            ->assertDontSee('EMA-123456')
            ->assertDontSee('KILOBAR-INTERNAL-001');
    }

    public function test_editing_a_role_preserves_permissions_the_editor_cannot_manage(): void
    {
        $user = $this->createUser('active');
        $editorRole = AccessRole::findOrCreate('Role Editor Test', 'web');
        $editorRole->syncPermissions(['dashboard.view', 'roles.view', 'roles.update']);
        $user->syncRoles($editorRole);

        $targetRole = AccessRole::findOrCreate('Role Target Test', 'web');
        $targetRole->syncPermissions([
            'dashboard.view',
            'buyback.scan',
            'inspection.recommendations.manage',
            'partners.delete',
        ]);

        $this->actingAs($user);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $this->get(RoleResource::getUrl('edit', ['record' => $targetRole]))
            ->assertOk()
            ->assertSee('Dashboard')
            ->assertSee('Manajemen Akses')
            ->assertDontSee('Pemeriksaan QC')
            ->assertDontSee('inspections.view')
            ->assertDontSee('Hapus partner');

        $selectedNames = RoleResource::selectedPermissionNames([
            'buyback' => ['buyback.scan'],
        ]);
        $this->assertSame([], $selectedNames);

        RoleResource::syncSelectedPermissions($targetRole, $selectedNames);

        $this->assertFalse($targetRole->hasPermissionTo('dashboard.view'));
        $this->assertTrue($targetRole->hasPermissionTo('buyback.scan'));
        $this->assertTrue($targetRole->hasPermissionTo('inspection.recommendations.manage'));
        $this->assertTrue($targetRole->hasPermissionTo('partners.delete'));
    }

    public function test_inactive_role_does_not_grant_permissions_alongside_an_active_role(): void
    {
        $user = $this->createUser('active');
        $user->syncRoles(['Operator Buyback', 'Administrator']);
        AccessRole::query()
            ->where('name', 'Administrator')
            ->update(['status' => 'inactive']);
        $user->refresh();

        $this->assertTrue($user->can('buyback.receive'));
        $this->assertFalse($user->can('users.view'));
    }

    public function test_user_can_log_in_with_email_and_password(): void
    {
        $user = $this->createUser('active');
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        Livewire::test(Login::class)
            ->fillForm([
                'email' => $user->email,
                'password' => 'test-password',
            ])
            ->call('authenticate')
            ->assertRedirect('/admin');
    }

    public function test_inactive_user_cannot_log_in_to_the_panel(): void
    {
        $user = $this->createUser('inactive');
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        Livewire::test(Login::class)
            ->fillForm([
                'email' => $user->email,
                'password' => 'test-password',
            ])
            ->call('authenticate')
            ->assertHasFormErrors(['email']);

        $this->assertGuest();
    }

    public function test_user_cannot_log_in_when_their_department_is_inactive(): void
    {
        $user = $this->createUser('active');
        $user->department()->update(['status' => 'inactive']);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        Livewire::test(Login::class)
            ->fillForm([
                'email' => $user->email,
                'password' => 'test-password',
            ])
            ->call('authenticate')
            ->assertHasFormErrors(['email']);

        $this->assertGuest();
    }

    public function test_initial_admin_command_creates_user_department_and_role_with_hashed_password(): void
    {
        $this->artisan('app:create-initial-admin-user')
            ->expectsQuestion('Nama lengkap', 'Admin Pertama')
            ->expectsQuestion('Email', 'admin@example.test')
            ->expectsQuestion('Nama departemen', 'Operasional')
            ->expectsQuestion('Password admin (minimal 12 karakter)', 'strong-password-123')
            ->expectsQuestion('Ulangi password admin', 'strong-password-123')
            ->expectsOutput('Administrator awal berhasil dibuat. Silakan masuk melalui /admin/login.')
            ->assertExitCode(0);

        $user = User::query()->where('email', 'admin@example.test')->firstOrFail();

        $this->assertSame('Admin Pertama', $user->full_name);
        $this->assertSame('Operasional', $user->department->department_name);
        $this->assertSame('Administrator', $user->role->role_name);
        $this->assertTrue(Hash::check('strong-password-123', $user->password_hash));
        $this->assertTrue($user->hasRole('Administrator'));
        $this->assertTrue($user->can('buyback.complete'));
    }

    public function test_initial_admin_command_refuses_to_create_another_admin(): void
    {
        $this->createUser('active');

        $this->artisan('app:create-initial-admin-user')
            ->expectsOutput('Administrator awal hanya dapat dibuat saat belum ada pengguna.')
            ->assertExitCode(1);

        $this->assertDatabaseCount('users', 1);
    }

    public function test_home_page_redirects_to_the_admin_dashboard(): void
    {
        $this->get('/')
            ->assertRedirectToRoute('filament.admin.pages.dashboard');
    }

    public function test_dashboard_shows_buyback_overview_to_an_active_user(): void
    {
        $user = $this->createUser('active');
        $this->actingAs($user);
        $this->createTransactionWithApprovedAndPendingItems($user);

        $this->get('/admin')
            ->assertOk()
            ->assertSee('Dashboard Buyback')
            ->assertSee('fi-dashboard-page')
            ->assertSee('Total Transaksi')
            ->assertDontSee('Total Barang Terverifikasi')
            ->assertDontSee('Belum Diperiksa')
            ->assertSee('Barang Ditolak')
            ->assertSee('Sedang Diproses')
            ->assertDontSee('Tren Transaksi Buyback Bulanan')
            ->assertSee('Riwayat Transaksi Buyback Terbaru')
            ->assertSee('BB-20261015-001')
            ->assertSee('Selesai · 1 belum diperiksa · 1 ditolak')
            ->assertDontSee('Ringkasan QC');
    }

    public function test_dashboard_reception_action_requires_buyback_receive_permission(): void
    {
        $receiver = $this->createUser('active');
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $this->actingAs($receiver);
        Livewire::test(Dashboard::class)
            ->assertActionVisible('newTransaction')
            ->assertSee(ReceiveBuybackTransaction::getUrl(), false);
        $this->get(ReceiveBuybackTransaction::getUrl())->assertOk();

        $viewer = $this->createUser('pending');
        $legacyRole = Role::query()->create([
            'role_name' => 'Dashboard Viewer',
            'status' => 'active',
        ]);
        $dashboardRole = AccessRole::findOrCreate('Dashboard Viewer', 'web');
        $dashboardRole->syncPermissions(['dashboard.view']);
        $viewer->update([
            'role_id' => $legacyRole->role_id,
            'status' => 'active',
        ]);
        $viewer->syncRoles($dashboardRole);

        $this->actingAs($viewer);
        Livewire::test(Dashboard::class)
            ->assertActionHidden('newTransaction')
            ->assertDontSee(ReceiveBuybackTransaction::getUrl(), false);
        $this->get(ReceiveBuybackTransaction::getUrl())->assertForbidden();
    }

    public function test_panel_resource_pages_redirect_guests_to_login(): void
    {
        $this->get('/admin/buyback-transactions')->assertRedirect('/admin/login');
    }

    public function test_reception_form_matches_the_first_workflow_step(): void
    {
        $this->signIn();
        $supportedTypeIds = $this->createSupportedReceptionGoldTypes();

        $this->get('/admin/informasi-penerimaan')
            ->assertOk()
            ->assertSee('Informasi penerimaan')
            ->assertSee('Verifikasi buyback')
            ->assertSee('Penyelesaian')
            ->assertDontSee('Pemeriksaan emas')
            ->assertSee('Channel penerimaan')
            ->assertSee('Tanggal penerimaan')
            ->assertSee('Nomor surat')
            ->assertSee('Jumlah barang per tipe')
            ->assertSeeInOrder(['Tipe barang', 'Jumlah barang'])
            ->assertSee('Jumlah barang')
            ->assertSee('Tipe barang')
            ->assertSee('Micro Goldbar (0.1–0.25 gr)')
            ->assertSee('Small Goldbar (0.5–100 gr)')
            ->assertSee('Goldbar (125–1,000 gr)')
            ->assertSee('Tambah tipe barang')
            ->assertSee('Simpan &amp; lanjut verifikasi', false);
    }

    public function test_gold_type_weight_range_is_editable_and_controls_scan_classification(): void
    {
        $user = $this->createUser('active');
        $this->actingAs($user);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        Livewire::test(CreateGoldType::class)
            ->fillForm([
                'type_name' => 'Micro Minted',
                'status' => 'active',
                'minimum_weight' => '0.300',
                'maximum_weight' => '0.100',
            ])
            ->call('create')
            ->assertHasFormErrors(['minimum_weight', 'maximum_weight']);

        Livewire::test(CreateGoldType::class)
            ->assertFormFieldExists('minimum_weight')
            ->assertFormFieldExists('maximum_weight')
            ->fillForm([
                'type_name' => 'Micro Minted',
                'status' => 'active',
                'minimum_weight' => '0.100',
                'maximum_weight' => '0.300',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $goldType = DB::table('gold_types')->where('type_name', 'Micro Minted')->first();

        $this->assertSame('Micro Minted', BuybackTransaction::goldTypeNameForWeight(0.3));
        $this->assertNull(BuybackTransaction::goldTypeNameForWeight(0.301));
        $this->assertSame(0.1, (float) $goldType->minimum_weight);
        $this->assertSame(0.3, (float) $goldType->maximum_weight);
    }

    public function test_admin_create_pages_hide_create_another_action(): void
    {
        $this->signIn();
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        foreach ([
            CreateGoldType::class,
            CreateChannel::class,
            CreatePartner::class,
            CreateDepartment::class,
            CreateAccessRole::class,
            CreateUser::class,
        ] as $pageClass) {
            $page = Livewire::test($pageClass);

            $this->assertFalse($page->instance()::canCreateAnother());
            $page->assertDontSee('Create &amp; create another', false);
        }
    }

    public function test_channel_creation_redirects_to_previous_page_or_resource_list(): void
    {
        $this->signIn();
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $previousUrl = ChannelResource::getUrl('index').'?status=inactive';

        Livewire::test(CreateChannel::class)
            ->set('previousUrl', $previousUrl)
            ->fillForm([
                'channel_name' => 'Created Channel With Previous URL',
                'status' => 'active',
            ])
            ->call('create')
            ->assertHasNoFormErrors()
            ->assertRedirect($previousUrl);

        $this->assertDatabaseHas('channels', [
            'channel_name' => 'Created Channel With Previous URL',
        ]);

        Livewire::test(CreateChannel::class)
            ->set('previousUrl', null)
            ->fillForm([
                'channel_name' => 'Created Channel With List Fallback',
                'status' => 'active',
            ])
            ->call('create')
            ->assertHasNoFormErrors()
            ->assertRedirect(ChannelResource::getUrl('index'));
    }

    public function test_gold_type_seeder_adds_the_three_supported_types_without_case_duplicates(): void
    {
        DB::table('gold_types')->insert([
            'type_name' => 'minted',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        app(GoldTypeSeeder::class)->run();

        $this->assertDatabaseCount('gold_types', 3);
        $this->assertDatabaseHas('gold_types', ['type_name' => 'minted']);
        $this->assertDatabaseHas('gold_types', [
            'type_name' => 'Micro Minted',
            'minimum_weight' => 0.1,
            'maximum_weight' => 0.25,
        ]);
        $this->assertDatabaseHas('gold_types', [
            'type_name' => 'Kilobar',
            'minimum_weight' => 125,
            'maximum_weight' => 1000,
        ]);
    }

    public function test_partner_resource_manages_mappings_statuses_and_prevents_duplicate_pairs(): void
    {
        $this->signIn();
        $operations = Department::query()->create([
            'department_name' => 'Partner Operations',
            'status' => 'active',
        ]);
        $retail = Department::query()->create([
            'department_name' => 'Channel Retail',
            'status' => 'active',
        ]);
        $channel = Channel::query()->create([
            'channel_name' => 'Managed Partner',
            'status' => 'active',
        ]);
        $secondChannel = Channel::query()->create([
            'channel_name' => 'Second Managed Partner',
            'status' => 'active',
        ]);
        $thirdChannel = Channel::query()->create([
            'channel_name' => 'Third Managed Partner',
            'status' => 'active',
        ]);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $this->get('/admin/partners')
            ->assertOk()
            ->assertSee('Partner');

        Livewire::test(CreatePartner::class)
            ->fillForm([
                'department_id' => $operations->department_id,
                'channel_ids' => [$channel->channel_id, $secondChannel->channel_id],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $operationsMapping = ChannelDepartment::query()
            ->where('department_id', $operations->department_id)
            ->where('channel_id', $channel->channel_id)
            ->firstOrFail();
        $secondOperationsMapping = ChannelDepartment::query()
            ->where('department_id', $operations->department_id)
            ->where('channel_id', $secondChannel->channel_id)
            ->firstOrFail();
        $operationsMappingId = $operationsMapping->getKey();
        $this->assertDatabaseHas('channel_department', [
            'channel_id' => $secondChannel->channel_id,
            'department_id' => $operations->department_id,
            'status' => 'active',
        ]);
        Livewire::test(ListPartners::class)
            ->assertCountTableRecords(1)
            ->assertCanSeeTableRecords([$operationsMapping])
            ->assertCanNotSeeTableRecords([$secondOperationsMapping])
            ->assertTableColumnExists('partners')
            ->assertTableColumnStateSet(
                'partners',
                ['Managed Partner · Aktif', 'Second Managed Partner · Aktif'],
                record: $operationsMapping,
            )
            ->assertTableActionDoesNotExist('view')
            ->assertTableActionDoesNotExist('updatePartnerStatus')
            ->assertTableActionExists('edit')
            ->assertTableActionExists('delete');
        $this->assertSame(
            ['department.department_name', 'partners'],
            array_keys(Livewire::test(ListPartners::class)->instance()->getTable()->getColumns()),
        );
        $partnerColumn = Livewire::test(ListPartners::class)->instance()->getTable()->getColumn('partners');
        $this->assertSame('success', $partnerColumn->getColor('Managed Partner · Aktif'));
        $this->assertSame('gray', $partnerColumn->getColor('Managed Partner · Nonaktif'));
        $this->assertDatabaseHas('channel_department', [
            'channel_id' => $channel->channel_id,
            'department_id' => $operations->department_id,
            'status' => 'active',
        ]);

        Livewire::test(CreatePartner::class)
            ->fillForm([
                'department_id' => $operations->department_id,
                'channel_ids' => [$channel->channel_id, $secondChannel->channel_id],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        Livewire::test(CreatePartner::class)
            ->fillForm([
                'department_id' => $retail->department_id,
                'channel_ids' => [$channel->channel_id],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        Livewire::test(ListPartners::class)
            ->searchTable('Second Managed Partner')
            ->assertCountTableRecords(1)
            ->assertCanSeeTableRecords([$operationsMapping]);

        Livewire::test(EditPartner::class, ['record' => $operationsMapping->getKey()])
            ->assertFormSet([
                'channel_ids' => [$channel->channel_id, $secondChannel->channel_id],
            ])
            ->fillForm([
                'channel_ids' => [$secondChannel->channel_id],
            ])
            ->call('save')
            ->assertHasNoFormErrors();
        $this->assertDatabaseHas('channel_department', [
            'id' => $operationsMappingId,
            'channel_id' => $channel->channel_id,
            'department_id' => $operations->department_id,
            'status' => 'inactive',
        ]);
        $updatedOperationsMapping = ChannelDepartment::query()->findOrFail($operationsMapping->getKey());
        Livewire::test(ListPartners::class)
            ->assertTableColumnStateSet(
                'partners',
                ['Managed Partner · Nonaktif', 'Second Managed Partner · Aktif'],
                record: $updatedOperationsMapping,
            );
        Livewire::test(ListPartners::class)
            ->filterTable('status', 'inactive')
            ->assertCountTableRecords(1)
            ->assertTableColumnStateSet(
                'partners',
                ['Managed Partner · Nonaktif'],
                record: $updatedOperationsMapping,
            );

        Livewire::test(EditPartner::class, ['record' => $operationsMapping->getKey()])
            ->assertFormSet([
                'channel_ids' => [$secondChannel->channel_id],
            ])
            ->assertDontSee('Partner nonaktif');

        Livewire::test(EditPartner::class, ['record' => $secondOperationsMapping->getKey()])
            ->fillForm([
                'department_id' => $operations->department_id,
                'channel_ids' => [$channel->channel_id, $thirdChannel->channel_id],
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('channel_department', [
            'channel_id' => $channel->channel_id,
            'department_id' => $operations->department_id,
            'status' => 'active',
        ]);
        $this->assertDatabaseHas('channel_department', [
            'channel_id' => $thirdChannel->channel_id,
            'department_id' => $operations->department_id,
            'status' => 'active',
        ]);
        $this->assertDatabaseHas('channel_department', [
            'channel_id' => $channel->channel_id,
            'department_id' => $retail->department_id,
            'status' => 'active',
        ]);
        $this->assertDatabaseHas('channel_department', [
            'channel_id' => $secondChannel->channel_id,
            'department_id' => $operations->department_id,
            'status' => 'inactive',
        ]);

        Livewire::test(EditPartner::class, ['record' => $operationsMapping->getKey()])
            ->fillForm(['channel_ids' => []])
            ->call('save')
            ->assertHasNoFormErrors();
        $this->assertDatabaseHas('channel_department', [
            'id' => $operationsMappingId,
            'channel_id' => $channel->channel_id,
            'department_id' => $operations->department_id,
            'status' => 'inactive',
        ]);
        $this->assertDatabaseHas('channel_department', [
            'channel_id' => $thirdChannel->channel_id,
            'department_id' => $operations->department_id,
            'status' => 'inactive',
        ]);
        $this->assertDatabaseHas('channel_department', [
            'channel_id' => $secondChannel->channel_id,
            'department_id' => $operations->department_id,
            'status' => 'inactive',
        ]);

        Livewire::test(ListPartners::class)
            ->callTableAction('delete', $operationsMapping);

        $this->assertDatabaseMissing('channel_department', [
            'department_id' => $operations->department_id,
        ]);
        $this->assertDatabaseHas('departments', [
            'department_id' => $operations->department_id,
        ]);

        $retailMapping = ChannelDepartment::query()
            ->where('department_id', $retail->department_id)
            ->firstOrFail();
        Livewire::test(EditPartner::class, ['record' => $retailMapping->getKey()])
            ->callAction(PageDeleteAction::class);

        $this->assertDatabaseMissing('channel_department', [
            'department_id' => $retail->department_id,
        ]);
        $this->assertDatabaseHas('departments', [
            'department_id' => $retail->department_id,
        ]);

        Livewire::test(CreatePartner::class)
            ->fillForm([
                'department_id' => $operations->department_id,
                'channel_ids' => [],
            ])
            ->call('create')
            ->assertHasFormErrors(['channel_ids' => 'required']);
    }

    public function test_partner_department_options_exclude_only_administrator_departments(): void
    {
        $this->signIn();
        $legacyAdministratorRole = Role::query()->firstOrCreate(
            ['role_name' => 'Administrator'],
            ['status' => 'active'],
        );
        $legacyAdministratorRole->update(['status' => 'active']);
        $operatorRole = Role::query()->create([
            'role_name' => 'Partner Test Operator',
            'status' => 'active',
        ]);
        $administratorAccessRole = AccessRole::findOrCreate('Administrator', 'web');
        $administratorAccessRole->update(['status' => 'active']);
        $operatorAccessRole = AccessRole::findOrCreate('Partner Test Operator', 'web');
        $operatorAccessRole->update(['status' => 'active']);

        $legacyAdminDepartment = Department::query()->create([
            'department_name' => 'Legacy Admin Department',
            'status' => 'active',
        ]);
        $accessAdminDepartment = Department::query()->create([
            'department_name' => 'Access Admin Department',
            'status' => 'active',
        ]);
        $mixedDepartment = Department::query()->create([
            'department_name' => 'Mixed Admin Department',
            'status' => 'active',
        ]);
        $operatorDepartment = Department::query()->create([
            'department_name' => 'Operator Department',
            'status' => 'active',
        ]);
        $emptyDepartment = Department::query()->create([
            'department_name' => 'Empty Department',
            'status' => 'active',
        ]);

        $createUserInDepartment = function (Department $department, Role $role, string $email): User {
            return User::query()->create([
                'department_id' => $department->department_id,
                'role_id' => $role->role_id,
                'full_name' => $email,
                'email' => $email,
                'password_hash' => 'test-password',
                'status' => 'active',
            ]);
        };

        $createUserInDepartment($legacyAdminDepartment, $legacyAdministratorRole, 'legacy-admin@example.test');
        $accessAdministrator = $createUserInDepartment($accessAdminDepartment, $operatorRole, 'access-admin@example.test');
        $accessAdministrator->syncRoles($administratorAccessRole);
        $createUserInDepartment($mixedDepartment, $legacyAdministratorRole, 'mixed-admin@example.test');
        $mixedOperator = $createUserInDepartment($mixedDepartment, $operatorRole, 'mixed-operator@example.test');
        $mixedOperator->syncRoles($operatorAccessRole);
        $operator = $createUserInDepartment($operatorDepartment, $operatorRole, 'operator@example.test');
        $operator->syncRoles($operatorAccessRole);

        $channel = Channel::query()->create([
            'channel_name' => 'Department Filter Partner',
            'status' => 'active',
        ]);
        $mapping = ChannelDepartment::query()->create([
            'channel_id' => $channel->channel_id,
            'department_id' => $operatorDepartment->department_id,
            'status' => 'active',
        ]);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $assertDepartmentOptions = function (Select $field) use (
            $legacyAdminDepartment,
            $accessAdminDepartment,
            $mixedDepartment,
            $operatorDepartment,
            $emptyDepartment,
        ): bool {
            $options = $field->getOptions();
            $mixedSearchResults = $field->getSearchResults($mixedDepartment->department_name);
            $adminSearchResults = $field->getSearchResults($legacyAdminDepartment->department_name);

            return ! array_key_exists($legacyAdminDepartment->department_id, $options)
                && ! array_key_exists($accessAdminDepartment->department_id, $options)
                && array_key_exists($mixedDepartment->department_id, $options)
                && array_key_exists($operatorDepartment->department_id, $options)
                && array_key_exists($emptyDepartment->department_id, $options)
                && in_array($mixedDepartment->department_name, array_values($mixedSearchResults), true)
                && $adminSearchResults === [];
        };

        Livewire::test(CreatePartner::class)
            ->assertFormFieldExists('department_id', $assertDepartmentOptions)
            ->fillForm([
                'department_id' => $legacyAdminDepartment->department_id,
                'channel_ids' => [$channel->channel_id],
            ])
            ->call('create')
            ->assertHasFormErrors(['department_id']);

        Livewire::test(EditPartner::class, ['record' => $mapping->getKey()])
            ->assertFormFieldExists('department_id', $assertDepartmentOptions)
            ->fillForm([
                'department_id' => $accessAdminDepartment->department_id,
                'channel_ids' => [$channel->channel_id],
            ])
            ->call('save')
            ->assertHasFormErrors(['department_id']);

        Livewire::test(CreatePartner::class)
            ->fillForm([
                'department_id' => $mixedDepartment->department_id,
                'channel_ids' => [$channel->channel_id],
            ])
            ->call('create')
            ->assertHasNoFormErrors();
    }

    public function test_reception_form_does_not_offer_channels_without_department_mapping(): void
    {
        $user = $this->signIn();

        Artisan::call('db:seed', [
            '--class' => ChannelSeeder::class,
            '--no-interaction' => true,
        ]);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        Livewire::test(ReceiveBuybackTransaction::class)
            ->fillForm(['department_id' => $user->department_id])
            ->assertSet('data.channel_id', null)
            ->assertSee('Belum ada channel aktif yang ditugaskan ke departemen ini.')
            ->assertDontSee('BSI')
            ->assertDontSee('E-commerce')
            ->assertDontSee('Mandiri');
    }

    public function test_admin_selects_department_and_only_active_mapped_channels_are_available(): void
    {
        $this->signIn();
        $operations = Department::query()->where('department_name', 'Operations')->firstOrFail();
        $retail = Department::query()->create([
            'department_name' => 'Reception Retail',
            'status' => 'active',
        ]);
        $now = now();
        $channelIds = [];

        foreach ([
            'Operations BSI' => 'active',
            'Operations Partner' => 'active',
            'Operations Inactive Mapping' => 'active',
            'Operations Inactive Channel' => 'inactive',
            'Retail Mandiri' => 'active',
        ] as $channelName => $status) {
            $channelIds[$channelName] = DB::table('channels')->insertGetId([
                'channel_name' => $channelName,
                'status' => $status,
                'created_at' => $now,
                'updated_at' => $now,
            ], 'channel_id');
        }

        $this->assignChannelToDepartment($channelIds['Operations BSI'], $operations->department_id);
        $this->assignChannelToDepartment($channelIds['Operations Partner'], $operations->department_id);
        $this->assignChannelToDepartment(
            $channelIds['Operations Inactive Mapping'],
            $operations->department_id,
            'inactive',
        );
        $this->assignChannelToDepartment($channelIds['Operations Inactive Channel'], $operations->department_id);
        $this->assignChannelToDepartment($channelIds['Retail Mandiri'], $retail->department_id);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        Livewire::test(ReceiveBuybackTransaction::class)
            ->assertFormFieldIsVisible('department_id')
            ->assertSet('data.department_id', null)
            ->assertSet('data.channel_id', null)
            ->fillForm(['department_id' => $operations->department_id])
            ->assertSet('data.channel_id', null)
            ->assertSee('Pilih channel yang ditugaskan untuk departemen ini.')
            ->fillForm(['channel_id' => $channelIds['Operations BSI']])
            ->fillForm(['department_id' => $retail->department_id])
            ->assertSet('data.channel_id', $channelIds['Retail Mandiri']);
    }

    public function test_regular_reception_user_uses_and_records_their_own_department(): void
    {
        $user = $this->signIn();
        $legacyRole = Role::query()->create([
            'role_name' => 'Buyback Receiver Test',
            'status' => 'active',
        ]);
        $accessRole = AccessRole::findOrCreate('Buyback Receiver Test', 'web');
        $accessRole->syncPermissions(['buyback.receive']);
        $user->update(['role_id' => $legacyRole->role_id]);
        $user->syncRoles($accessRole);
        $otherDepartment = Department::query()->create([
            'department_name' => 'Other Reception Department',
            'status' => 'active',
        ]);

        $now = now();
        $channelId = DB::table('channels')->insertGetId([
            'channel_name' => 'Own Department Channel',
            'status' => 'active',
            'created_at' => $now,
            'updated_at' => $now,
        ], 'channel_id');
        $this->assignChannelToDepartment($channelId, (int) $user->department_id);
        $goldTypeIds = $this->createSupportedReceptionGoldTypes();
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $response = Livewire::test(ReceiveBuybackTransaction::class)
            ->assertFormFieldIsHidden('department_id')
            ->assertSet('data.department_id', $user->department_id)
            ->assertSet('data.channel_id', $channelId)
            ->fillForm([
                'department_id' => $otherDepartment->department_id,
                'received_date' => '2026-10-19',
                'letter_number' => 'OWN-DEPARTMENT-001',
                'item_type_targets' => [[
                    'quantity' => 1,
                    'gold_type_id' => $goldTypeIds['minted'],
                ]],
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $response->assertRedirect();
        $this->assertDatabaseHas('buyback_transactions', [
            'letter_number' => 'OWN-DEPARTMENT-001',
            'channel_id' => $channelId,
            'department_id' => $user->department_id,
            'created_by' => $user->user_id,
        ]);
    }

    public function test_reception_form_rejects_inactive_department_assignments(): void
    {
        $this->signIn();
        $inactiveDepartment = Department::query()->create([
            'department_name' => 'Inactive Reception Department',
            'status' => 'inactive',
        ]);
        $now = now();
        $channelId = DB::table('channels')->insertGetId([
            'channel_name' => 'Inactive Department Channel',
            'status' => 'active',
            'created_at' => $now,
            'updated_at' => $now,
        ], 'channel_id');
        $this->assignChannelToDepartment($channelId, (int) $inactiveDepartment->department_id);
        $goldTypeIds = $this->createSupportedReceptionGoldTypes();
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        Livewire::test(ReceiveBuybackTransaction::class)
            ->fillForm([
                'department_id' => $inactiveDepartment->department_id,
                'channel_id' => $channelId,
                'received_date' => '2026-10-19',
                'letter_number' => 'INACTIVE-DEPARTMENT',
                'item_type_targets' => [[
                    'quantity' => 1,
                    'gold_type_id' => $goldTypeIds['minted'],
                ]],
            ])
            ->call('save')
            ->assertHasFormErrors(['department_id']);

        $this->assertDatabaseCount('buyback_transactions', 0);
    }

    public function test_reception_save_revalidates_channel_department_assignment(): void
    {
        $user = $this->signIn();
        $now = now();
        $channelId = DB::table('channels')->insertGetId([
            'channel_name' => 'Revalidated Channel',
            'status' => 'active',
            'created_at' => $now,
            'updated_at' => $now,
        ], 'channel_id');
        $this->assignChannelToDepartment($channelId, (int) $user->department_id);
        $goldTypeIds = $this->createSupportedReceptionGoldTypes();
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $form = Livewire::test(ReceiveBuybackTransaction::class)
            ->fillForm([
                'department_id' => $user->department_id,
                'channel_id' => $channelId,
                'received_date' => '2026-10-19',
                'letter_number' => 'STALE-CHANNEL-MAPPING',
                'item_type_targets' => [[
                    'quantity' => 1,
                    'gold_type_id' => $goldTypeIds['minted'],
                ]],
            ]);

        DB::table('channel_department')
            ->where('channel_id', $channelId)
            ->update(['status' => 'inactive']);

        $form->call('save')
            ->assertHasFormErrors(['channel_id']);

        $this->assertDatabaseCount('buyback_transactions', 0);
    }

    public function test_reception_form_saves_transaction_and_continues_to_verification(): void
    {
        $user = $this->signIn();

        $now = now();
        $channelId = DB::table('channels')->insertGetId([
            'channel_name' => 'BSI',
            'status' => 'active',
            'created_at' => $now,
            'updated_at' => $now,
        ], 'channel_id');
        $this->assignChannelToDepartment($channelId, (int) $user->department_id);
        $goldTypeId = DB::table('gold_types')->insertGetId([
            'type_name' => 'Minted',
            'status' => 'active',
            'created_at' => $now,
            'updated_at' => $now,
        ], 'gold_type_id');
        $supportedTypeIds = $this->createSupportedReceptionGoldTypes();
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $response = Livewire::test(ReceiveBuybackTransaction::class)
            ->fillForm([
                'department_id' => $user->department_id,
                'channel_id' => $channelId,
                'received_date' => '2026-10-19',
                'letter_number' => 'BSI/BB/1026/014',
                'item_type_targets' => [
                    ['quantity' => 8, 'gold_type_id' => $goldTypeId],
                    ['quantity' => 2, 'gold_type_id' => $supportedTypeIds['micro minted']],
                    ['quantity' => 1, 'gold_type_id' => $supportedTypeIds['kilobar']],
                ],
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $transactionId = DB::table('buyback_transactions')
            ->where('letter_number', 'BSI/BB/1026/014')
            ->value('transaction_id');

        $verificationUrl = VerifyBuyback::getUrl([
            'transaction' => $transactionId,
        ]);

        $response->assertRedirect($verificationUrl);
        $this->get($verificationUrl)
            ->assertOk()
            ->assertSee('Scan QR code emas')
            ->assertSee('Scan hanya untuk Micro Goldbar dan Small Goldbar.')
            ->assertSee('BSI/BB/1026/014')
            ->assertSee('Micro Goldbar')
            ->assertSee('Small Goldbar')
            ->assertSee('Goldbar')
            ->assertSee('11 barang');

        $this->assertDatabaseHas('buyback_transactions', [
            'transaction_number' => 'BB-20261019-00001',
            'channel_id' => $channelId,
            'department_id' => $user->department_id,
            'gold_type_id' => null,
            'created_by' => $user->user_id,
            'received_date' => '2026-10-19',
            'letter_number' => 'BSI/BB/1026/014',
            'expected_item_count' => 11,
            'transaction_status' => 'received',
        ]);
    }

    public function test_goldbar_only_reception_opens_inspection_page_directly(): void
    {
        $user = $this->signIn();
        $now = now();
        $channelId = DB::table('channels')->insertGetId([
            'channel_name' => 'BSI',
            'status' => 'active',
            'created_at' => $now,
            'updated_at' => $now,
        ], 'channel_id');
        $this->assignChannelToDepartment($channelId, (int) $user->department_id);
        $goldTypeIds = $this->createSupportedReceptionGoldTypes();
        app(InspectionChecklistSeeder::class)->run();
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $response = Livewire::test(ReceiveBuybackTransaction::class)
            ->fillForm([
                'department_id' => $user->department_id,
                'channel_id' => $channelId,
                'received_date' => '2026-10-28',
                'letter_number' => 'BSI/BB/GOLDBAR-ONLY',
                'item_type_targets' => [
                    ['quantity' => 1, 'gold_type_id' => $goldTypeIds['kilobar']],
                ],
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $transactionId = DB::table('buyback_transactions')
            ->where('letter_number', 'BSI/BB/GOLDBAR-ONLY')
            ->value('transaction_id');
        $inspectionUrl = InspectBuyback::getUrl(['transaction' => $transactionId]);

        $response->assertRedirect($inspectionUrl);
        $this->get($inspectionUrl)
            ->assertOk()
            ->assertSee('Pemeriksaan Emas')
            ->assertSee('Daftar barang Goldbar')
            ->assertSee('Periksa')
            ->assertDontSee('Scan QR code emas');

        Livewire::withQueryParams([
            'transaction' => $transactionId,
            'item' => 0,
        ])
            ->test(InspectBuyback::class)
            ->set('kilobarStatusFilter', 'pending')
            ->assertSee('0 dari 1 barang diperiksa')
            ->assertSee('qc-kilobar-row-0', false)
            ->assertSee('Belum diperiksa')
            ->assertDontSee('Tidak ada barang yang cocok dengan pencarian atau filter.')
            ->call('openKilobarInspection', 0)
            ->assertSet('creatingKilobarItem', true);
    }

    public function test_verification_page_shows_scanner_and_receipt_context(): void
    {
        $transactionId = $this->createScannerTransaction();

        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $this->get(VerifyBuyback::getUrl(['transaction' => $transactionId]))
            ->assertOk()
            ->assertSee('Scan QR code emas')
            ->assertSee('Contoh QR code')
            ->assertSee('Alat scanner USB/Bluetooth')
            ->assertSee('Siap menerima scan')
            ->assertSee('Kolom input hasil alat scanner QR')
            ->assertSee('Panduan identifikasi')
            ->assertSee('Scan hanya untuk Micro Goldbar dan Small Goldbar.')
            ->assertSee('QR atau barcode tidak terbaca? Cari kode produk Micro Goldbar atau Small Goldbar.')
            ->assertSee('Cari kode QR / barcode')
            ->assertSee('Siapkan QR code')
            ->assertSee('verifikasi QR code')
            ->assertSee('Pemeriksaan Emas')
            ->assertSee('Penyelesaian')
            ->assertSee('BSI/BB/SCAN-001');
    }

    public function test_scan_result_is_rendered_only_once_when_statuses_match(): void
    {
        $transactionId = $this->createScannerTransaction();
        $message = 'QR q.hrta-dev.com/SCAN-ONCE-001 diverifikasi — EmasKU';

        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $component = Livewire::withQueryParams(['transaction' => $transactionId])
            ->test(VerifyBuyback::class)
            ->set('scanStatus', $message)
            ->set('qresStatus', $message)
            ->set('barcodeWasRecognized', true)
            ->set('qresWasVerified', true);

        $this->assertSame(1, substr_count($component->html(), $message));
        $this->assertSame(1, substr_count($component->html(), 'class="buyback-scan-result is-success"'));
    }

    public function test_scanning_a_known_barcode_stays_on_verification_before_item_target(): void
    {
        [$transactionId, $barcode, $productId, $goldTypeId] = $this->createScannerTransaction(withProduct: true);
        DB::table('buyback_transactions')
            ->where('transaction_id', $transactionId)
            ->update(['expected_item_count' => 2, 'gold_type_id' => null]);
        DB::table('buyback_transaction_type_targets')->insert([
            'transaction_id' => $transactionId,
            'gold_type_id' => $goldTypeId,
            'quantity' => 2,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $component = Livewire::withQueryParams(['transaction' => $transactionId])
            ->test(VerifyBuyback::class)
            ->call('scanBarcode', $barcode);

        $itemId = (int) DB::table('buyback_items')
            ->where('transaction_id', $transactionId)
            ->value('item_id');

        $component
            ->assertNoRedirect()
            ->assertSet('scanStatus', "Barcode {$barcode} dikenali — Small Goldbar.")
            ->assertSet('barcodeWasRecognized', true)
            ->assertSee('1 dari 2 barang');

        $this->assertDatabaseHas('buyback_items', [
            'transaction_id' => $transactionId,
            'gold_product_id' => $productId,
            'gold_type_id' => $goldTypeId,
            'identification_method' => 'barcode',
            'identification_code' => $barcode,
            'production_code_snapshot' => 'PROD-SCAN-001',
            'ema_code_snapshot' => 'EMA-SCAN-001',
            'weight_snapshot' => '12.500',
            'authenticity_snapshot' => 'Minted',
            'item_status' => 'pending',
        ]);
        $this->assertDatabaseHas('buyback_transactions', [
            'transaction_id' => $transactionId,
            'expected_item_count' => 2,
            'transaction_status' => 'in_progress',
        ]);
    }

    public function test_hardware_scanner_mode_stays_on_scanner_before_target_and_qc_stays_on_inspection_page(): void
    {
        [$transactionId, $barcode] = $this->createScannerTransaction(withProduct: true);
        DB::table('buyback_transactions')
            ->where('transaction_id', $transactionId)
            ->update(['expected_item_count' => 2]);
        app(InspectionChecklistSeeder::class)->run();
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $verification = Livewire::withQueryParams(['transaction' => $transactionId])
            ->test(VerifyBuyback::class)
            ->call('scanBarcode', $barcode, 'hardware');

        $itemId = (int) DB::table('buyback_items')
            ->where('transaction_id', $transactionId)
            ->value('item_id');

        $verification
            ->assertNoRedirect()
            ->assertSet('scanMode', 'hardware')
            ->assertSee('Barang berhasil dipindai')
            ->assertSee($barcode)
            ->assertSee('Menunggu QC')
            ->assertDontSee('Periksa QC');

        $weightChecklistId = $this->checklistId(
            (int) DB::table('buyback_items')->where('item_id', $itemId)->value('gold_type_id'),
            'Berat Emas',
        );
        $bullionChecklistId = $this->checklistId(
            (int) DB::table('buyback_items')->where('item_id', $itemId)->value('gold_type_id'),
            'BullionProtect',
        );

        $inspection = Livewire::withQueryParams([
            'transaction' => $transactionId,
            'item' => $itemId,
            'scan_mode' => 'hardware',
        ])
            ->test(InspectBuyback::class)
            ->assertDontSee('Kembali')
            ->assertSeeInOrder([
                'Informasi penerimaan',
                'Verifikasi BuyBack',
                'Pemeriksaan Emas',
                'Penyelesaian',
            ])
            ->assertSee('Daftar barang Micro Goldbar/Small Goldbar')
            ->set("checklistValues.{$bullionChecklistId}", 'present')
            ->set("checklistValues.{$weightChecklistId}", '12.500')
            ->set("weightConditions.{$weightChecklistId}", 'matching')
            ->call('saveInspection')
            ->assertHasNoErrors();

        $confirmedScore = $inspection->instance()->recommendationScore();
        $inspection
            ->call('saveInspection', 'approved', $confirmedScore)
            ->assertNoRedirect()
            ->assertDispatched('close-modal');

        $this->assertDatabaseHas('inspections', [
            'item_id' => $itemId,
            'result_status' => 'approved',
        ]);
    }

    public function test_hardware_scanner_mode_redirects_to_qc_when_item_target_is_reached(): void
    {
        [$transactionId, $barcode] = $this->createScannerTransaction(withProduct: true);
        DB::table('buyback_transactions')
            ->where('transaction_id', $transactionId)
            ->update(['expected_item_count' => 1]);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $verification = Livewire::withQueryParams(['transaction' => $transactionId])
            ->test(VerifyBuyback::class)
            ->call('scanBarcode', $barcode, 'hardware');

        $itemId = (int) DB::table('buyback_items')
            ->where('transaction_id', $transactionId)
            ->value('item_id');

        $verification
            ->assertRedirect(InspectBuyback::getUrl([
                'transaction' => $transactionId,
                'item' => $itemId,
                'scan_mode' => 'hardware',
            ]))
            ->assertSet('verifiedGoldInfo.source_type', 'usb')
            ->assertSet('scanMode', 'hardware');
    }

    public function test_scanning_a_barcode_after_expected_item_count_is_rejected(): void
    {
        [$transactionId, $barcode, , $goldTypeId] = $this->createScannerTransaction(withProduct: true);
        DB::table('buyback_transactions')
            ->where('transaction_id', $transactionId)
            ->update(['expected_item_count' => 1]);
        DB::table('buyback_items')->insert([
            'transaction_id' => $transactionId,
            'gold_type_id' => $goldTypeId,
            'identification_method' => 'barcode',
            'identification_code' => 'ALREADY-SCANNED-001',
            'item_status' => 'pending',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $this->get(VerifyBuyback::getUrl(['transaction' => $transactionId]))
            ->assertOk()
            ->assertSee('Belum ditentukan');

        Livewire::withQueryParams(['transaction' => $transactionId])
            ->test(VerifyBuyback::class)
            ->call('scanBarcode', $barcode)
            ->assertSet('barcodeWasRecognized', false)
            ->assertSet('scanStatus', 'Jumlah barang yang dipindai sudah mencapai target transaksi.');

        $this->assertDatabaseCount('buyback_items', 1);
    }

    public function test_goldbar_only_completion_marks_transaction_as_ready_for_completion(): void
    {
        $user = $this->signIn();
        [$transactionId] = $this->createScannerTransaction();
        $kilobarTypeId = DB::table('gold_types')->insertGetId([
            'type_name' => 'Kilobar',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ], 'gold_type_id');
        DB::table('buyback_transactions')
            ->where('transaction_id', $transactionId)
            ->update(['expected_item_count' => 1]);
        $itemId = DB::table('buyback_items')->insertGetId([
            'transaction_id' => $transactionId,
            'gold_type_id' => $kilobarTypeId,
            'identification_method' => 'manual',
            'identification_code' => 'GOLDBAR-STATUS-001',
            'item_status' => 'approved',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('inspections')->insert([
            'item_id' => $itemId,
            'inspected_by' => $user->user_id,
            'result_status' => 'approved',
            'inspected_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $this->get(CompleteBuyback::getUrl(['transaction' => $transactionId]))
            ->assertOk()
            ->assertSee('Sedang Diproses')
            ->assertSee('buyback-completion-badge is-primary', false);

        $this->assertDatabaseHas('buyback_transactions', [
            'transaction_id' => $transactionId,
            'transaction_status' => 'in_inspection',
        ]);

        Livewire::withQueryParams(['transaction' => $transactionId])
            ->test(CompleteBuyback::class)
            ->call('completeTransaction');

        $this->get(CompleteBuyback::getUrl(['transaction' => $transactionId]))
            ->assertOk()
            ->assertSee('Selesai')
            ->assertSee('buyback-completion-badge is-success', false);

        $this->assertDatabaseHas('buyback_transactions', [
            'transaction_id' => $transactionId,
            'transaction_status' => 'completed',
        ]);
    }

    public function test_completion_requires_approved_inspection_for_every_scanned_item(): void
    {
        $user = $this->signIn();
        [$transactionId, , , $goldTypeId] = $this->createScannerTransaction(withProduct: true);
        $kilobarTypeId = DB::table('gold_types')->insertGetId([
            'type_name' => 'Kilobar',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ], 'gold_type_id');
        DB::table('buyback_transactions')
            ->where('transaction_id', $transactionId)
            ->update(['expected_item_count' => 11]);
        $now = now();
        $firstItemId = DB::table('buyback_items')->insertGetId([
            'transaction_id' => $transactionId,
            'gold_type_id' => $goldTypeId,
            'identification_method' => 'barcode',
            'identification_code' => 'COMPLETE-FIRST-ITEM',
            'weight_snapshot' => '3.000',
            'item_status' => 'pending',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $secondItemId = DB::table('buyback_items')->insertGetId([
            'transaction_id' => $transactionId,
            'gold_type_id' => $goldTypeId,
            'identification_method' => 'qr_link',
            'identification_code' => 'COMPLETE-SECOND-ITEM',
            'weight_snapshot' => '0.250',
            'item_status' => 'pending',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $kilobarItemId = DB::table('buyback_items')->insertGetId([
            'transaction_id' => $transactionId,
            'gold_type_id' => $kilobarTypeId,
            'identification_method' => 'manual',
            'identification_code' => 'KILOBAR-INTERNAL-ITEM',
            'ema_code_snapshot' => 'EMA-123456',
            'item_status' => 'pending',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        app(InspectionChecklistSeeder::class)->run();
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $this->get(CompleteBuyback::getUrl(['transaction' => $transactionId]))
            ->assertNotFound();

        DB::table('inspections')->insert([
            [
                'item_id' => $firstItemId,
                'inspected_by' => $user->user_id,
                'result_status' => 'rejected',
                'inspected_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'item_id' => $secondItemId,
                'inspected_by' => $user->user_id,
                'result_status' => 'approved',
                'inspected_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'item_id' => $kilobarItemId,
                'inspected_by' => $user->user_id,
                'result_status' => 'approved',
                'inspected_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);
        DB::table('inspection_details')->insert([
            'inspection_id' => DB::table('inspections')->where('item_id', $kilobarItemId)->value('inspection_id'),
            'checklist_id' => $this->checklistId($kilobarTypeId, 'Berat Emas'),
            'checklist_name_snapshot' => 'Berat Emas',
            'result' => 'measured',
            'manual_value' => '1.250',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->get(CompleteBuyback::getUrl(['transaction' => $transactionId]))
            ->assertNotFound();

        $itemIds = [$firstItemId, $secondItemId, $kilobarItemId];
        for ($index = 1; $index <= 8; $index++) {
            $itemId = DB::table('buyback_items')->insertGetId([
                'transaction_id' => $transactionId,
                'gold_type_id' => $goldTypeId,
                'identification_method' => 'barcode',
                'identification_code' => 'COMPLETE-EXTRA-ITEM-'.$index,
                'weight_snapshot' => '2.000',
                'item_status' => 'pending',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $itemIds[] = $itemId;

            DB::table('inspections')->insert([
                'item_id' => $itemId,
                'inspected_by' => $user->user_id,
                'result_status' => 'approved',
                'inspected_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        DB::table('inspections')
            ->where('item_id', $firstItemId)
            ->update(['result_status' => 'approved']);
        DB::table('buyback_items')
            ->whereIn('item_id', $itemIds)
            ->update(['item_status' => 'approved']);

        $this->get(CompleteBuyback::getUrl(['transaction' => $transactionId]))
            ->assertOk()
            ->assertDontSee('<option value="pending">Belum diperiksa</option>', false)
            ->assertSee('COMPLETE-FIRST-ITEM')
            ->assertSee('COMPLETE-SECOND-ITEM')
            ->assertSeeInOrder([
                'EMA-123456',
                'Goldbar',
                '1,25 g',
                '1,25 g',
            ])
            ->assertDontSee('1,250 g')
            ->assertSee('Jumlah total per jenis emas')
            ->assertSeeInOrder([
                'Micro Goldbar', '1', '0,25 g',
                'Small Goldbar', '9', '19 g',
                'Goldbar', '1', '1,25 g',
                '<th>Total keseluruhan</th>',
                '<th>11</th>',
                '<th>20,5 g</th>',
            ], false)
            ->assertSee('<td>Small Goldbar</td>', false)
            ->assertDontSee('Kadar')
            ->assertSee('is-scrollable', false)
            ->assertSee('buyback-completion-items-card', false)
            ->assertSee('buyback-completion-totals', false)
            ->assertSee('Sedang Diproses')
            ->assertSee('buyback-completion-badge is-primary', false)
            ->assertDontSee('KILOBAR-INTERNAL-ITEM')
            ->assertSee('Kembali ke transaksi buyback')
            ->assertSee('href="'.url('/admin/buyback-transactions').'"', false)
            ->assertDontSee('Kembali ke verifikasi')
            ->assertSee('Selesaikan transaksi');

        Livewire::withQueryParams(['transaction' => $transactionId])
            ->test(CompleteBuyback::class)
            ->set('itemSearch', 'EMA-123456')
            ->assertSee('EMA-123456')
            ->assertDontSee('COMPLETE-FIRST-ITEM')
            ->assertSeeInOrder(['Micro Goldbar', '1', 'Small Goldbar', '9', 'Goldbar', '1'])
            ->set('itemSearch', '')
            ->set('statusFilter', 'rejected')
            ->assertSee('Tidak ada barang yang cocok dengan pencarian atau filter.')
            ->set('statusFilter', 'approved')
            ->assertSee('COMPLETE-FIRST-ITEM')
            ->assertDontSee('<span class="qc-status is-pending">', false);

        Livewire::withQueryParams(['transaction' => $transactionId])
            ->test(CompleteBuyback::class)
            ->call('completeTransaction');

        $this->assertDatabaseHas('buyback_transactions', [
            'transaction_id' => $transactionId,
            'transaction_status' => 'completed',
        ]);
    }

    public function test_completion_page_stays_unavailable_until_every_expected_item_is_scanned(): void
    {
        [$transactionId, , , $goldTypeId] = $this->createScannerTransaction(withProduct: true);
        DB::table('buyback_transactions')
            ->where('transaction_id', $transactionId)
            ->update(['expected_item_count' => 2]);
        DB::table('buyback_items')->insert([
            'transaction_id' => $transactionId,
            'gold_type_id' => $goldTypeId,
            'identification_method' => 'barcode',
            'identification_code' => 'INCOMPLETE-ITEM',
            'item_status' => 'pending',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $this->get(CompleteBuyback::getUrl(['transaction' => $transactionId]))
            ->assertNotFound();
    }

    public function test_inspection_page_is_registered_for_a_scanned_item(): void
    {
        [$transactionId, , , $goldTypeId] = $this->createScannerTransaction(withProduct: true);
        $this->travelTo(now()->setDate(2026, 10, 21)->setTime(8, 43));
        $itemId = DB::table('buyback_items')->insertGetId([
            'transaction_id' => $transactionId,
            'gold_type_id' => $goldTypeId,
            'identification_method' => 'qr_link',
            'identification_code' => 'QC-PAGE-ITEM',
            'item_status' => 'pending',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        app(InspectionChecklistSeeder::class)->run();
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $this->get(InspectBuyback::getUrl([
            'transaction' => $transactionId,
            'item' => $itemId,
        ]))
            ->assertOk()
            ->assertSee('Daftar barang')
            ->assertDontSee('Data emas')
            ->assertSee('id="qc-inspection-modal"', false)
            ->assertSee('QC Pemeriksaan Emas')
            ->assertSee('Penilaian Pemeriksaan')
            ->assertSee('Hasil Pemeriksaan')
            ->assertSee('Keterangan Skala Penilaian (per Item)')
            ->assertDontSee('Ringkasan checklist QC')
            ->assertDontSee('type="radio"', false)
            ->assertSee('openInspection(');
        $this->get(InspectBuyback::getUrl([
            'transaction' => $transactionId,
            'item' => $itemId,
        ]))->assertDontSee('Scan Barang Lain');

        $inspection = Livewire::withQueryParams([
            'transaction' => $transactionId,
            'item' => $itemId,
        ])
            ->test(InspectBuyback::class)
            ->call('openInspection', $itemId)
            ->assertSet('itemId', $itemId)
            ->assertDispatched('open-modal');

        $this->get('/admin/inspections')->assertNotFound();
    }

    public function test_inspection_modal_does_not_render_total_weight_as_a_percentage(): void
    {
        [$transactionId, , , $goldTypeId] = $this->createScannerTransaction(withProduct: true);
        $itemId = DB::table('buyback_items')->insertGetId([
            'transaction_id' => $transactionId,
            'gold_type_id' => $goldTypeId,
            'identification_method' => 'barcode',
            'identification_code' => 'QC-WEIGHT-FOOTER',
            'item_status' => 'pending',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $this->get(InspectBuyback::getUrl([
            'transaction' => $transactionId,
            'item' => $itemId,
        ]))
            ->assertOk()
            ->assertSee('qc-modal-footer', false)
            ->assertSee('Simpan Hasil Pemeriksaan')
            ->assertDontSee('Total bobot hasil QC')
            ->assertDontSee('qc-modal-total-weight', false);
    }

    public function test_inspection_progress_keeps_completion_inactive_after_all_items_are_inspected(): void
    {
        [$transactionId, , , $goldTypeId] = $this->createScannerTransaction(withProduct: true);
        DB::table('buyback_transactions')
            ->where('transaction_id', $transactionId)
            ->update(['expected_item_count' => 1]);
        $itemId = DB::table('buyback_items')->insertGetId([
            'transaction_id' => $transactionId,
            'gold_type_id' => $goldTypeId,
            'identification_method' => 'barcode',
            'identification_code' => 'QC-PROGRESS-ITEM',
            'item_status' => 'approved',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('inspections')->insert([
            'item_id' => $itemId,
            'inspected_by' => auth()->id(),
            'result_status' => 'approved',
            'inspected_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $this->get(InspectBuyback::getUrl([
            'transaction' => $transactionId,
            'item' => $itemId,
        ]))
            ->assertOk()
            ->assertSeeInOrder([
                'class="receipt-progress-step is-active"',
                '>3</span>',
                '<strong>Pemeriksaan Emas</strong>',
                'class="receipt-progress-step">',
                '>4</span>',
                '<strong>Penyelesaian</strong>',
                '<small>Menunggu</small>',
            ], false);
    }

    public function test_inspection_page_lists_minted_and_kilobar_items_in_separate_tables(): void
    {
        [$transactionId, , , $mintedTypeId] = $this->createScannerTransaction(withProduct: true);
        DB::table('buyback_transactions')
            ->where('transaction_id', $transactionId)
            ->update(['expected_item_count' => 7]);
        $microMintedTypeId = DB::table('gold_types')->insertGetId([
            'type_name' => 'Micro Minted',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ], 'gold_type_id');
        $kilobarTypeId = DB::table('gold_types')->insertGetId([
            'type_name' => 'Kilobar',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ], 'gold_type_id');
        DB::table('buyback_transaction_type_targets')->insert([
            [
                'transaction_id' => $transactionId,
                'gold_type_id' => $mintedTypeId,
                'quantity' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'transaction_id' => $transactionId,
                'gold_type_id' => $microMintedTypeId,
                'quantity' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'transaction_id' => $transactionId,
                'gold_type_id' => $kilobarTypeId,
                'quantity' => 5,
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);
        $mintedItemId = DB::table('buyback_items')->insertGetId([
            'transaction_id' => $transactionId,
            'gold_type_id' => $mintedTypeId,
            'identification_method' => 'barcode',
            'identification_code' => 'MINTED-TABLE-ITEM',
            'production_code_snapshot' => 'MINTED-TABLE-ITEM',
            'weight_snapshot' => '5.000',
            'item_status' => 'pending',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $microMintedItemId = DB::table('buyback_items')->insertGetId([
            'transaction_id' => $transactionId,
            'gold_type_id' => $microMintedTypeId,
            'identification_method' => 'barcode',
            'identification_code' => 'MICRO-MINTED-TABLE-ITEM',
            'production_code_snapshot' => 'MICRO-MINTED-TABLE-ITEM',
            'weight_snapshot' => '0.250',
            'item_status' => 'pending',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $kilobarItemId = DB::table('buyback_items')->insertGetId([
            'transaction_id' => $transactionId,
            'gold_type_id' => $kilobarTypeId,
            'identification_method' => 'manual',
            'identification_code' => 'KILOBAR-TABLE-ITEM',
            'ema_code_snapshot' => 'EMA-KILOBAR-TABLE',
            'item_status' => 'approved',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $pendingKilobarItemId = DB::table('buyback_items')->insertGetId([
            'transaction_id' => $transactionId,
            'gold_type_id' => $kilobarTypeId,
            'identification_method' => 'manual',
            'identification_code' => 'KILOBAR-PENDING-TABLE-ITEM',
            'ema_code_snapshot' => 'EMA-KILOBAR-PENDING',
            'item_status' => 'pending',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        app(InspectionChecklistSeeder::class)->run();
        DB::table('inspections')->insert([
            'item_id' => $pendingKilobarItemId,
            'inspected_by' => auth()->user()->user_id,
            'result_status' => 'pending',
            'inspected_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $inspectionId = DB::table('inspections')->insertGetId([
            'item_id' => $kilobarItemId,
            'inspected_by' => auth()->user()->user_id,
            'result_status' => 'approved',
            'inspected_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ], 'inspection_id');
        DB::table('inspections')->insert([
            'item_id' => $mintedItemId,
            'inspected_by' => auth()->user()->user_id,
            'result_status' => 'rejected',
            'inspected_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('inspection_details')->insert([
            'inspection_id' => $inspectionId,
            'checklist_id' => $this->checklistId($kilobarTypeId, 'BullionProtect'),
            'checklist_name_snapshot' => 'BullionProtect',
            'result' => 'pass',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('inspection_details')->insert([
            'inspection_id' => $inspectionId,
            'checklist_id' => $this->checklistId($kilobarTypeId, 'Berat Emas'),
            'checklist_name_snapshot' => 'Berat Emas',
            'result' => 'measured',
            'manual_value' => '0.250',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        Livewire::withQueryParams([
            'transaction' => $transactionId,
            'item' => $kilobarItemId,
        ])
            ->test(InspectBuyback::class)
            ->assertSee('qc-kilobar-row-4', false)
            ->assertDontSee('barang lagi perlu dipindai')
            ->assertSee('Cari barang Micro Goldbar/Small Goldbar')
            ->assertSee('Cari barang Goldbar')
            ->assertSeeInOrder([
                'Daftar barang Micro Goldbar/Small Goldbar',
                'MICRO-MINTED-TABLE-ITEM',
                'MINTED-TABLE-ITEM',
                'Daftar barang Goldbar',
                'No',
                'Kode EMA',
                'BullionProtect',
                'Berat',
                'Status',
                'Pemeriksa',
                'Waktu',
                'Aksi',
                'EMA-KILOBAR-TABLE',
                'Ada',
                '0,25 gram',
                'Lolos',
                'Panel Test User',
                'Ubah',
            ])
            ->assertSee('0,25 g')
            ->assertSeeInOrder([
                '<td>MICRO-MINTED-TABLE-ITEM</td>',
                'Belum diperiksa',
                'Periksa',
                '<td>MINTED-TABLE-ITEM</td>',
                'Ditolak',
                'Ubah',
                '<td>EMA-KILOBAR-TABLE</td>',
                'Lolos',
                'Ubah',
            ], false);

        Livewire::withQueryParams([
            'transaction' => $transactionId,
            'item' => $kilobarItemId,
        ])
            ->test(InspectBuyback::class)
            ->assertSeeInOrder([
                '<td>03</td>',
                '<td>EMA-KILOBAR-TABLE</td>',
            ], false);

        $inspectionPage = Livewire::withQueryParams([
            'transaction' => $transactionId,
            'item' => $kilobarItemId,
        ])
            ->test(InspectBuyback::class);
        $mintedFilterMarkup = [];
        $kilobarFilterMarkup = [];

        $this->assertSame(
            1,
            preg_match(
                '/<select[^>]*wire:model\.live="mintedStatusFilter"[^>]*>(.*?)<\/select>/s',
                $inspectionPage->html(),
                $mintedFilterMarkup,
            ),
        );
        $this->assertStringContainsString('<option value="all">Semua status</option>', $mintedFilterMarkup[1]);
        $this->assertStringContainsString('<option value="approved">Lolos</option>', $mintedFilterMarkup[1]);
        $this->assertStringContainsString('<option value="rejected">Ditolak</option>', $mintedFilterMarkup[1]);
        $this->assertStringContainsString('<option value="pending">Belum diperiksa</option>', $mintedFilterMarkup[1]);
        $this->assertSame(
            1,
            preg_match(
                '/<select[^>]*wire:model\.live="kilobarStatusFilter"[^>]*>(.*?)<\/select>/s',
                $inspectionPage->html(),
                $kilobarFilterMarkup,
            ),
        );
        $this->assertStringContainsString('<option value="pending">Belum diperiksa</option>', $kilobarFilterMarkup[1]);

        $inspectionPage
            ->set('mintedSearch', 'MICRO-MINTED-TABLE-ITEM')
            ->assertSee('qc-item-'.$microMintedItemId, false)
            ->assertDontSee('qc-item-'.$mintedItemId, false)
            ->assertSee('EMA-KILOBAR-TABLE')
            ->set('kilobarSearch', 'EMA-KILOBAR-TABLE')
            ->assertSee('qc-kilobar-row-0', false)
            ->assertDontSee('qc-kilobar-row-1', false)
            ->assertSee('qc-item-'.$microMintedItemId, false)
            ->set('kilobarSearch', 'no-matching-item')
            ->assertSee('Tidak ada barang yang cocok dengan pencarian atau filter.')
            ->set('kilobarSearch', '')
            ->set('kilobarStatusFilter', 'rejected')
            ->assertSee('Tidak ada barang yang cocok dengan pencarian atau filter.')
            ->set('kilobarStatusFilter', 'approved')
            ->assertSee('EMA-KILOBAR-TABLE')
            ->set('kilobarStatusFilter', 'pending')
            ->assertSee('EMA-KILOBAR-PENDING')
            ->assertDontSee('EMA-KILOBAR-TABLE')
            ->set('mintedSearch', '')
            ->set('mintedStatusFilter', 'rejected')
            ->assertSee('qc-item-'.$mintedItemId, false)
            ->assertDontSee('qc-item-'.$microMintedItemId, false)
            ->set('mintedStatusFilter', 'approved')
            ->assertSee('Tidak ada barang yang cocok dengan pencarian atau filter.')
            ->set('mintedSearch', '')
            ->set('mintedStatusFilter', 'pending')
            ->assertSet('mintedStatusFilter', 'pending')
            ->assertSee('qc-item-'.$microMintedItemId, false)
            ->assertDontSee('qc-item-'.$mintedItemId, false)
            ->set('mintedSearch', 'MINTED-TABLE-ITEM')
            ->assertSee('qc-item-'.$microMintedItemId, false)
            ->assertDontSee('qc-item-'.$mintedItemId, false)
            ->set('mintedSearch', 'no-matching-item')
            ->assertSee('Tidak ada barang yang cocok dengan pencarian atau filter.')
            ->set('mintedSearch', '')
            ->assertSee('qc-item-'.$microMintedItemId, false);
    }

    public function test_kilobar_action_opens_checklist_modal_and_creates_manual_item(): void
    {
        [$transactionId, , , $mintedTypeId] = $this->createScannerTransaction(withProduct: true);
        DB::table('buyback_transactions')
            ->where('transaction_id', $transactionId)
            ->update(['expected_item_count' => 2]);
        $kilobarTypeId = DB::table('gold_types')->insertGetId([
            'type_name' => 'Kilobar',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ], 'gold_type_id');
        DB::table('buyback_transaction_type_targets')->insert([
            [
                'transaction_id' => $transactionId,
                'gold_type_id' => $mintedTypeId,
                'quantity' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'transaction_id' => $transactionId,
                'gold_type_id' => $kilobarTypeId,
                'quantity' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);
        $mintedItemId = DB::table('buyback_items')->insertGetId([
            'transaction_id' => $transactionId,
            'gold_type_id' => $mintedTypeId,
            'identification_method' => 'barcode',
            'identification_code' => 'MINTED-OPEN-KILOBAR',
            'item_status' => 'pending',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        app(InspectionChecklistSeeder::class)->run();
        $bullionChecklistId = $this->checklistId($kilobarTypeId, 'BullionProtect');
        $weightChecklistId = $this->checklistId($kilobarTypeId, 'Berat Emas');
        $emaChecklistId = DB::table('inspection_checklists')->insertGetId([
            'gold_type_id' => $kilobarTypeId,
            'checklist_name' => 'Kode EMA',
            'input_type' => 'checkbox',
            'is_required' => true,
            'display_order' => 30,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ], 'checklist_id');
        $sealChecklistId = DB::table('inspection_checklists')->insertGetId([
            'gold_type_id' => $kilobarTypeId,
            'checklist_name' => 'Kondisi segel',
            'input_type' => 'checkbox',
            'is_required' => false,
            'display_order' => 40,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ], 'checklist_id');
        DB::table('inspection_checklists')
            ->where('checklist_id', $sealChecklistId)
            ->update([
                'input_type' => 'select',
                'response_options' => json_encode([
                    ['label' => 'ada dan kondisi baik', 'result' => 'pass', 'requires_note' => false, 'note_label' => null],
                    ['label' => 'tidak ada', 'result' => 'fail', 'requires_note' => true, 'note_label' => 'Alasan tidak ada'],
                    ['label' => 'ada, tetapi rusak', 'result' => 'fail', 'requires_note' => true, 'note_label' => 'Alasan kerusakan'],
                ]),
            ]);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $inspectionPage = Livewire::withQueryParams([
            'transaction' => $transactionId,
            'item' => $mintedItemId,
        ])
            ->test(InspectBuyback::class);

        $inspectionPage
            ->call('openKilobarInspection', 0)
            ->assertSet('creatingKilobarItem', true)
            ->assertSet('kilobarTypeId', $kilobarTypeId)
            ->assertDispatched('open-modal')
            ->assertSee('Penilaian Pemeriksaan')
            ->assertSee('Hasil Pemeriksaan')
            ->assertSee('Keterangan Skala Penilaian (per Item)')
            ->assertSee('Berat Standar')
            ->assertSee('Input oleh QC (berat acuan produk)')
            ->assertSee('Berat Aktual')
            ->assertSee('Input oleh QC (hasil timbangan)')
            ->assertDontSee('Item Kilobar belum memiliki berat standar per barang.')
            ->assertDontSee('qc-matrix-table', false);

        $inspectionPage
            ->assertSee('Selisih berat:')
            ->assertDontSee('Berat Emas (g)')
            ->assertDontSee('Input Berat Emas')
            ->assertSee('type="checkbox"', false)
            ->assertDontSee('Alasan muncul saat dicentang')
            ->assertDontSee('Keputusan akhir petugas')
            ->assertDontSee('Bobot rekomendasi: belum diatur')
            ->assertDontSee('type="radio"', false)
            ->assertDontSee('name="qc-checklist-'.$weightChecklistId.'"', false)
            ->assertDontSee('qc-modal-checklist-'.$emaChecklistId, false)
            ->assertSee('Kondisi segel')
            ->assertDontSee('Alasan kerusakan')
            ->set('manualEmaCode', '12345')
            ->call('setChecklistValue', $bullionChecklistId, 'present')
            ->assertDontSee('Alasan kerusakan')
            ->call('setChecklistValue', $bullionChecklistId, 'missing')
            ->assertSet("checklistValues.{$bullionChecklistId}", 'missing')
            ->assertDontSee('Alasan kerusakan')
            ->set("checklistNotes.{$bullionChecklistId}", 'Catatan sementara')
            ->call('setChecklistValue', $bullionChecklistId, 'present')
            ->assertSet("checklistNotes.{$bullionChecklistId}", '')
            ->assertDontSee('Alasan kerusakan')
            ->call('setChecklistValue', $bullionChecklistId, '')
            ->assertSet("checklistValues.{$bullionChecklistId}", '')
            ->call('setChecklistValue', $bullionChecklistId, 'present')
            ->call('setChecklistValue', $bullionChecklistId, 'damaged')
            ->assertDontSee('Alasan kerusakan')
            ->set("standardWeightValues.{$weightChecklistId}", '1.000')
            ->set("checklistValues.{$weightChecklistId}", '1.000')
            ->assertSet("scaleValues.{$weightChecklistId}", 1)
            ->set('qcNotes', 'Kemasan BullionProtect rusak.')
            ->call('saveInspection')
            ->assertHasNoErrors();

        $confirmedScore = $inspectionPage->instance()->recommendationScore();
        $inspectionPage
            ->call('saveInspection', 'rejected', $confirmedScore)
            ->assertHasNoErrors()
            ->assertSet('creatingKilobarItem', false)
            ->assertDispatched('close-modal')
            ->assertSee('EMA-12345')
            ->assertSee('Ada, tetapi rusak');

        $kilobarItemId = (int) DB::table('buyback_items')
            ->where('transaction_id', $transactionId)
            ->where('ema_code_snapshot', 'EMA-12345')
            ->value('item_id');
        $this->assertDatabaseHas('buyback_items', [
            'transaction_id' => $transactionId,
            'gold_type_id' => $kilobarTypeId,
            'ema_code_snapshot' => 'EMA-12345',
            'item_status' => 'rejected',
            'weight_snapshot' => null,
        ]);
        $this->assertDatabaseHas('inspection_details', [
            'checklist_name_snapshot' => 'Berat Emas',
            'standard_weight_snapshot' => '1.000',
            'weight_difference_snapshot' => '0.000',
            'tolerance_minimum_snapshot' => '0.000',
            'tolerance_maximum_snapshot' => '1.000',
        ]);
        $this->assertDatabaseHas('inspection_details', [
            'checklist_name_snapshot' => 'BullionProtect',
            'result' => 'fail',
            'notes' => null,
        ]);
        $this->assertDatabaseHas('inspections', [
            'item_id' => $kilobarItemId,
            'qc_notes' => 'Kemasan BullionProtect rusak.',
        ]);
        $this->assertDatabaseHas('inspection_details', [
            'checklist_name_snapshot' => 'Berat Emas',
            'result' => 'pass',
            'manual_value' => '1.000',
        ]);

        $inspection = Livewire::withQueryParams([
            'transaction' => $transactionId,
            'item' => $mintedItemId,
        ])
            ->test(InspectBuyback::class)
            ->call('openInspection', $kilobarItemId)
            ->assertSet("scaleValues.{$bullionChecklistId}", 2)
            ->assertSet("checklistNotes.{$bullionChecklistId}", '')
            ->assertSee('Ada, tetapi rusak')
            ->assertDontSee('Kemasan BullionProtect rusak')
            ->call('setChecklistValue', $bullionChecklistId, 'missing')
            ->assertDontSee('Alasan tidak ada')
            ->set('qcNotes', 'BullionProtect tidak ditemukan.')
            ->call('saveInspection')
            ->assertHasNoErrors();

        $confirmedScore = $inspection->instance()->recommendationScore();
        $inspection
            ->call('saveInspection', 'rejected', $confirmedScore)
            ->assertHasNoErrors();

        $this->assertDatabaseHas('inspection_details', [
            'checklist_id' => $bullionChecklistId,
            'result' => 'fail',
            'notes' => null,
        ]);
        $this->assertDatabaseHas('inspections', [
            'item_id' => $kilobarItemId,
            'qc_notes' => 'BullionProtect tidak ditemukan.',
        ]);
    }

    public function test_kilobar_inspection_requires_ema_code_or_mismatch_reason_by_checkbox_state(): void
    {
        [$transactionId, , , $goldTypeId] = $this->createScannerTransaction(withProduct: true);
        DB::table('gold_types')
            ->where('gold_type_id', $goldTypeId)
            ->update(['type_name' => 'Kilobar']);
        $itemId = DB::table('buyback_items')->insertGetId([
            'transaction_id' => $transactionId,
            'gold_type_id' => $goldTypeId,
            'identification_method' => 'qr_link',
            'identification_code' => 'QC-KILOBAR-ITEM',
            'ema_code_snapshot' => 'EMA-KILOBAR-OLD',
            'item_status' => 'pending',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        app(InspectionChecklistSeeder::class)->run();
        $bullionChecklistId = $this->checklistId($goldTypeId, 'BullionProtect');
        $weightChecklistId = $this->checklistId($goldTypeId, 'Berat Emas');
        DB::table('inspection_checklists')
            ->where('checklist_id', $weightChecklistId)
            ->update(['weight_percentage' => '80.00']);
        DB::table('inspection_checklists')->insert([
            'gold_type_id' => $goldTypeId,
            'checklist_name' => 'Kode EMA',
            'input_type' => 'number',
            'is_required' => true,
            'weight_percentage' => '20.00',
            'display_order' => 30,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $component = Livewire::withQueryParams([
            'transaction' => $transactionId,
            'item' => $itemId,
        ])
            ->test(InspectBuyback::class)
            ->assertSet('itemIsKilobar', true)
            ->assertSet('manualEmaCode', '')
            ->assertSee('Kode EMA')
            ->assertSee('qc-ema-panel', false)
            ->assertSee('qc-ema-input-row', false)
            ->assertSee('qc-ema-mismatch', false)
            ->assertSee('EMA-', false)
            ->assertSee('Kode EMA tidak sesuai')
            ->assertSee('inputmode="numeric"', false)
            ->set("checklistValues.{$bullionChecklistId}", 'present')
            ->set("standardWeightValues.{$weightChecklistId}", '1000.000')
            ->set("checklistValues.{$weightChecklistId}", '1000.000');

        $emaCodeLabel = [];
        $emaCodeInput = [];
        $this->assertSame(
            1,
            preg_match('/<span[^>]*>Kode EMA(?:(?!<\/span>).)*<\/span>/s', $component->html(), $emaCodeLabel),
        );
        $this->assertStringContainsString('<strong>*</strong>', $emaCodeLabel[0]);
        $this->assertSame(
            1,
            preg_match('/<input\b(?=[^>]*\btype="text")(?=[^>]*\bwire:model(?:\.live)?="manualEmaCode")[^>]*>/s', $component->html(), $emaCodeInput),
        );
        $this->assertStringContainsString(' required', $emaCodeInput[0]);

        $component->set('manualEmaCode', '12345')
            ->call('setEmaCodeMismatch', true)
            ->assertSet('manualEmaCode', '')
            ->assertSee('64')
            ->assertSee('Alasan ketidaksesuaian <strong>*</strong>', false);

        $emaCodeInput = [];
        $this->assertSame(
            1,
            preg_match('/<input\b(?=[^>]*\btype="text")(?=[^>]*\bwire:model(?:\.live)?="manualEmaCode")[^>]*>/s', $component->html(), $emaCodeInput),
        );
        $this->assertStringContainsString(' disabled', $emaCodeInput[0]);

        $reasonInput = [];
        $this->assertSame(
            1,
            preg_match('/<input\b(?=[^>]*\bwire:model(?:\.live)?="emaCodeMismatchReason")[^>]*>/s', $component->html(), $reasonInput),
        );
        $this->assertStringContainsString(' required', $reasonInput[0]);

        $component->call('saveInspection', 'approved')
            ->assertHasErrors(['emaCodeMismatchReason' => 'required'])
            ->call('setEmaCodeMismatch', false)
            ->assertSet('emaCodeMismatch', false)
            ->assertHasNoErrors()
            ->assertSet('emaCodeMismatchReason', '')
            ->assertDontSee('Alasan ketidaksesuaian')
            ->call('saveInspection', 'approved')
            ->assertHasErrors(['manualEmaCode' => 'required'])
            ->assertSet('manualEmaCode', '');

        $emaCodeInput = [];
        $this->assertSame(
            1,
            preg_match('/<input\b(?=[^>]*\btype="text")(?=[^>]*\bwire:model(?:\.live)?="manualEmaCode")[^>]*>/s', $component->html(), $emaCodeInput),
        );
        $this->assertStringNotContainsString(' disabled', $emaCodeInput[0]);

        $component
            ->call('setEmaCodeMismatch', true)
            ->assertSet('emaCodeMismatch', true)
            ->assertHasNoErrors()
            ->assertSee('Alasan ketidaksesuaian <strong>*</strong>', false);

        $emaCodeLabel = [];
        $emaCodeInput = [];
        $this->assertSame(
            1,
            preg_match('/<span[^>]*>Kode EMA(?:(?!<\/span>).)*<\/span>/s', $component->html(), $emaCodeLabel),
        );
        $this->assertStringNotContainsString('<strong>*</strong>', $emaCodeLabel[0]);
        $this->assertSame(
            1,
            preg_match('/<input\b(?=[^>]*\btype="text")(?=[^>]*\bwire:model(?:\.live)?="manualEmaCode")[^>]*>/s', $component->html(), $emaCodeInput),
        );
        $this->assertStringNotContainsString(' required', $emaCodeInput[0]);

        $component
            ->set('manualEmaCode', 'ABC')
            ->set('emaCodeMismatchReason', 'Kode pada barang berbeda dari data')
            ->call('saveInspection')
            ->assertHasErrors(['manualEmaCode']);

        $component
            ->set('manualEmaCode', '')
            ->set('emaCodeMismatchReason', 'Kode pada barang berbeda dari data')
            ->call('saveInspection')
            ->assertReturned(['recommendationScore' => 64, 'recommendationLabel' => null, 'recommendationText' => null]);

        $component
            ->call('saveInspection', 'approved', 64)
            ->assertHasNoErrors();

        $this->assertDatabaseHas('buyback_items', [
            'item_id' => $itemId,
            'ema_code_snapshot' => null,
            'ema_code_mismatch' => true,
            'ema_code_mismatch_reason' => 'Kode pada barang berbeda dari data',
            'item_status' => 'approved',
        ]);
        $this->assertDatabaseHas('inspections', [
            'item_id' => $itemId,
            'recommendation_score' => '64.00',
        ]);
        $this->assertDatabaseHas('inspection_details', [
            'inspection_id' => DB::table('inspections')->where('item_id', $itemId)->value('inspection_id'),
            'checklist_name_snapshot' => 'Berat Emas',
            'result' => 'pass',
            'standard_weight_snapshot' => '1000.000',
            'manual_value' => '1000.000',
            'weight_difference_snapshot' => '0.000',
            'scale_percentage_snapshot' => '80.00',
            'score_snapshot' => '64.0000',
        ]);
        $transactionDetails = $this->get(BuybackTransactionDetails::getUrl(['record' => $transactionId]))
            ->assertOk()
            ->assertSee('Kode EMA')
            ->assertSee('Kode tidak sesuai')
            ->assertSee('Kode pada barang berbeda dari data');
        $this->assertMatchesRegularExpression(
            '/<strong>Kode EMA<\/strong>.*?<strong>BullionProtect<\/strong>.*?<strong>Berat Emas<\/strong>/s',
            $transactionDetails->getContent(),
        );

        $inspection = Livewire::withQueryParams([
            'transaction' => $transactionId,
            'item' => $itemId,
        ])
            ->test(InspectBuyback::class)
            ->assertSet('itemIsKilobar', true)
            ->assertSet('manualEmaCode', '')
            ->assertSet("standardWeightValues.{$weightChecklistId}", '1000')
            ->assertSet("checklistValues.{$weightChecklistId}", '1000')
            ->assertSet('emaCodeMismatch', true)
            ->assertSet('emaCodeMismatchReason', 'Kode pada barang berbeda dari data')
            ->call('setEmaCodeMismatch', false)
            ->assertSet('emaCodeMismatchReason', '')
            ->assertSee('Kode EMA')
            ->call('saveInspection')
            ->assertHasErrors(['manualEmaCode'])
            ->assertSee('Kode EMA wajib diisi untuk jenis emas Goldbar.')
            ->set('manualEmaCode', '12345678')
            ->call('saveInspection')
            ->assertReturned(['recommendationScore' => 84, 'recommendationLabel' => null, 'recommendationText' => null])
            ->call('saveInspection', 'approved', 84)
            ->assertHasNoErrors();

        $this->assertDatabaseHas('buyback_items', [
            'item_id' => $itemId,
            'ema_code_snapshot' => 'EMA-12345678',
            'ema_code_mismatch' => false,
            'ema_code_mismatch_reason' => null,
        ]);
        $this->assertDatabaseHas('inspections', [
            'item_id' => $itemId,
            'recommendation_score' => '84.00',
        ]);
    }

    public function test_qc_counts_mismatch_weights_and_treats_zero_ema_weight_as_calculated(): void
    {
        [$transactionId, , , $goldTypeId] = $this->createScannerTransaction(withProduct: true);
        DB::table('gold_types')
            ->where('gold_type_id', $goldTypeId)
            ->update(['type_name' => 'Kilobar']);
        $itemId = DB::table('buyback_items')->insertGetId([
            'transaction_id' => $transactionId,
            'gold_type_id' => $goldTypeId,
            'identification_method' => 'qr_link',
            'identification_code' => 'QC-KILOBAR-ZERO-WEIGHT',
            'item_status' => 'pending',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        app(InspectionChecklistSeeder::class)->run();
        $weightChecklistId = $this->checklistId($goldTypeId, 'Berat Emas');
        DB::table('inspection_checklists')
            ->where('checklist_id', $weightChecklistId)
            ->update(['weight_percentage' => '0.00']);
        DB::table('inspection_checklists')->insert([
            'gold_type_id' => $goldTypeId,
            'checklist_name' => 'Kode EMA',
            'input_type' => 'number',
            'is_required' => true,
            'weight_percentage' => '0.00',
            'display_order' => 30,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        Livewire::withQueryParams([
            'transaction' => $transactionId,
            'item' => $itemId,
        ])
            ->test(InspectBuyback::class)
            ->assertSee('Pilih skala untuk menghitung rekomendasi.')
            ->set("standardWeightValues.{$weightChecklistId}", '1.000')
            ->set("checklistValues.{$weightChecklistId}", '1.000')
            ->assertSet("scaleValues.{$weightChecklistId}", 1)
            ->assertSee('Pilih skala untuk menghitung rekomendasi.')
            ->call('setEmaCodeMismatch', true)
            ->assertSee('0,00')
            ->call('setEmaCodeMismatch', false)
            ->assertSee('Pilih skala untuk menghitung rekomendasi.');
    }

    public function test_inspection_page_can_select_another_item_in_the_same_transaction(): void
    {
        [$transactionId, , , $goldTypeId] = $this->createScannerTransaction(withProduct: true);
        $firstItemId = DB::table('buyback_items')->insertGetId([
            'transaction_id' => $transactionId,
            'gold_type_id' => $goldTypeId,
            'identification_method' => 'qr_link',
            'identification_code' => 'QC-FIRST-ITEM',
            'production_code_snapshot' => 'PROD-FIRST-ITEM',
            'weight_snapshot' => '0.250',
            'item_status' => 'pending',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $secondItemId = DB::table('buyback_items')->insertGetId([
            'transaction_id' => $transactionId,
            'gold_type_id' => $goldTypeId,
            'identification_method' => 'qr_link',
            'identification_code' => 'QC-SECOND-ITEM',
            'production_code_snapshot' => 'PROD-SECOND-ITEM',
            'weight_snapshot' => '0.500',
            'item_status' => 'pending',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        app(InspectionChecklistSeeder::class)->run();
        $bullionChecklistId = $this->checklistId($goldTypeId, 'BullionProtect');
        $weightChecklistId = $this->checklistId($goldTypeId, 'Berat Emas');
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $component = Livewire::withQueryParams([
            'transaction' => $transactionId,
            'item' => $firstItemId,
        ])
            ->test(InspectBuyback::class)
            ->assertSee('Daftar barang')
            ->assertSee('PROD-FIRST-ITEM')
            ->assertSee('PROD-SECOND-ITEM');

        $component
            ->call('setChecklistValue', $bullionChecklistId, 'present')
            ->assertSet("checklistValues.{$bullionChecklistId}", 'present')
            ->assertSee('wire:key="qc-custom-item-'.$firstItemId.'-'.$bullionChecklistId.'"', false)
            ->call('selectItem', $secondItemId)
            ->assertSet('itemId', $secondItemId)
            ->assertSet("checklistValues.{$bullionChecklistId}", '')
            ->assertSet("scaleValues.{$weightChecklistId}", '')
            ->assertSee('wire:key="qc-custom-item-'.$secondItemId.'-'.$bullionChecklistId.'"', false)
            ->assertSee('QC Pemeriksaan Emas')
            ->assertSee('0,5 gram');
    }

    public function test_inspection_saves_bullion_protect_and_weight_scale(): void
    {
        [$transactionId, , , $goldTypeId] = $this->createScannerTransaction(withProduct: true);
        DB::table('buyback_transactions')
            ->where('transaction_id', $transactionId)
            ->update(['expected_item_count' => 1]);
        $itemId = DB::table('buyback_items')->insertGetId([
            'transaction_id' => $transactionId,
            'gold_type_id' => $goldTypeId,
            'identification_method' => 'qr_link',
            'identification_code' => 'QC-SAVE-ITEM',
            'item_status' => 'pending',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        app(InspectionChecklistSeeder::class)->run();
        $bullionChecklistId = $this->checklistId($goldTypeId, 'BullionProtect');
        $weightChecklistId = $this->checklistId($goldTypeId, 'Berat Emas');
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $inspection = Livewire::withQueryParams([
            'transaction' => $transactionId,
            'item' => $itemId,
        ])
            ->test(InspectBuyback::class)
            ->set("checklistValues.{$bullionChecklistId}", 'present')
            ->set("checklistValues.{$weightChecklistId}", '1.000')
            ->set("weightConditions.{$weightChecklistId}", 'matching')
            ->call('saveInspection')
            ->assertHasNoErrors()
            ->assertSee('Hasil Pemeriksaan');

        $confirmedScore = $inspection->instance()->recommendationScore();
        $inspection
            ->call('saveInspection', 'approved', $confirmedScore)
            ->assertHasNoErrors()
            ->assertDispatched('close-modal');

        $this->assertDatabaseHas('inspections', [
            'item_id' => $itemId,
            'result_status' => 'approved',
        ]);
        $this->assertDatabaseHas('inspection_details', [
            'checklist_name_snapshot' => 'BullionProtect',
            'result' => 'pass',
            'manual_value' => null,
        ]);
        $this->assertDatabaseHas('inspection_details', [
            'checklist_name_snapshot' => 'Berat Emas',
            'result' => 'pass',
            'manual_value' => null,
        ]);
        $this->assertDatabaseHas('buyback_items', [
            'item_id' => $itemId,
            'item_status' => 'approved',
        ]);

        Livewire::withQueryParams([
            'transaction' => $transactionId,
            'item' => $itemId,
        ])
            ->test(InspectBuyback::class)
            ->assertSet("checklistValues.{$bullionChecklistId}", 'present')
            ->assertSet("checklistValues.{$weightChecklistId}", 'Berat sesuai standar')
            ->assertSee('QC Pemeriksaan Emas');
    }

    public function test_qc_weighted_recommendation_is_saved_and_failed_checklist_is_rejected(): void
    {
        [$transactionId, , , $goldTypeId] = $this->createScannerTransaction(withProduct: true);
        $itemId = DB::table('buyback_items')->insertGetId([
            'transaction_id' => $transactionId,
            'gold_type_id' => $goldTypeId,
            'identification_method' => 'qr_link',
            'identification_code' => 'QC-WEIGHTED-ITEM',
            'weight_snapshot' => '1.000',
            'item_status' => 'pending',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        app(InspectionChecklistSeeder::class)->run();
        $bullionChecklistId = $this->checklistId($goldTypeId, 'BullionProtect');
        $weightChecklistId = $this->checklistId($goldTypeId, 'Berat Emas');
        DB::table('inspection_checklists')
            ->where('checklist_id', $bullionChecklistId)
            ->update([
                'input_type' => 'select',
                'response_options' => json_encode([
                    ['label' => 'Segel baik', 'result' => 'pass', 'requires_note' => false, 'note_label' => null, 'weight_percentage' => '40.00'],
                    ['label' => 'Segel rusak', 'result' => 'fail', 'requires_note' => true, 'note_label' => 'Alasan kerusakan', 'weight_percentage' => '0.00'],
                ]),
            ]);
        DB::table('inspection_checklists')
            ->where('checklist_id', $bullionChecklistId)
            ->update(['weight_percentage' => null]);
        DB::table('inspection_checklists')
            ->where('checklist_id', $weightChecklistId)
            ->update(['weight_percentage' => '60.00']);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $inspection = Livewire::withQueryParams([
            'transaction' => $transactionId,
            'item' => $itemId,
        ])
            ->test(InspectBuyback::class)
            ->assertDontSee('Perlu dilengkapi')
            ->assertDontSee('Rekomendasi nilai QC')
            ->assertSee('Penilaian Pemeriksaan')
            ->assertSee('Keterangan Skala Penilaian (per Item)')
            ->assertSee('Catatan QC (Opsional)')
            ->assertSee('Sembunyikan detail')
            ->assertSee('Hasil Pemeriksaan')
            ->assertDontSee('Ringkasan checklist QC')
            ->assertDontSee('Input Berat Emas')
            ->call('saveInspection')
            ->assertReturned(null)
            ->assertHasErrors(["scaleValues.{$bullionChecklistId}"])
            ->set("checklistValues.{$bullionChecklistId}", 'Segel baik')
            ->set("checklistValues.{$weightChecklistId}", '2.001')
            ->call('setSelectChecklistValue', $bullionChecklistId, 'Segel rusak')
            ->assertSee('60%')
            ->assertSet("scaleValues.{$weightChecklistId}", 2)
            ->assertSee('0%')
            ->set('qcNotes', 'Segel perlu diperbaiki; berat tidak sesuai.')
            ->assertSee('0%')
            ->call('saveInspection')
            ->assertReturned(['recommendationScore' => 0, 'recommendationLabel' => null, 'recommendationText' => null]);

        $this->assertDatabaseMissing('inspections', ['item_id' => $itemId]);

        $inspection
            ->call('setSelectChecklistValue', $bullionChecklistId, 'Segel baik')
            ->assertSee('40%')
            ->assertSee('60%')
            ->assertSee('0,00%')
            ->assertDontSee('Rekomendasi nilai QC')
            ->assertSee('Skor Akhir')
            ->assertDontSee('Keputusan akhir petugas')
            ->call('saveInspection')
            ->assertReturned(['recommendationScore' => 40, 'recommendationLabel' => null, 'recommendationText' => null]);

        $this->assertDatabaseMissing('inspections', ['item_id' => $itemId]);

        $inspection
            ->call('saveInspection', 'rejected', 40)
            ->assertHasNoErrors();

        $this->assertDatabaseHas('inspections', [
            'item_id' => $itemId,
            'result_status' => 'rejected',
            'recommendation_score' => '40.00',
        ]);
        $this->assertDatabaseHas('inspection_details', [
            'checklist_id' => $bullionChecklistId,
            'weight_percentage_snapshot' => '40.00',
            'response_value' => 'Segel baik',
        ]);
        $this->assertDatabaseHas('inspection_details', [
            'checklist_id' => $weightChecklistId,
            'weight_percentage_snapshot' => '60.00',
            'result' => 'fail',
        ]);

        $this->get(BuybackTransactionDetails::getUrl(['record' => $transactionId]))
            ->assertOk()
            ->assertSeeInOrder(['Total:', '40 / 100']);

        DB::table('inspections')
            ->where('item_id', $itemId)
            ->update(['recommendation_score' => '40.50']);

        $this->get(BuybackTransactionDetails::getUrl(['record' => $transactionId]))
            ->assertOk()
            ->assertDontSee('Hasil pemeriksaan')
            ->assertSee('Hasil bobot QC')
            ->assertSee('Detail Bobot')
            ->assertSee('41 / 100')
            ->assertSee('Segel baik')
            ->assertSee('Berat Emas')
            ->assertSee('Bobot:')
            ->assertSee('40,00%')
            ->assertSee('60,00%')
            ->assertSeeInOrder(['Total:', '40,5 / 100']);
    }

    public function test_custom_qc_configuration_is_snapshotted_for_old_and_new_inspections(): void
    {
        $this->signIn();
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        [$oldTransactionId, , , $goldTypeId] = $this->createScannerTransaction(withProduct: true);
        $oldTransaction = BuybackTransaction::query()->findOrFail($oldTransactionId);
        $oldItemId = DB::table('buyback_items')->insertGetId([
            'transaction_id' => $oldTransactionId,
            'gold_type_id' => $goldTypeId,
            'identification_method' => 'qr_link',
            'identification_code' => 'QC-SNAPSHOT-OLD',
            'item_status' => 'pending',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $oldItem = BuybackItem::query()->findOrFail($oldItemId);
        $checklist = InspectionChecklist::query()->create([
            'gold_type_id' => $goldTypeId,
            'checklist_name' => 'Segel Lama',
            'description' => 'Periksa kondisi segel lama.',
            'input_type' => 'select',
            'response_options' => [
                ['label' => 'Segel lama bermasalah', 'result' => 'pass', 'requires_note' => false],
                ['label' => 'Segel lama baik', 'result' => 'pass', 'requires_note' => false],
            ],
            'scale_options' => [
                ['value' => 1, 'percentage' => '50.00', 'description' => 'Segel lama bermasalah', 'result' => 'fail', 'requires_note' => true, 'note_label' => 'Alasan kerusakan'],
                ['value' => 2, 'percentage' => '100.00', 'description' => 'Segel lama baik', 'result' => 'pass', 'requires_note' => false, 'note_label' => null],
                ['value' => 3, 'percentage' => '49.99', 'description' => 'Di bawah ambang minimum', 'result' => 'fail', 'requires_note' => false, 'note_label' => null],
                ['value' => 4, 'percentage' => '79.99', 'description' => 'Di bawah ambang tinggi', 'result' => 'pass', 'requires_note' => false, 'note_label' => null],
                ['value' => 5, 'percentage' => '80.00', 'description' => 'Ambang tinggi', 'result' => 'pass', 'requires_note' => false, 'note_label' => null],
                ['value' => 6, 'percentage' => '0.00', 'description' => 'Skor minimum', 'result' => 'fail', 'requires_note' => false, 'note_label' => null],
            ],
            'is_required' => true,
            'weight_percentage' => '100.00',
            'display_order' => 1,
            'status' => 'active',
        ]);
        $oldTarget = $oldTransaction->itemTypeTargets()->create([
            'gold_type_id' => $goldTypeId,
            'quantity' => 1,
        ]);
        $lowRecommendation = InspectionRecommendation::query()->create([
            'minimum_score' => '0.00',
            'maximum_score' => '60.00',
            'recommendation_label' => 'Perlu Catatan Lama',
            'recommendation_text' => 'Perlu Catatan Lama',
            'color' => 'warning',
            'is_active' => true,
        ]);
        $highRecommendation = InspectionRecommendation::query()->create([
            'minimum_score' => '60.01',
            'maximum_score' => '100.00',
            'recommendation_label' => 'Layak Lama',
            'recommendation_text' => 'Rekomendasi layak lama.',
            'color' => 'gray',
            'is_active' => true,
        ]);
        $oldTransaction->forceFill([
            'inspection_recommendations_snapshot' => collect([$lowRecommendation, $highRecommendation])
                ->map(fn (InspectionRecommendation $recommendation): array => [
                    'recommendation_id' => $recommendation->getKey(),
                    'minimum_score' => $recommendation->minimum_score,
                    'maximum_score' => $recommendation->maximum_score,
                    'recommendation_label' => $recommendation->recommendation_label,
                    'recommendation_text' => $recommendation->recommendation_text,
                    'color' => $recommendation->color,
                    'is_active' => $recommendation->is_active,
                ])
                ->all(),
        ])->saveQuietly();

        $oldInspectionPage = Livewire::withQueryParams([
            'transaction' => $oldTransaction->getKey(),
            'item' => $oldItem->getKey(),
        ])
            ->test(InspectBuyback::class)
            ->assertSee('QC Pemeriksaan Emas')
            ->assertSee('Penilaian Pemeriksaan')
            ->assertSee('qc-custom-layout', false)
            ->assertSee('Skala &amp; Kondisi Penilaian', false)
            ->assertSee('Kondisi / Deskripsi')
            ->assertSee('Ambang Penilaian Rekomendasi:')
            ->assertSee('qc-recommendation-threshold-list', false)
            ->assertSee('qc-recommendation-threshold-row', false)
            ->assertSee('qc-score-ring-neutral', false)
            ->assertSee('Perlu Catatan Lama')
            ->assertSee('60,01–100,00%')
            ->assertSee('qc-assessment-table', false)
            ->assertSee('qc-assessment-rows', false)
            ->assertSee('qc-inspection-actions', false)
            ->assertSee('Batal')
            ->assertSee('Simpan Hasil QC')
            ->assertSee('qc-custom-scale-description-box', false)
            ->assertSee('qc-custom-scale-description-placeholder', false)
            ->assertDontSee('Pilih skala di samping')
            ->assertDontSee('Pilih kondisi')
            ->assertDontSee('Alasan kerusakan')
            ->call('toggleScaleDetails')
            ->assertSee('Tampilkan detail')
            ->assertDontSee('qc-custom-scale-details-grid', false)
            ->call('toggleScaleDetails')
            ->assertSee('Sembunyikan detail')
            ->assertSee('qc-custom-scale-details-grid', false)
            ->call('setScaleValue', $checklist->getKey(), '1')
            ->assertDontSee('qc-custom-scale-description-placeholder', false)
            ->assertSee('qc-custom-scale-description-value', false)
            ->assertSee('Segel lama bermasalah')
            ->assertSee('qc-recommendation-current-label', false)
            ->assertDontSee('qc-recommendation-current-note', false)
            ->assertSee('Perlu Catatan Lama')
            ->assertSee('50%')
            ->assertSee('qc-score-ring-medium', false)
            ->call('setScaleValue', $checklist->getKey(), '3')
            ->assertSee('49,99%')
            ->assertSee('qc-score-ring-low', false)
            ->call('setScaleValue', $checklist->getKey(), '4')
            ->assertSee('79,99%')
            ->assertSee('qc-score-ring-medium', false)
            ->call('setScaleValue', $checklist->getKey(), '5')
            ->assertSee('80%')
            ->assertSee('qc-score-ring-high', false)
            ->call('setScaleValue', $checklist->getKey(), '6')
            ->assertSee('0%')
            ->assertSee('qc-score-ring-low', false)
            ->call('setScaleValue', $checklist->getKey(), '1')
            ->call('saveInspection')
            ->assertHasNoErrors()
            ->set('qcNotes', 'Catatan QC lama')
            ->assertSee('Perlu Catatan Lama')
            ->assertSee('50%');

        $oldInspectionPage
            ->call('setScaleValue', $checklist->getKey(), '2')
            ->assertSee('Layak Lama')
            ->assertSee('qc-score-ring-high', false)
            ->assertSee('qc-recommendation-current-label qc-recommendation-current-label-warning', false)
            ->assertSee('qc-recommendation-icon-warning', false)
            ->call('setScaleValue', $checklist->getKey(), '1');

        $this->assertMatchesRegularExpression(
            '/class="qc-assessment-item-score[^"]*">\s*50\s*<\/td>/',
            $oldInspectionPage->html(),
        );
        $this->assertSame(50.0, $oldInspectionPage->instance()->recommendationScore());
        $this->assertCount(1, $oldInspectionPage->instance()->checklists);
        $this->assertTrue($oldInspectionPage->instance()->usesCustomScalesForUi());
        $this->assertTrue($oldInspectionPage->instance()->hasCompleteWeightConfiguration());
        $oldInspectionPage->call('saveInspection', 'approved', 50)
            ->assertHasNoErrors()
            ->assertReturned(null)
            ->assertDispatched('sweet-alert');

        $this->assertDatabaseHas('buyback_items', [
            'item_id' => $oldItem->getKey(),
            'item_status' => 'approved',
        ]);
        $oldInspection = Inspection::query()->where('item_id', $oldItem->getKey())->firstOrFail();
        $oldDetail = $oldInspection->details()->where('checklist_id', $checklist->getKey())->firstOrFail();
        $this->assertSame('Perlu Catatan Lama', $oldInspection->recommendationLabelForHistory());
        $this->assertSame('Perlu Catatan Lama', $oldInspection->recommendationNoteForHistory());
        $this->assertSame('Segel Lama', $oldDetail->checklist_name_snapshot);
        $this->assertSame('Segel lama bermasalah', $oldDetail->condition_description_snapshot);
        $this->assertSame('50.00', $oldDetail->scale_percentage_snapshot);
        $this->assertSame('50.0000', $oldDetail->score_snapshot);
        $this->assertSame('Catatan QC lama', $oldInspection->qc_notes);

        Livewire::test(ManualInspectionChecklistPage::class)
            ->set('selectedGoldTypeId', $goldTypeId)
            ->call('editChecklist', $checklist->getKey())
            ->set('checklistName', 'Segel Baru')
            ->set('description', 'Periksa kondisi segel baru.')
            ->set('weightPercentage', '25')
            ->set('scaleOptions', [
                ['value' => 1, 'percentage' => '34.00', 'description' => 'Segel baru bermasalah', 'result' => 'pass', 'requires_note' => false, 'note_label' => null],
                ['value' => 2, 'percentage' => '33.00', 'description' => 'Segel agak aus', 'result' => 'pass', 'requires_note' => false, 'note_label' => null],
                ['value' => 3, 'percentage' => '0.00', 'description' => 'Segel cukup baik', 'result' => 'pass', 'requires_note' => false, 'note_label' => null],
                ['value' => 4, 'percentage' => '70.00', 'description' => 'Segel baik', 'result' => 'pass', 'requires_note' => false, 'note_label' => null],
                ['value' => 5, 'percentage' => '85.00', 'description' => 'Segel sangat baik', 'result' => 'pass', 'requires_note' => false, 'note_label' => null],
                ['value' => 6, 'percentage' => '100.00', 'description' => 'Segel sempurna', 'result' => 'pass', 'requires_note' => false, 'note_label' => null],
            ])
            ->call('saveChecklist')
            ->assertHasNoErrors();

        Livewire::test(InspectionRecommendationsPage::class)
            ->call('editRecommendation', $lowRecommendation->getKey())
            ->set('recommendationRules.0.maximum_score', '40.00')
            ->set('recommendationRules.0.recommendation_label', 'Perlu Tinjauan Baru')
            ->set('recommendationRules.0.recommendation_text', 'Catatan rekomendasi baru.')
            ->set('recommendationRules.0.color', 'danger')
            ->set('recommendationRules.1.minimum_score', '40.01')
            ->set('recommendationRules.1.recommendation_label', 'Layak Baru')
            ->set('recommendationRules.1.recommendation_text', 'Rekomendasi layak baru.')
            ->call('saveRecommendation')
            ->assertHasNoErrors();

        InspectionChecklist::query()->create([
            'gold_type_id' => $goldTypeId,
            'checklist_name' => 'Pemeriksaan Tambahan',
            'description' => 'Pemeriksaan tambahan untuk bobot master.',
            'input_type' => 'select',
            'scale_options' => [
                ['value' => 1, 'percentage' => '0.00', 'description' => 'Tidak sesuai', 'result' => 'fail', 'requires_note' => false, 'note_label' => null],
                ['value' => 2, 'percentage' => '100.00', 'description' => 'Sesuai', 'result' => 'pass', 'requires_note' => false, 'note_label' => null],
            ],
            'is_required' => false,
            'weight_percentage' => '75.00',
            'display_order' => 2,
            'status' => 'active',
        ]);

        $this->assertSame($checklist->getKey(), $checklist->fresh()->getKey());
        $this->assertSame($lowRecommendation->getKey(), $lowRecommendation->fresh()->getKey());
        $this->assertSame($highRecommendation->getKey(), $highRecommendation->fresh()->getKey());
        $oldChecklistSnapshot = collect($oldTarget->fresh()->inspection_checklists_snapshot)
            ->firstWhere('checklist_id', $checklist->getKey());
        $this->assertSame('100.00', $oldChecklistSnapshot['weight_percentage']);
        $this->assertCount(6, $oldChecklistSnapshot['scale_options']);

        $this->get(BuybackTransactionDetails::getUrl(['record' => $oldTransaction->getKey()]))
            ->assertOk()
            ->assertSee('Segel Lama')
            ->assertSee('Segel lama bermasalah')
            ->assertSee('Perlu Catatan Lama')
            ->assertSee('Catatan QC lama');

        $newTransactionId = DB::table('buyback_transactions')->insertGetId([
            'transaction_number' => 'BB-20261019-SCAN-002',
            'channel_id' => $oldTransaction->channel_id,
            'created_by' => auth()->id(),
            'received_date' => now()->toDateString(),
            'letter_number' => 'BSI/BB/SCAN-002',
            'expected_item_count' => 1,
            'transaction_status' => 'received',
            'created_at' => now(),
            'updated_at' => now(),
        ], 'transaction_id');
        $newTransaction = BuybackTransaction::query()->findOrFail($newTransactionId);
        $newTarget = $newTransaction->itemTypeTargets()->create([
            'gold_type_id' => $goldTypeId,
            'quantity' => 1,
        ]);
        $newItemId = DB::table('buyback_items')->insertGetId([
            'transaction_id' => $newTransactionId,
            'gold_type_id' => $goldTypeId,
            'identification_method' => 'qr_link',
            'identification_code' => 'QC-SNAPSHOT-NEW',
            'item_status' => 'pending',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $newItem = BuybackItem::query()->findOrFail($newItemId);
        $newChecklistSnapshot = collect($newTarget->fresh()->inspection_checklists_snapshot)
            ->firstWhere('checklist_id', $checklist->getKey());
        $this->assertSame('25.00', $newChecklistSnapshot['weight_percentage']);
        $this->assertCount(6, $newChecklistSnapshot['scale_options']);
        $this->assertSame('33.00', $newChecklistSnapshot['scale_options'][1]['percentage']);
        $this->assertSame('Segel agak aus', $newChecklistSnapshot['scale_options'][1]['description']);
        $newInspectionPage = Livewire::withQueryParams([
            'transaction' => $newTransaction->getKey(),
            'item' => $newItem->getKey(),
        ])
            ->test(InspectBuyback::class)
            ->assertSee('Segel Baru')
            ->assertSee('Segel baru bermasalah')
            ->assertSee('Skala 1–6')
            ->call('setScaleValue', $checklist->getKey(), '2')
            ->assertSee('33,00%')
            ->assertSee('Perlu Tinjauan Baru')
            ->assertSee('8,25');

        $newChecklist = $newInspectionPage->instance()->checklists
            ->firstWhere('checklist_id', $checklist->getKey());
        $this->assertSame(25.0, $newInspectionPage->instance()->itemWeightPercentage($newChecklist));
        $this->assertTrue($newInspectionPage->instance()->hasCompleteWeightConfiguration());
        $this->assertSame(8.25, $newInspectionPage->instance()->recommendationScore());
        $newInspectionPage
            ->set('qcNotes', 'Catatan QC baru')
            ->call('saveInspection', 'approved', 8.25)
            ->assertHasNoErrors();

        $newInspection = Inspection::query()->where('item_id', $newItem->getKey())->firstOrFail();
        $newDetail = $newInspection->details()->where('checklist_id', $checklist->getKey())->firstOrFail();
        $this->assertSame('Perlu Tinjauan Baru', $newInspection->recommendationLabelForHistory());
        $this->assertSame('Catatan rekomendasi baru.', $newInspection->recommendationNoteForHistory());
        $this->assertSame('Segel Baru', $newDetail->checklist_name_snapshot);
        $this->assertSame('25.00', $newDetail->weight_percentage_snapshot);
        $this->assertSame('Segel agak aus', $newDetail->condition_description_snapshot);
        $this->assertSame('33.00', $newDetail->scale_percentage_snapshot);
        $this->assertSame('8.2500', $newDetail->score_snapshot);
        $this->assertSame('Catatan QC baru', $newInspection->qc_notes);

        $this->get(BuybackTransactionDetails::getUrl(['record' => $newTransaction->getKey()]))
            ->assertOk()
            ->assertSeeInOrder(['Perlu Tinjauan Baru', 'Catatan rekomendasi baru.']);
    }

    public function test_inspection_uses_explicit_master_weights_for_legacy_kilobar_checklists(): void
    {
        [$transactionId] = $this->createScannerTransaction();
        $kilobarTypeId = DB::table('gold_types')->insertGetId([
            'type_name' => 'Kilobar',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ], 'gold_type_id');
        $weightPercentages = [
            'BullionProtect' => '25.00',
            'Berat Emas' => '25.00',
            'Kondisi Segel' => '50.00',
        ];

        $displayOrder = 0;
        foreach ($weightPercentages as $checklistName => $weightPercentage) {
            $displayOrder++;

            InspectionChecklist::query()->create([
                'gold_type_id' => $kilobarTypeId,
                'checklist_name' => $checklistName,
                'input_type' => 'select',
                'response_options' => [
                    ['label' => 'Sesuai', 'result' => 'pass', 'weight_percentage' => '100.00'],
                    ['label' => 'Tidak sesuai', 'result' => 'fail', 'weight_percentage' => '0.00'],
                ],
                'weight_percentage' => $weightPercentage,
                'is_required' => true,
                'display_order' => $displayOrder,
                'status' => 'active',
            ]);
        }

        BuybackTransaction::query()
            ->findOrFail($transactionId)
            ->itemTypeTargets()
            ->create([
                'gold_type_id' => $kilobarTypeId,
                'quantity' => 1,
            ]);
        $itemId = DB::table('buyback_items')->insertGetId([
            'transaction_id' => $transactionId,
            'gold_type_id' => $kilobarTypeId,
            'identification_method' => 'barcode',
            'identification_code' => 'QC-KILOBAR-LEGACY-WEIGHTS',
            'item_status' => 'pending',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $inspection = Livewire::withQueryParams([
            'transaction' => $transactionId,
            'item' => $itemId,
        ])->test(InspectBuyback::class);
        $checklists = $inspection->instance()->checklists;

        $inspection
            ->assertSee('25%')
            ->assertSee('50%');

        $this->assertSame(
            $weightPercentages,
            $checklists
                ->mapWithKeys(fn (InspectionChecklist $checklist): array => [
                    $checklist->checklist_name => number_format(
                        $inspection->instance()->itemWeightPercentage($checklist),
                        2,
                        '.',
                        '',
                    ),
                ])
                ->all(),
        );
        $this->assertTrue($inspection->instance()->hasCompleteWeightConfiguration());
    }

    public function test_qc_recommendation_note_tracks_score_ranges_without_changing_score(): void
    {
        [$transactionId, , , $goldTypeId] = $this->createScannerTransaction(withProduct: true);
        $itemId = DB::table('buyback_items')->insertGetId([
            'transaction_id' => $transactionId,
            'gold_type_id' => $goldTypeId,
            'identification_method' => 'qr_link',
            'identification_code' => 'QC-RECOMMENDATION-ITEM',
            'item_status' => 'pending',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        app(InspectionChecklistSeeder::class)->run();
        $bullionChecklistId = $this->checklistId($goldTypeId, 'BullionProtect');
        $weightChecklistId = $this->checklistId($goldTypeId, 'Berat Emas');
        DB::table('inspection_checklists')
            ->where('checklist_id', $bullionChecklistId)
            ->update([
                'input_type' => 'select',
                'response_options' => json_encode([
                    ['label' => 'Segel baik', 'result' => 'pass', 'weight_percentage' => '100.00'],
                    ['label' => 'Segel rusak', 'result' => 'fail', 'requires_note' => true, 'note_label' => 'Alasan segel rusak', 'weight_percentage' => '70.00'],
                ]),
            ]);
        DB::table('inspection_checklists')
            ->where('checklist_id', $bullionChecklistId)
            ->update(['weight_percentage' => null]);
        DB::table('inspection_checklists')
            ->where('checklist_id', $weightChecklistId)
            ->update([
                'input_type' => 'select',
                'weight_percentage' => null,
                'response_options' => json_encode([
                    ['label' => 'Berat sesuai', 'result' => 'pass', 'weight_percentage' => '100.00'],
                    ['label' => 'Berat tidak sesuai', 'result' => 'fail', 'requires_note' => true, 'note_label' => 'Alasan berat', 'weight_percentage' => '70.00'],
                ]),
            ]);
        InspectionRecommendation::query()->create([
            'minimum_score' => '0.00',
            'maximum_score' => '84.99',
            'recommendation_text' => 'Lakukan pemeriksaan tambahan.',
            'is_active' => true,
        ]);
        $upperRangeRecommendation = InspectionRecommendation::query()->create([
            'minimum_score' => '85.00',
            'maximum_score' => '100.00',
            'recommendation_text' => 'Hasil QC memenuhi rekomendasi.',
            'is_active' => true,
        ]);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $component = Livewire::withQueryParams([
            'transaction' => $transactionId,
            'item' => $itemId,
        ])
            ->test(InspectBuyback::class)
            ->call('setSelectChecklistValue', $bullionChecklistId, 'Segel rusak')
            ->call('setSelectChecklistValue', $weightChecklistId, 'Berat tidak sesuai')
            ->set('qcNotes', 'Segel dan berat perlu diperiksa ulang.')
            ->assertDontSee('Rekomendasi sistem:')
            ->assertSee('Lakukan pemeriksaan tambahan.')
            ->assertSet("scaleValues.{$bullionChecklistId}", 2)
            ->assertSet("scaleValues.{$weightChecklistId}", 2);

        $this->assertTrue($component->instance()->hasCompleteWeightConfiguration());
        $this->assertSame(70.0, $component->instance()->recommendationScore());

        $component->call('saveInspection');
        $this->assertSame([], $component->errors()->toArray());
        $component
            ->assertReturned([
                'recommendationScore' => 70,
                'recommendationLabel' => 'Lakukan pemeriksaan tambahan.',
                'recommendationText' => 'Lakukan pemeriksaan tambahan.',
            ])
            ->call('setSelectChecklistValue', $bullionChecklistId, 'Segel baik')
            ->assertSee('Hasil QC memenuhi rekomendasi.')
            ->call('saveInspection')
            ->assertReturned([
                'recommendationScore' => 85,
                'recommendationLabel' => 'Hasil QC memenuhi rekomendasi.',
                'recommendationText' => 'Hasil QC memenuhi rekomendasi.',
            ]);

        $upperRangeRecommendation->update(['is_active' => false]);

        $component
            ->call('saveInspection')
            ->assertReturned([
                'recommendationScore' => 85,
                'recommendationLabel' => null,
                'recommendationText' => null,
            ])
            ->assertDontSee('Hasil QC memenuhi rekomendasi.')
            ->call('saveInspection', 'rejected', 85)
            ->assertHasNoErrors();

        $this->assertDatabaseHas('inspections', [
            'item_id' => $itemId,
            'recommendation_score' => '85.00',
            'result_status' => 'rejected',
        ]);
    }

    public function test_goldbar_without_qr_weight_requires_manual_standard_and_actual_weights(): void
    {
        [$transactionId] = $this->createScannerTransaction();
        $kilobarTypeId = $this->createSupportedReceptionGoldTypes()['kilobar'];
        app(InspectionChecklistSeeder::class)->run();

        $weightChecklistId = $this->checklistId($kilobarTypeId, 'Berat Emas');
        $bullionChecklistId = $this->checklistId($kilobarTypeId, 'BullionProtect');
        DB::table('inspection_checklists')
            ->where('checklist_id', $weightChecklistId)
            ->update([
                'weight_percentage' => '100.00',
                'weight_tolerance_options' => json_encode([
                    [
                        'value' => 1,
                        'minimum_difference' => '1.000',
                        'maximum_difference' => '5.000',
                        'percentage' => '80.00',
                        'description' => 'Dalam toleransi',
                        'result' => 'pass',
                        'requires_note' => false,
                        'note_label' => null,
                    ],
                    [
                        'value' => 2,
                        'minimum_difference' => '6.000',
                        'maximum_difference' => '10.000',
                        'percentage' => '0.00',
                        'description' => 'Di luar toleransi',
                        'result' => 'fail',
                        'requires_note' => false,
                        'note_label' => null,
                    ],
                ]),
            ]);
        DB::table('inspection_checklists')
            ->where('checklist_id', $bullionChecklistId)
            ->update(['weight_percentage' => '0.00']);
        DB::table('buyback_transactions')
            ->where('transaction_id', $transactionId)
            ->update(['expected_item_count' => 1]);
        InspectionRecommendation::query()->create([
            'minimum_score' => '0.00',
            'maximum_score' => '60.00',
            'recommendation_label' => 'Periksa Ulang',
            'recommendation_text' => 'Perlu pemeriksaan ulang.',
            'color' => 'warning',
            'is_active' => true,
        ]);
        InspectionRecommendation::query()->create([
            'minimum_score' => '60.01',
            'maximum_score' => '100.00',
            'recommendation_label' => 'Layak QC',
            'recommendation_text' => 'Layak QC',
            'color' => 'success',
            'is_active' => true,
        ]);
        $target = BuybackTransaction::query()
            ->findOrFail($transactionId)
            ->itemTypeTargets()
            ->create([
                'gold_type_id' => $kilobarTypeId,
                'quantity' => 1,
            ]);
        $this->assertSame(
            '1.000',
            collect($target->inspection_checklists_snapshot)
                ->firstWhere('checklist_id', $weightChecklistId)['weight_tolerance_options'][0]['minimum_difference'],
        );
        DB::table('inspection_checklists')
            ->where('checklist_id', $weightChecklistId)
            ->update([
                'weight_tolerance_options' => json_encode([
                    [
                        'value' => 1,
                        'minimum_difference' => '0.000',
                        'maximum_difference' => '0.500',
                        'percentage' => '66.66',
                        'description' => 'Dalam toleransi',
                        'result' => 'pass',
                        'requires_note' => false,
                        'note_label' => null,
                    ],
                    [
                        'value' => 2,
                        'minimum_difference' => '0.501',
                        'maximum_difference' => '10.000',
                        'percentage' => '0.00',
                        'description' => 'Di luar toleransi',
                        'result' => 'fail',
                        'requires_note' => false,
                        'note_label' => null,
                    ],
                ]),
            ]);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $inspection = Livewire::withQueryParams([
            'transaction' => $transactionId,
            'item' => 0,
        ])
            ->test(InspectBuyback::class)
            ->call('openKilobarInspection', 0)
            ->set('emaCodeMismatch', true)
            ->set('emaCodeMismatchReason', 'Kode tidak terbaca')
            ->assertSee('Berat Standar')
            ->assertSee('(gram)')
            ->assertSee('Input oleh QC (berat acuan produk)')
            ->assertSee('Berat Aktual')
            ->assertSee('Input oleh QC (hasil timbangan)')
            ->assertSee('space-y-1', false)
            ->assertSee('qc-weight-tolerance-fields grid w-full min-w-0 grid-cols-2 items-start gap-2', false)
            ->assertSee('wire:model.live.debounce.300ms="standardWeightValues.'.$weightChecklistId.'"', false)
            ->assertSee('wire:model.live.debounce.300ms="checklistValues.'.$weightChecklistId.'"', false)
            ->assertSee('qc-weight-tolerance-field flex min-w-0 flex-col', false)
            ->assertSee('block whitespace-nowrap leading-4', false)
            ->assertSee('mt-0 mb-0 h-8 w-full min-w-0 rounded-md', false)
            ->assertSee('mt-0 block min-h-8 font-normal leading-4', false)
            ->assertSee('w-full min-w-0 rounded-md', false)
            ->assertDontSee('Berat standar sistem (QR/API) belum tersedia')
            ->assertDontSee('skala manual tetap tersedia');
        $this->assertSame(
            '1.000',
            collect($target->fresh()->inspection_checklists_snapshot)
                ->firstWhere('checklist_id', $weightChecklistId)['weight_tolerance_options'][0]['minimum_difference'],
        );

        $this->assertFalse($inspection->instance()->canSaveQc());
        $inspection
            ->call('saveInspection')
            ->assertHasErrors([
                "standardWeightValues.{$weightChecklistId}",
                "checklistValues.{$weightChecklistId}",
            ])
            ->set("standardWeightValues.{$weightChecklistId}", '0')
            ->set("checklistValues.{$weightChecklistId}", '0')
            ->call('saveInspection')
            ->assertHasErrors([
                "standardWeightValues.{$weightChecklistId}",
                "checklistValues.{$weightChecklistId}",
            ])
            ->set("standardWeightValues.{$weightChecklistId}", '125.000')
            ->set("checklistValues.{$weightChecklistId}", '125.000')
            ->assertSet("scaleValues.{$weightChecklistId}", 1)
            ->assertSee('0 g')
            ->assertDontSee('Berat aktual melebihi berat standar')
            ->assertSee('66,66')
            ->set("checklistValues.{$weightChecklistId}", '124.500')
            ->set("checklistValues.{$bullionChecklistId}", 'present')
            ->assertSet("scaleValues.{$weightChecklistId}", 1)
            ->assertSee('0,5 g')
            ->assertSee('Dalam toleransi')
            ->assertSee('Toleransi')
            ->assertSee('66,66')
            ->assertSee('Skor Akhir')
            ->assertSee('aria-label="Skor akhir 66,66 dari 100"', false)
            ->assertSee('66,66')
            ->assertSee('Layak QC')
            ->call('saveInspection')
            ->assertHasNoErrors()
            ->assertReturned([
                'recommendationScore' => 66.66,
                'recommendationLabel' => 'Layak QC',
                'recommendationText' => 'Layak QC',
            ]);

        $this->assertMatchesRegularExpression(
            '/<strong class="text-3xl text-gray-950 dark:text-white">\s*66,66\s*<\/strong>/',
            $inspection->html(),
        );

        $score = $inspection->instance()->recommendationScore();
        $this->assertSame(66.66, $score);
        $inspection
            ->call('saveInspection', 'approved', $score)
            ->assertHasNoErrors();

        $this->assertSame(
            '0.000',
            collect($target->fresh()->inspection_checklists_snapshot)
                ->firstWhere('checklist_id', $weightChecklistId)['weight_tolerance_options'][0]['minimum_difference'],
        );
        $itemId = (int) DB::table('buyback_items')
            ->where('transaction_id', $transactionId)
            ->value('item_id');
        $this->assertDatabaseHas('inspection_details', [
            'checklist_id' => $weightChecklistId,
            'standard_weight_snapshot' => '125.000',
            'manual_value' => '124.500',
            'weight_difference_snapshot' => '0.500',
            'tolerance_minimum_snapshot' => '0.000',
            'tolerance_maximum_snapshot' => '0.500',
            'scale_value_snapshot' => 1,
            'scale_percentage_snapshot' => '66.66',
            'score_snapshot' => '66.6600',
        ]);
        $this->assertDatabaseHas('inspections', [
            'item_id' => $itemId,
            'qc_notes' => null,
        ]);
        $this->assertMatchesRegularExpression(
            '/class="qc-assessment-item-score[^"]*">\s*66,66\s*<\/td>/',
            $inspection->html(),
        );

        $edit = Livewire::withQueryParams([
            'transaction' => $transactionId,
            'item' => $itemId,
        ])
            ->test(InspectBuyback::class)
            ->assertSet("standardWeightValues.{$weightChecklistId}", '125')
            ->assertSet("checklistValues.{$weightChecklistId}", '124.5')
            ->set("standardWeightValues.{$weightChecklistId}", '126.000')
            ->assertSet("scaleValues.{$weightChecklistId}", 2)
            ->assertSee('1,5 g')
            ->assertSee('Di luar toleransi')
            ->assertSee('Skor Akhir')
            ->assertSee('0,00')
            ->assertSee('Periksa Ulang')
            ->call('saveInspection')
            ->assertHasNoErrors();

        $editedScore = $edit->instance()->recommendationScore();
        $this->assertSame(0.0, $editedScore);
        $this->assertMatchesRegularExpression(
            '/class="qc-assessment-item-score[^"]*">\s*0\s*<\/td>/',
            $edit->html(),
        );
        $edit->call('saveInspection', 'approved', $editedScore)
            ->assertHasNoErrors();

        $this->assertDatabaseHas('inspection_details', [
            'checklist_id' => $weightChecklistId,
            'standard_weight_snapshot' => '126.000',
            'manual_value' => '124.500',
            'weight_difference_snapshot' => '1.500',
            'tolerance_minimum_snapshot' => '0.501',
            'tolerance_maximum_snapshot' => '10.000',
            'scale_value_snapshot' => 2,
            'scale_percentage_snapshot' => '0.00',
            'score_snapshot' => '0.0000',
        ]);
        $this->assertDatabaseHas('inspections', [
            'item_id' => $itemId,
            'qc_notes' => null,
        ]);

        $edit
            ->set("standardWeightValues.{$weightChecklistId}", '1000')
            ->set("checklistValues.{$weightChecklistId}", '10000')
            ->assertSet("standardWeightValues.{$weightChecklistId}", '1000')
            ->assertSet("checklistValues.{$weightChecklistId}", '10000')
            ->assertSet("scaleValues.{$weightChecklistId}", 0)
            ->assertSee('9.000 g')
            ->assertSee('qc-weight-actual-warning', false)
            ->assertSee('Berat aktual melebihi berat standar sebesar 9.000 g. Hasil QC tidak dapat disimpan.')
            ->assertDontSee('Selisih berat:')
            ->assertDontSee('Di luar toleransi')
            ->assertDontSee('Di luar rentang toleransi master')
            ->assertSee('0,00');

        $this->assertFalse($edit->instance()->canSaveQc());
        $this->assertMatchesRegularExpression(
            '/<button(?=[^>]*type="submit")(?=[^>]*disabled)[^>]*>[\s\S]*?Simpan Hasil QC[\s\S]*?<\/button>/',
            $edit->html(),
        );
        $largeDifferenceScore = $edit->instance()->recommendationScore();
        $this->assertSame(0.0, $largeDifferenceScore);
        $edit->call('saveInspection')
            ->assertHasErrors(["checklistValues.{$weightChecklistId}"])
            ->call('saveInspection', 'approved', $largeDifferenceScore)
            ->assertHasErrors(["checklistValues.{$weightChecklistId}"]);

        $this->assertDatabaseHas('inspection_details', [
            'checklist_id' => $weightChecklistId,
            'standard_weight_snapshot' => '126.000',
            'manual_value' => '124.500',
            'weight_difference_snapshot' => '1.500',
            'tolerance_minimum_snapshot' => '0.501',
            'tolerance_maximum_snapshot' => '10.000',
            'scale_value_snapshot' => 2,
            'scale_percentage_snapshot' => '0.00',
            'score_snapshot' => '0.0000',
        ]);
        $this->assertDatabaseHas('inspections', [
            'item_id' => $itemId,
            'qc_notes' => null,
        ]);
    }

    public function test_gold_weight_tolerances_score_actual_weight_and_preserve_transaction_snapshots(): void
    {
        $this->signIn();
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        [$oldTransactionId, , , $goldTypeId] = $this->createScannerTransaction(withProduct: true);
        app(InspectionChecklistSeeder::class)->run();

        $weightChecklist = InspectionChecklist::query()
            ->where('gold_type_id', $goldTypeId)
            ->where('checklist_name', 'Berat Emas')
            ->firstOrFail();
        $weightChecklistId = (int) $weightChecklist->getKey();
        $bullionChecklistId = $this->checklistId($goldTypeId, 'BullionProtect');
        DB::table('inspection_checklists')
            ->where('checklist_id', $weightChecklistId)
            ->update(['weight_percentage' => '70.00']);
        DB::table('inspection_checklists')
            ->where('checklist_id', $bullionChecklistId)
            ->update(['weight_percentage' => '30.00']);
        $oldTarget = BuybackTransaction::query()
            ->findOrFail($oldTransactionId)
            ->itemTypeTargets()
            ->create([
                'gold_type_id' => $goldTypeId,
                'quantity' => 1,
            ]);

        Livewire::test(ManualInspectionChecklistPage::class)
            ->set('selectedGoldTypeId', $goldTypeId)
            ->call('editChecklist', $weightChecklistId)
            ->assertSet('inputType', 'select')
            ->assertSee('Master Toleransi Selisih Berat Emas')
            ->assertSee('manual-checklist-scale-table-weight', false)
            ->assertSee('Selisih minimum (g)')
            ->assertSet('scaleOptions.0.minimum_difference', '0')
            ->assertSet('scaleOptions.0.maximum_difference', '1')
            ->set('scaleOptions.0.minimum_difference', '1.100')
            ->call('saveChecklist')
            ->assertHasErrors('scaleOptions.0.maximum_difference')
            ->set('scaleOptions.0.minimum_difference', '0.000')
            ->set('scaleOptions.0.maximum_difference', '5.000')
            ->set('scaleOptions.1.minimum_difference', '5.000')
            ->call('saveChecklist')
            ->assertHasErrors('scaleOptionsRangeOverlap.1')
            ->assertSee('manual-checklist-scale-error-row', false)
            ->set('scaleOptions.1.minimum_difference', '6.000')
            ->set('scaleOptions.1.maximum_difference', '10.000')
            ->set('scaleOptions.0.description', 'Dalam toleransi')
            ->call('saveChecklist')
            ->assertHasNoErrors();

        $masterChecklistList = Livewire::test(ManualInspectionChecklistPage::class)
            ->set('selectedGoldTypeId', $goldTypeId);
        $this->assertMatchesRegularExpression('/0\s*–\s*5 g/', $masterChecklistList->html());
        $this->assertMatchesRegularExpression(
            '/class="manual-checklist-weight-value">\s*70%\s*<\/span>/',
            $masterChecklistList->html(),
        );
        $this->assertMatchesRegularExpression(
            '/class="manual-checklist-active-scale-percentage">\s*100%\s*<\/span>/',
            $masterChecklistList->html(),
        );

        $weightChecklist->refresh();
        $this->assertSame($weightChecklistId, (int) $weightChecklist->getKey());
        $this->assertSame('select', $weightChecklist->input_type);

        $oldWeightSnapshot = collect($oldTarget->fresh()->inspection_checklists_snapshot)
            ->firstWhere('checklist_id', $weightChecklistId);
        $this->assertSame('1.000', $oldWeightSnapshot['weight_tolerance_options'][0]['maximum_difference']);

        $channelId = DB::table('buyback_transactions')
            ->where('transaction_id', $oldTransactionId)
            ->value('channel_id');
        $newTransactionId = DB::table('buyback_transactions')->insertGetId([
            'transaction_number' => 'BB-WEIGHT-SCALE-NEW',
            'channel_id' => $channelId,
            'received_date' => now()->toDateString(),
            'letter_number' => 'BB-WEIGHT-SCALE-NEW',
            'expected_item_count' => 1,
            'transaction_status' => 'received',
            'created_at' => now(),
            'updated_at' => now(),
        ], 'transaction_id');
        $newTarget = BuybackTransaction::query()
            ->findOrFail($newTransactionId)
            ->itemTypeTargets()
            ->create([
                'gold_type_id' => $goldTypeId,
                'quantity' => 1,
            ]);
        $newItemId = DB::table('buyback_items')->insertGetId([
            'transaction_id' => $newTransactionId,
            'gold_type_id' => $goldTypeId,
            'identification_method' => 'qr_link',
            'identification_code' => 'QC-WEIGHT-SCALE-NEW',
            'weight_snapshot' => '10.000',
            'item_status' => 'pending',
            'created_at' => now(),
            'updated_at' => now(),
        ], 'item_id');

        $newWeightSnapshot = collect($newTarget->inspection_checklists_snapshot)
            ->firstWhere('checklist_id', $weightChecklistId);
        $this->assertSame('0.000', $newWeightSnapshot['weight_tolerance_options'][0]['minimum_difference']);
        $this->assertSame('5.000', $newWeightSnapshot['weight_tolerance_options'][0]['maximum_difference']);
        $this->assertSame('6.000', $newWeightSnapshot['weight_tolerance_options'][1]['minimum_difference']);
        $this->assertSame('10.000', $newWeightSnapshot['weight_tolerance_options'][1]['maximum_difference']);

        $inspection = Livewire::withQueryParams([
            'transaction' => $newTransactionId,
            'item' => $newItemId,
        ])
            ->test(InspectBuyback::class)
            ->assertSee('Berat Standar')
            ->assertSee('Sumber sistem (QR/API)')
            ->assertSee('Berat Aktual (g)')
            ->assertSee('qc-weight-tolerance-fields', false)
            ->assertSee('qc-weight-tolerance-summary', false)
            ->assertSee('type="number"', false)
            ->set("checklistValues.{$weightChecklistId}", '5.000')
            ->assertSet("scaleValues.{$weightChecklistId}", 1)
            ->assertSee('qc-weight-tolerance-range', false)
            ->assertSee('value="10 g"', false)
            ->assertSee('5 g')
            ->assertSee('Toleransi')
            ->assertSee('1')
            ->assertSee('Dalam toleransi');
        $inspection
            ->set("checklistValues.{$weightChecklistId}", '10.000')
            ->assertSet("scaleValues.{$weightChecklistId}", 1)
            ->assertSee('0 g')
            ->assertSee('80%');
        $this->assertSame(
            56.0,
            $inspection->instance()->scoreForChecklist(
                $inspection->instance()->checklists->firstWhere('checklist_id', $weightChecklistId),
            ),
        );
        $this->assertSame(56.0, $inspection->instance()->recommendationScore());
        $inspection
            ->set("checklistValues.{$weightChecklistId}", '5.000')
            ->assertSet("scaleValues.{$weightChecklistId}", 1);
        $this->assertMatchesRegularExpression('/Toleransi\s*0\s*–\s*5 g/', $inspection->html());
        $inspection
            ->call('setScaleValue', $bullionChecklistId, '1')
            ->assertHasNoErrors();

        $score = $inspection->instance()->recommendationScore();
        $this->assertSame(86.0, $score);
        $this->assertMatchesRegularExpression(
            '/class="qc-assessment-item-score[^"]*">\s*56\s*<\/td>/',
            $inspection->html(),
        );
        $inspection->assertSee('Skor per item = (Bobot × Persentase Nilai) / 100.');
        $inspection
            ->call('saveInspection')
            ->assertHasNoErrors()
            ->call('saveInspection', 'approved', $score)
            ->assertHasNoErrors();

        $this->assertDatabaseHas('inspection_details', [
            'checklist_id' => $weightChecklistId,
            'scale_value_snapshot' => 1,
            'condition_description_snapshot' => 'Dalam toleransi',
            'manual_value' => '5.000',
            'standard_weight_snapshot' => '10.000',
            'weight_difference_snapshot' => '5.000',
            'tolerance_minimum_snapshot' => '0.000',
            'tolerance_maximum_snapshot' => '5.000',
            'weight_percentage_snapshot' => '70.00',
            'scale_percentage_snapshot' => '80.00',
            'score_snapshot' => '56.0000',
        ]);
        $savedWeightDetail = DB::table('inspection_details')
            ->where('checklist_id', $weightChecklistId)
            ->first();
        $savedScaleSnapshot = json_decode($savedWeightDetail->scale_options_snapshot, true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame('5.000', $savedScaleSnapshot[0]['maximum_difference']);

        $edit = Livewire::withQueryParams([
            'transaction' => $newTransactionId,
            'item' => $newItemId,
        ])
            ->test(InspectBuyback::class)
            ->assertSet("checklistValues.{$weightChecklistId}", '5')
            ->assertSet("scaleValues.{$weightChecklistId}", 1)
            ->set("checklistValues.{$weightChecklistId}", '4.000')
            ->assertSet("scaleValues.{$weightChecklistId}", 2)
            ->assertSee('6 g')
            ->assertSee('Di luar toleransi')
            ->call('saveInspection')
            ->assertReturned([
                'recommendationScore' => 30,
                'recommendationLabel' => null,
                'recommendationText' => null,
            ])
            ->call('saveInspection', 'approved', 30)
            ->assertHasNoErrors();
        $this->assertMatchesRegularExpression('/Toleransi\s*6\s*–\s*10 g/', $edit->html());

        $this->assertDatabaseHas('inspection_details', [
            'checklist_id' => $weightChecklistId,
            'scale_value_snapshot' => 2,
            'condition_description_snapshot' => 'Di luar toleransi',
            'manual_value' => '4.000',
            'standard_weight_snapshot' => '10.000',
            'weight_difference_snapshot' => '6.000',
            'tolerance_minimum_snapshot' => '6.000',
            'tolerance_maximum_snapshot' => '10.000',
            'scale_percentage_snapshot' => '0.00',
            'score_snapshot' => '0.0000',
        ]);

        $gapInspection = Livewire::withQueryParams([
            'transaction' => $newTransactionId,
            'item' => $newItemId,
        ])
            ->test(InspectBuyback::class)
            ->set("checklistValues.{$weightChecklistId}", '4.500')
            ->assertSet("scaleValues.{$weightChecklistId}", 0)
            ->assertSee('Di luar toleransi')
            ->assertSee('Di luar rentang toleransi master')
            ->assertSee('0%')
            ->call('saveInspection')
            ->assertHasNoErrors()
            ->assertReturned([
                'recommendationScore' => 30,
                'recommendationLabel' => null,
                'recommendationText' => null,
            ]);

        $this->assertSame(
            0.0,
            $gapInspection->instance()->scoreForChecklist(
                $gapInspection->instance()->checklists->firstWhere('checklist_id', $weightChecklistId),
            ),
        );
        $gapInspection
            ->call('saveInspection', 'rejected', 30)
            ->assertHasNoErrors();
        $this->assertDatabaseHas('inspection_details', [
            'checklist_id' => $weightChecklistId,
            'scale_value_snapshot' => 0,
            'scale_percentage_snapshot' => '0.00',
            'score_snapshot' => '0.0000',
            'condition_description_snapshot' => 'Di luar toleransi',
            'manual_value' => '4.500',
            'weight_difference_snapshot' => '5.500',
            'tolerance_minimum_snapshot' => null,
            'tolerance_maximum_snapshot' => null,
        ]);
        $reopenedGapInspection = Livewire::withQueryParams([
            'transaction' => $newTransactionId,
            'item' => $newItemId,
        ])
            ->test(InspectBuyback::class)
            ->assertSet("checklistValues.{$weightChecklistId}", '4.5')
            ->assertSet("scaleValues.{$weightChecklistId}", 0)
            ->assertSee('Di luar toleransi');
        $this->assertSame(
            0.0,
            $reopenedGapInspection->instance()->scoreForChecklist(
                $reopenedGapInspection->instance()->checklists->firstWhere('checklist_id', $weightChecklistId),
            ),
        );
        $this->assertSame(
            '1.000',
            collect($oldTarget->fresh()->inspection_checklists_snapshot)
                ->firstWhere('checklist_id', $weightChecklistId)['weight_tolerance_options'][0]['maximum_difference'],
        );
    }

    public function test_number_checklist_without_percentage_is_excluded_from_qc_score_and_detail_weight(): void
    {
        [$transactionId, , , $goldTypeId] = $this->createScannerTransaction(withProduct: true);
        $itemId = DB::table('buyback_items')->insertGetId([
            'transaction_id' => $transactionId,
            'gold_type_id' => $goldTypeId,
            'identification_method' => 'qr_link',
            'identification_code' => 'QC-WEIGHT-DISABLED-ITEM',
            'weight_snapshot' => '1.000',
            'item_status' => 'pending',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        app(InspectionChecklistSeeder::class)->run();
        $bullionChecklistId = $this->checklistId($goldTypeId, 'BullionProtect');
        $weightChecklistId = $this->checklistId($goldTypeId, 'Berat Emas');
        DB::table('inspection_checklists')
            ->where('checklist_id', $weightChecklistId)
            ->update(['weight_percentage' => '100.00']);
        $unweightedChecklistId = DB::table('inspection_checklists')->insertGetId([
            'gold_type_id' => $goldTypeId,
            'checklist_name' => 'Hasil ukur tambahan',
            'input_type' => 'number',
            'is_required' => true,
            'weight_percentage' => null,
            'display_order' => 30,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ], 'checklist_id');
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $inspection = Livewire::withQueryParams([
            'transaction' => $transactionId,
            'item' => $itemId,
        ])
            ->test(InspectBuyback::class)
            ->set("checklistValues.{$bullionChecklistId}", 'present')
            ->set("checklistValues.{$weightChecklistId}", '1.000')
            ->set("weightConditions.{$weightChecklistId}", 'matching')
            ->set("checklistValues.{$unweightedChecklistId}", '2.500')
            ->call('setScaleValue', $unweightedChecklistId, '5')
            ->call('saveInspection')
            ->assertReturned(['recommendationScore' => 80, 'recommendationLabel' => null, 'recommendationText' => null])
            ->call('saveInspection', 'approved', 80)
            ->assertHasNoErrors();

        $this->assertDatabaseHas('inspections', [
            'item_id' => $itemId,
            'recommendation_score' => '80.00',
        ]);
        $this->assertDatabaseHas('inspection_details', [
            'checklist_id' => $unweightedChecklistId,
            'weight_percentage_snapshot' => null,
            'manual_value' => '2.500',
        ]);

        $this->get(BuybackTransactionDetails::getUrl(['record' => $transactionId]))
            ->assertOk()
            ->assertSee('Hasil ukur tambahan')
            ->assertSee('2.500')
            ->assertDontSee('Bobot: —', false);
    }

    public function test_reopened_inspection_uses_loaded_zero_weight_choices_instead_of_saved_score(): void
    {
        [$transactionId, , , $goldTypeId] = $this->createScannerTransaction(withProduct: true);
        $inspectorId = User::query()->where('email', 'panel-active@example.test')->value('user_id');
        $itemId = DB::table('buyback_items')->insertGetId([
            'transaction_id' => $transactionId,
            'gold_type_id' => $goldTypeId,
            'identification_method' => 'qr_link',
            'identification_code' => 'QC-REOPEN-ZERO-WEIGHT',
            'item_status' => 'approved',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        app(InspectionChecklistSeeder::class)->run();
        $bullionChecklistId = $this->checklistId($goldTypeId, 'BullionProtect');
        $weightChecklistId = $this->checklistId($goldTypeId, 'Berat Emas');

        foreach ([$bullionChecklistId, $weightChecklistId] as $checklistId) {
            DB::table('inspection_checklists')
                ->where('checklist_id', $checklistId)
                ->update([
                    'input_type' => 'select',
                    'weight_percentage' => null,
                    'response_options' => json_encode([
                        ['label' => 'Sesuai', 'result' => 'pass', 'weight_percentage' => '100.00'],
                        ['label' => 'Tidak ada', 'result' => 'fail', 'weight_percentage' => '0.00'],
                    ]),
                ]);
        }

        $inspectionId = DB::table('inspections')->insertGetId([
            'item_id' => $itemId,
            'inspected_by' => $inspectorId,
            'result_status' => 'approved',
            'recommendation_score' => '100.00',
            'inspected_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('inspection_details')->insert([
            [
                'inspection_id' => $inspectionId,
                'checklist_id' => $bullionChecklistId,
                'checklist_name_snapshot' => 'BullionProtect',
                'result' => 'fail',
                'response_value' => 'Tidak ada',
                'weight_percentage_snapshot' => '0.00',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'inspection_id' => $inspectionId,
                'checklist_id' => $weightChecklistId,
                'checklist_name_snapshot' => 'Berat Emas',
                'result' => 'fail',
                'response_value' => 'Tidak ada',
                'weight_percentage_snapshot' => '0.00',
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);
        InspectionRecommendation::query()->create([
            'minimum_score' => '0.00',
            'maximum_score' => '0.00',
            'recommendation_text' => 'Catatan untuk skor nol.',
            'is_active' => true,
        ]);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        Livewire::withQueryParams([
            'transaction' => $transactionId,
            'item' => $itemId,
        ])
            ->test(InspectBuyback::class)
            ->assertSet("checklistValues.{$bullionChecklistId}", 'Tidak ada')
            ->assertSet("checklistValues.{$weightChecklistId}", 'Tidak ada')
            ->assertSee('0%')
            ->call('saveInspection')
            ->assertReturned([
                'recommendationScore' => 0,
                'recommendationLabel' => 'Catatan untuk skor nol.',
                'recommendationText' => 'Catatan untuk skor nol.',
            ]);

        DB::table('inspection_details')
            ->where('inspection_id', $inspectionId)
            ->update([
                'result' => 'skipped',
                'response_value' => null,
                'weight_percentage_snapshot' => null,
            ]);

        $reopenedInspection = Livewire::withQueryParams([
            'transaction' => $transactionId,
            'item' => $itemId,
        ])->test(InspectBuyback::class);

        $this->assertNull($reopenedInspection->instance()->displayedRecommendationScore());
    }

    public function test_qc_normalizes_selected_weight_score_and_hides_master_total_validation(): void
    {
        [$transactionId, , , $goldTypeId] = $this->createScannerTransaction(withProduct: true);
        $itemId = DB::table('buyback_items')->insertGetId([
            'transaction_id' => $transactionId,
            'gold_type_id' => $goldTypeId,
            'identification_method' => 'qr_link',
            'identification_code' => 'QC-WEIGHT-TOTAL',
            'item_status' => 'pending',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        app(InspectionChecklistSeeder::class)->run();
        $bullionChecklistId = $this->checklistId($goldTypeId, 'BullionProtect');
        $weightChecklistId = $this->checklistId($goldTypeId, 'Berat Emas');
        DB::table('inspection_checklists')
            ->where('checklist_id', $bullionChecklistId)
            ->update([
                'input_type' => 'select',
                'response_options' => json_encode([
                    ['label' => 'Segel baik', 'result' => 'pass', 'note_label' => null, 'weight_percentage' => '100.00'],
                    ['label' => 'Segel rusak', 'result' => 'fail', 'requires_note' => true, 'note_label' => 'Alasan segel rusak', 'weight_percentage' => '70.00'],
                ]),
            ]);
        DB::table('inspection_checklists')
            ->where('checklist_id', $bullionChecklistId)
            ->update(['weight_percentage' => null]);
        DB::table('inspection_checklists')
            ->where('checklist_id', $weightChecklistId)
            ->update([
                'input_type' => 'select',
                'weight_percentage' => null,
                'response_options' => json_encode([
                    ['label' => 'Kondisi baik', 'result' => 'pass', 'note_label' => null, 'weight_percentage' => '100.00'],
                    ['label' => 'Kondisi rusak', 'result' => 'fail', 'requires_note' => true, 'note_label' => 'Alasan kondisi rusak', 'weight_percentage' => '70.00'],
                ]),
            ]);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $component = Livewire::withQueryParams([
            'transaction' => $transactionId,
            'item' => $itemId,
        ])
            ->test(InspectBuyback::class)
            ->call('setSelectChecklistValue', $bullionChecklistId, 'Segel rusak')
            ->call('setSelectChecklistValue', $weightChecklistId, 'Kondisi rusak')
            ->set('qcNotes', 'Kondisi segel dan berat rusak.')
            ->assertSee('Skor Akhir')
            ->assertSee('70,00%')
            ->assertSee('100,00%')
            ->assertDontSee('200,00%')
            ->assertDontSee('Konfigurasi bobot')
            ->call('setSelectChecklistValue', $bullionChecklistId, 'Segel baik')
            ->assertSee('85')
            ->call('setSelectChecklistValue', $bullionChecklistId, 'Segel rusak')
            ->assertSee('70,00%')
            ->call('setSelectChecklistValue', $bullionChecklistId, 'Segel baik')
            ->assertSee('85')
            ->call('saveInspection')
            ->assertReturned(['recommendationScore' => 85, 'recommendationLabel' => null, 'recommendationText' => null]);

        $component
            ->call('saveInspection', 'rejected', 85)
            ->assertHasNoErrors();

        $this->assertDatabaseHas('inspections', [
            'item_id' => $itemId,
            'recommendation_score' => '85.00',
            'result_status' => 'rejected',
        ]);

        DB::table('inspections')
            ->where('item_id', $itemId)
            ->update(['recommendation_score' => '100.00']);

        $inspection = Livewire::withQueryParams([
            'transaction' => $transactionId,
            'item' => $itemId,
        ])
            ->test(InspectBuyback::class)
            ->call('openInspection', $itemId)
            ->assertSet("checklistValues.{$bullionChecklistId}", 'Segel baik')
            ->assertSet("checklistValues.{$weightChecklistId}", 'Kondisi rusak')
            ->assertSee('85')
            ->assertSee('100,00%')
            ->assertSee('70,00%');
    }

    public function test_reopened_inspection_saves_changed_scale_and_preserves_other_transaction_snapshot(): void
    {
        [$transactionId, , , $goldTypeId] = $this->createScannerTransaction(withProduct: true);
        $now = now();
        $channelId = DB::table('buyback_transactions')
            ->where('transaction_id', $transactionId)
            ->value('channel_id');
        $otherTransactionId = DB::table('buyback_transactions')->insertGetId([
            'transaction_number' => 'BB-QC-EDIT-UNCHANGED',
            'channel_id' => $channelId,
            'received_date' => $now->toDateString(),
            'letter_number' => 'BB-QC-EDIT-UNCHANGED',
            'expected_item_count' => 1,
            'transaction_status' => 'received',
            'created_at' => $now,
            'updated_at' => $now,
        ], 'transaction_id');

        $createItem = function (int $itemTransactionId, string $code) use ($goldTypeId, $now): int {
            return (int) DB::table('buyback_items')->insertGetId([
                'transaction_id' => $itemTransactionId,
                'gold_type_id' => $goldTypeId,
                'identification_method' => 'qr_link',
                'identification_code' => $code,
                'item_status' => 'pending',
                'created_at' => $now,
                'updated_at' => $now,
            ], 'item_id');
        };
        $itemId = $createItem($transactionId, 'QC-EDIT-SCALE-ITEM');
        $otherItemId = $createItem($otherTransactionId, 'QC-EDIT-SCALE-OTHER');

        app(InspectionChecklistSeeder::class)->run();
        $bullionChecklistId = $this->checklistId($goldTypeId, 'BullionProtect');
        $weightChecklistId = $this->checklistId($goldTypeId, 'Berat Emas');
        DB::table('inspection_checklists')
            ->where('checklist_id', $bullionChecklistId)
            ->update([
                'weight_percentage' => '25.00',
                'scale_options' => json_encode([
                    ['value' => 1, 'percentage' => '100.00', 'description' => 'Bullion baik', 'result' => 'pass', 'requires_note' => false, 'note_label' => null],
                    ['value' => 2, 'percentage' => '0.00', 'description' => 'Bullion rusak', 'result' => 'fail', 'requires_note' => true, 'note_label' => 'Catatan QC'],
                ]),
            ]);
        DB::table('inspection_checklists')
            ->where('checklist_id', $weightChecklistId)
            ->update([
                'weight_percentage' => '75.00',
                'scale_options' => json_encode([
                    ['value' => 1, 'percentage' => '100.00', 'description' => 'Berat sesuai standar', 'result' => 'pass', 'requires_note' => false, 'note_label' => null],
                    ['value' => 2, 'percentage' => '0.00', 'description' => 'Berat tidak sesuai standar', 'result' => 'fail', 'requires_note' => true, 'note_label' => 'Catatan QC'],
                ]),
            ]);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        foreach ([[$transactionId, $itemId], [$otherTransactionId, $otherItemId]] as [$targetTransactionId, $targetItemId]) {
            $initialInspection = Livewire::withQueryParams([
                'transaction' => $targetTransactionId,
                'item' => $targetItemId,
            ])
                ->test(InspectBuyback::class)
                ->call('setScaleValue', $bullionChecklistId, '1')
                ->call('setScaleValue', $weightChecklistId, '1')
                ->call('saveInspection')
                ->assertHasNoErrors();

            $initialInspection
                ->call('saveInspection', 'approved', 100)
                ->assertHasNoErrors();
        }

        $otherInspectionId = DB::table('inspections')
            ->where('item_id', $otherItemId)
            ->value('inspection_id');
        $otherWeightSnapshot = DB::table('inspection_details')
            ->where('inspection_id', $otherInspectionId)
            ->where('checklist_id', $weightChecklistId)
            ->value('scale_options_snapshot');

        $editedInspection = Livewire::withQueryParams([
            'transaction' => $transactionId,
            'item' => $itemId,
        ])
            ->test(InspectBuyback::class)
            ->call('openInspection', $itemId)
            ->assertSet("scaleValues.{$weightChecklistId}", 1)
            ->call('setScaleValue', $weightChecklistId, '2')
            ->assertSee('Catatan QC (Opsional)')
            ->assertDontSee('Catatan QC wajib diisi untuk skala gagal yang dipilih.');

        $this->assertTrue($editedInspection->instance()->canSaveQc());

        $editedInspection
            ->call('saveInspection')
            ->assertHasNoErrors()
            ->assertReturned(['recommendationScore' => 25, 'recommendationLabel' => null, 'recommendationText' => null]);

        $editedInspection
            ->call('saveInspection', 'rejected', 25)
            ->assertHasNoErrors();

        $this->assertDatabaseHas('inspections', [
            'item_id' => $itemId,
            'result_status' => 'rejected',
            'recommendation_score' => '25.00',
            'qc_notes' => null,
        ]);
        $this->assertDatabaseHas('inspection_details', [
            'inspection_id' => DB::table('inspections')->where('item_id', $itemId)->value('inspection_id'),
            'checklist_id' => $weightChecklistId,
            'result' => 'fail',
            'scale_value_snapshot' => 2,
            'scale_percentage_snapshot' => '0.00',
            'score_snapshot' => '0.0000',
            'condition_description_snapshot' => 'Berat tidak sesuai standar',
        ]);

        $reopenedInspection = Livewire::withQueryParams([
            'transaction' => $transactionId,
            'item' => $itemId,
        ])
            ->test(InspectBuyback::class)
            ->call('openInspection', $itemId)
            ->assertSet("scaleValues.{$weightChecklistId}", 2)
            ->assertSet("checklistValues.{$weightChecklistId}", 'Berat tidak sesuai standar')
            ->assertSet('qcNotes', '');

        $this->assertSame(25.0, $reopenedInspection->instance()->recommendationScore());

        $this->assertDatabaseHas('inspections', [
            'item_id' => $otherItemId,
            'result_status' => 'approved',
            'recommendation_score' => '100.00',
        ]);
        $this->assertSame(
            $otherWeightSnapshot,
            DB::table('inspection_details')
                ->where('inspection_id', $otherInspectionId)
                ->where('checklist_id', $weightChecklistId)
                ->value('scale_options_snapshot'),
        );
        $this->assertDatabaseHas('inspection_details', [
            'inspection_id' => $otherInspectionId,
            'checklist_id' => $weightChecklistId,
            'scale_value_snapshot' => 1,
            'score_snapshot' => '75.0000',
        ]);
    }

    public function test_weight_scale_failure_saves_without_qc_note_and_rejects_the_item(): void
    {
        [$transactionId, , , $goldTypeId] = $this->createScannerTransaction(withProduct: true);
        DB::table('buyback_transactions')
            ->where('transaction_id', $transactionId)
            ->update(['expected_item_count' => 1]);
        $itemId = DB::table('buyback_items')->insertGetId([
            'transaction_id' => $transactionId,
            'gold_type_id' => $goldTypeId,
            'identification_method' => 'qr_link',
            'identification_code' => 'QC-WEIGHT-DISCREPANCY',
            'weight_snapshot' => '0.250',
            'item_status' => 'pending',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        app(InspectionChecklistSeeder::class)->run();
        $bullionChecklistId = $this->checklistId($goldTypeId, 'BullionProtect');
        $weightChecklistId = $this->checklistId($goldTypeId, 'Berat Emas');
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $inspection = Livewire::withQueryParams([
            'transaction' => $transactionId,
            'item' => $itemId,
        ])
            ->test(InspectBuyback::class)
            ->set("checklistValues.{$bullionChecklistId}", 'present')
            ->set("checklistValues.{$weightChecklistId}", '1.251')
            ->assertSet("scaleValues.{$weightChecklistId}", 2)
            ->assertDontSee('Alasan tidak sesuai')
            ->assertSee('Berat Aktual (g)')
            ->call('saveInspection')
            ->assertHasNoErrors();

        $confirmedScore = $inspection->instance()->recommendationScore();
        $inspection
            ->call('saveInspection', 'approved', $confirmedScore)
            ->assertHasNoErrors();

        $this->assertDatabaseHas('inspection_details', [
            'checklist_name_snapshot' => 'Berat Emas',
            'result' => 'fail',
            'manual_value' => '1.251',
            'standard_weight_snapshot' => '0.250',
            'weight_difference_snapshot' => '1.001',
            'notes' => null,
        ]);

        $inspection = Livewire::withQueryParams([
            'transaction' => $transactionId,
            'item' => $itemId,
        ])
            ->test(InspectBuyback::class)
            ->assertSet("checklistValues.{$weightChecklistId}", '1.251')
            ->assertSet("scaleValues.{$weightChecklistId}", 2)
            ->assertSee('wire:key="qc-custom-item-'.$itemId.'-'.$weightChecklistId.'"', false)
            ->assertDontSee('Alasan ketidaksesuaian')
            ->call('saveInspection')
            ->assertHasNoErrors();

        $confirmedScore = $inspection->instance()->recommendationScore();
        $inspection
            ->call('saveInspection', 'rejected', $confirmedScore)
            ->assertHasNoErrors();

        $this->assertDatabaseHas('inspections', [
            'item_id' => $itemId,
            'result_status' => 'rejected',
            'rejection_reason' => 'Berat Emas',
            'qc_notes' => null,
        ]);
        $this->assertDatabaseHas('buyback_items', [
            'item_id' => $itemId,
            'item_status' => 'rejected',
        ]);
        $this->assertDatabaseHas('inspection_details', [
            'checklist_name_snapshot' => 'Berat Emas',
            'result' => 'fail',
            'manual_value' => '1.251',
            'notes' => null,
        ]);

        $this->get(BuybackTransactionDetails::getUrl(['record' => $transactionId]))
            ->assertOk()
            ->assertDontSee('Berat aktual tidak sesuai standar');

        $this->get(CompleteBuyback::getUrl(['transaction' => $transactionId]))
            ->assertOk();

        Livewire::withQueryParams(['transaction' => $transactionId])
            ->test(CompleteBuyback::class)
            ->call('completeTransaction');

        $this->assertDatabaseHas('buyback_transactions', [
            'transaction_id' => $transactionId,
            'transaction_status' => 'completed',
        ]);
    }

    public function test_inspection_saves_custom_checklist_items_from_master_data(): void
    {
        [$transactionId, , , $goldTypeId] = $this->createScannerTransaction(withProduct: true);
        $itemId = DB::table('buyback_items')->insertGetId([
            'transaction_id' => $transactionId,
            'gold_type_id' => $goldTypeId,
            'identification_method' => 'qr_link',
            'identification_code' => 'QC-CUSTOM-ITEM',
            'item_status' => 'pending',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        app(InspectionChecklistSeeder::class)->run();
        $customCheckboxId = DB::table('inspection_checklists')->insertGetId([
            'gold_type_id' => $goldTypeId,
            'checklist_name' => 'Kondisi segel',
            'input_type' => 'checkbox',
            'is_required' => true,
            'display_order' => 30,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ], 'checklist_id');
        $customNumberId = DB::table('inspection_checklists')->insertGetId([
            'gold_type_id' => $goldTypeId,
            'checklist_name' => 'Nilai hasil uji',
            'input_type' => 'number',
            'is_required' => true,
            'display_order' => 40,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ], 'checklist_id');
        $optionalCheckboxId = DB::table('inspection_checklists')->insertGetId([
            'gold_type_id' => $goldTypeId,
            'checklist_name' => 'Catatan kemasan tambahan',
            'input_type' => 'checkbox',
            'is_required' => false,
            'display_order' => 50,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ], 'checklist_id');
        $customSelectId = DB::table('inspection_checklists')->insertGetId([
            'gold_type_id' => $goldTypeId,
            'checklist_name' => 'Kondisi kemasan segel',
            'input_type' => 'select',
            'response_options' => json_encode([
                ['label' => 'Segel baik', 'result' => 'pass', 'requires_note' => false, 'note_label' => null],
                ['label' => 'Segel rusak', 'result' => 'fail', 'requires_note' => true, 'note_label' => 'Alasan kerusakan'],
                ['label' => 'Segel tidak ada', 'result' => 'fail', 'requires_note' => true, 'note_label' => 'Alasan tidak ada'],
            ]),
            'is_required' => true,
            'display_order' => 60,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ], 'checklist_id');
        $bullionChecklistId = $this->checklistId($goldTypeId, 'BullionProtect');
        $weightChecklistId = $this->checklistId($goldTypeId, 'Berat Emas');
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $inspection = Livewire::withQueryParams([
            'transaction' => $transactionId,
            'item' => $itemId,
        ])
            ->test(InspectBuyback::class)
            ->set("checklistValues.{$bullionChecklistId}", 'present')
            ->set("checklistValues.{$weightChecklistId}", '1.000')
            ->set("weightConditions.{$weightChecklistId}", 'matching')
            ->call('setCheckboxChecklistValue', $customCheckboxId, '1')
            ->set("checklistValues.{$customNumberId}", '99.500')
            ->call('setScaleValue', $customNumberId, '5')
            ->assertSee('Penilaian Pemeriksaan')
            ->assertDontSee('qc-matrix-table', false)
            ->assertSee('Segel baik')
            ->call('setSelectChecklistValue', $customSelectId, 'Segel rusak')
            ->assertDontSee('Alasan kerusakan')
            ->call('saveInspection')
            ->assertHasNoErrors()
            ->set('qcNotes', 'Segel perlu diperbaiki.')
            ->call('setSelectChecklistValue', $customSelectId, 'Segel tidak ada')
            ->call('saveInspection')
            ->assertHasNoErrors();

        $confirmedScore = $inspection->instance()->recommendationScore();
        $inspection
            ->call('saveInspection', 'rejected', $confirmedScore)
            ->assertHasNoErrors();

        Livewire::withQueryParams([
            'transaction' => $transactionId,
            'item' => $itemId,
        ])
            ->test(InspectBuyback::class)
            ->call('openInspection', $itemId)
            ->assertSee('Kondisi kemasan segel')
            ->assertSee('Nilai hasil uji')
            ->assertSee('Segel tidak ada')
            ->assertSet("checklistValues.{$customSelectId}", 'Segel tidak ada')
            ->assertSet('qcNotes', 'Segel perlu diperbaiki.');

        $this->assertDatabaseHas('inspection_details', [
            'checklist_id' => $customCheckboxId,
            'checklist_name_snapshot' => 'Kondisi segel',
            'result' => 'pass',
            'manual_value' => null,
        ]);
        $this->assertDatabaseHas('inspection_details', [
            'checklist_id' => $customNumberId,
            'checklist_name_snapshot' => 'Nilai hasil uji',
            'result' => 'pass',
            'manual_value' => '99.500',
        ]);
        $this->assertDatabaseHas('inspection_details', [
            'checklist_id' => $optionalCheckboxId,
            'result' => 'skipped',
            'manual_value' => null,
        ]);
        $this->assertDatabaseHas('inspection_details', [
            'checklist_id' => $customSelectId,
            'checklist_name_snapshot' => 'Kondisi kemasan segel',
            'result' => 'fail',
            'response_value' => 'Segel tidak ada',
            'notes' => null,
            'manual_value' => null,
        ]);
        $this->assertDatabaseHas('inspections', [
            'item_id' => $itemId,
            'result_status' => 'rejected',
            'rejection_reason' => 'Kondisi kemasan segel',
            'qc_notes' => 'Segel perlu diperbaiki.',
        ]);
        $this->assertDatabaseHas('buyback_items', [
            'item_id' => $itemId,
            'item_status' => 'rejected',
        ]);

        $this->get(BuybackTransactionDetails::getUrl(['record' => $transactionId]))
            ->assertOk()
            ->assertSee('Kondisi kemasan segel')
            ->assertSee('Segel tidak ada')
            ->assertSee('Segel perlu diperbaiki.');
    }

    public function test_weight_measurement_defaults_to_matching_unless_mismatch_is_checked(): void
    {
        [$transactionId, , , $goldTypeId] = $this->createScannerTransaction(withProduct: true);
        $itemId = DB::table('buyback_items')->insertGetId([
            'transaction_id' => $transactionId,
            'gold_type_id' => $goldTypeId,
            'identification_method' => 'qr_link',
            'identification_code' => 'QC-VALIDATION-ITEM',
            'item_status' => 'pending',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        app(InspectionChecklistSeeder::class)->run();
        $bullionChecklistId = $this->checklistId($goldTypeId, 'BullionProtect');
        $weightChecklistId = $this->checklistId($goldTypeId, 'Berat Emas');
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $inspection = Livewire::withQueryParams([
            'transaction' => $transactionId,
            'item' => $itemId,
        ])
            ->test(InspectBuyback::class)
            ->assertSee('wire:key="qc-custom-item-'.$itemId.'-'.$bullionChecklistId.'"', false)
            ->assertSet("weightConditions.{$weightChecklistId}", 'matching')
            ->call('saveInspection', 'approved')
            ->assertHasErrors(["scaleValues.{$bullionChecklistId}" => 'required'])
            ->call('setChecklistValue', $bullionChecklistId, 'present')
            ->set("checklistValues.{$weightChecklistId}", '1.000')
            ->call('setWeightCondition', $weightChecklistId, 'matching')
            ->call('saveInspection')
            ->assertHasNoErrors();

        $confirmedScore = $inspection->instance()->recommendationScore();
        $inspection
            ->call('saveInspection', 'approved', $confirmedScore)
            ->assertHasNoErrors();

        $this->assertDatabaseHas('inspections', [
            'item_id' => $itemId,
            'result_status' => 'approved',
        ]);
    }

    public function test_inspection_rejects_an_item_when_bullion_protect_fails_and_keeps_the_finding(): void
    {
        [$transactionId, , , $goldTypeId] = $this->createScannerTransaction(withProduct: true);
        DB::table('buyback_transactions')
            ->where('transaction_id', $transactionId)
            ->update(['expected_item_count' => 1]);
        $itemId = DB::table('buyback_items')->insertGetId([
            'transaction_id' => $transactionId,
            'gold_type_id' => $goldTypeId,
            'identification_method' => 'qr_link',
            'identification_code' => 'QC-REJECT-ITEM',
            'item_status' => 'pending',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        app(InspectionChecklistSeeder::class)->run();
        $bullionChecklistId = $this->checklistId($goldTypeId, 'BullionProtect');
        $weightChecklistId = $this->checklistId($goldTypeId, 'Berat Emas');
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $inspection = Livewire::withQueryParams([
            'transaction' => $transactionId,
            'item' => $itemId,
        ])
            ->test(InspectBuyback::class)
            ->call('setChecklistValue', $bullionChecklistId, 'missing')
            ->set("checklistNotes.{$bullionChecklistId}", 'BullionProtect tidak ditemukan')
            ->set('qcNotes', 'BullionProtect tidak ditemukan.')
            ->set("checklistValues.{$weightChecklistId}", '1.000')
            ->call('setWeightCondition', $weightChecklistId, 'matching')
            ->assertSee('Penilaian Pemeriksaan')
            ->assertSee('Hasil Pemeriksaan')
            ->assertDontSee('Ringkasan checklist QC')
            ->assertDontSee('Rekomendasi nilai QC')
            ->call('saveInspection')
            ->assertHasNoErrors();

        $confirmedScore = $inspection->instance()->recommendationScore();
        $inspection
            ->call('saveInspection', 'rejected', $confirmedScore)
            ->assertHasNoErrors();

        $this->assertDatabaseHas('inspections', [
            'item_id' => $itemId,
            'result_status' => 'rejected',
            'rejection_reason' => 'BullionProtect: BullionProtect tidak ditemukan',
        ]);
        $this->assertDatabaseHas('inspection_details', [
            'checklist_name_snapshot' => 'BullionProtect',
            'result' => 'fail',
            'notes' => 'BullionProtect tidak ditemukan',
        ]);
        $this->assertDatabaseHas('buyback_items', [
            'item_id' => $itemId,
            'item_status' => 'rejected',
        ]);

        $this->get(BuybackTransactionDetails::getUrl(['record' => $transactionId]))
            ->assertOk()
            ->assertSee('Ditolak')
            ->assertSee('BullionProtect tidak ditemukan');

        $this->get(CompleteBuyback::getUrl(['transaction' => $transactionId]))
            ->assertOk()
            ->assertSee('keputusan akhir sudah ditetapkan oleh petugas');

        Livewire::withQueryParams(['transaction' => $transactionId])
            ->test(CompleteBuyback::class)
            ->call('completeTransaction');

        $this->assertDatabaseHas('buyback_transactions', [
            'transaction_id' => $transactionId,
            'transaction_status' => 'completed',
        ]);

        $this->get('/admin/buyback-transactions')
            ->assertOk()
            ->assertDontSee('BB-20261019-SCAN-001');

        $this->get('/admin/buyback-items')
            ->assertOk()
            ->assertSee('1 barang ditolak');
    }

    public function test_item_with_another_failed_checklist_is_rejected_and_can_proceed_to_completion(): void
    {
        [$transactionId, , , $goldTypeId] = $this->createScannerTransaction(withProduct: true);
        DB::table('buyback_transactions')
            ->where('transaction_id', $transactionId)
            ->update(['expected_item_count' => 1]);
        $itemId = DB::table('buyback_items')->insertGetId([
            'transaction_id' => $transactionId,
            'gold_type_id' => $goldTypeId,
            'identification_method' => 'qr_link',
            'identification_code' => 'QC-OTHER-FAILURE',
            'item_status' => 'pending',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        app(InspectionChecklistSeeder::class)->run();
        DB::table('inspection_checklists')->insert([
            'gold_type_id' => $goldTypeId,
            'checklist_name' => 'Kondisi kemasan',
            'description' => 'Pastikan kemasan dalam kondisi baik.',
            'input_type' => 'checkbox',
            'is_required' => true,
            'display_order' => 15,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $bullionChecklistId = $this->checklistId($goldTypeId, 'BullionProtect');
        $weightChecklistId = $this->checklistId($goldTypeId, 'Berat Emas');
        $packagingChecklistId = $this->checklistId($goldTypeId, 'Kondisi kemasan');
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $inspection = Livewire::withQueryParams([
            'transaction' => $transactionId,
            'item' => $itemId,
        ])
            ->test(InspectBuyback::class)
            ->set("checklistValues.{$bullionChecklistId}", 'present')
            ->set("checklistValues.{$weightChecklistId}", '1.000')
            ->set("weightConditions.{$weightChecklistId}", 'matching')
            ->set("checklistValues.{$packagingChecklistId}", false)
            ->call('saveInspection')
            ->assertHasNoErrors();

        $confirmedScore = $inspection->instance()->recommendationScore();
        $inspection
            ->call('saveInspection', 'rejected', $confirmedScore)
            ->assertHasNoErrors();

        $this->get(CompleteBuyback::getUrl(['transaction' => $transactionId]))
            ->assertOk()
            ->assertSee('keputusan akhir sudah ditetapkan oleh petugas');

        $this->assertDatabaseHas('inspections', [
            'item_id' => $itemId,
            'result_status' => 'rejected',
            'rejection_reason' => 'Kondisi kemasan',
        ]);
        $this->assertDatabaseHas('buyback_items', [
            'item_id' => $itemId,
            'item_status' => 'rejected',
        ]);

        $this->assertDatabaseHas('buyback_transactions', [
            'transaction_id' => $transactionId,
            'transaction_status' => 'received',
        ]);

        Livewire::withQueryParams(['transaction' => $transactionId])
            ->test(CompleteBuyback::class)
            ->call('completeTransaction');

        $this->assertDatabaseHas('buyback_transactions', [
            'transaction_id' => $transactionId,
            'transaction_status' => 'completed',
        ]);
    }

    public function test_qc_approval_choice_controls_status_even_when_a_checklist_fails(): void
    {
        [$transactionId, , , $goldTypeId] = $this->createScannerTransaction(withProduct: true);
        $itemId = DB::table('buyback_items')->insertGetId([
            'transaction_id' => $transactionId,
            'gold_type_id' => $goldTypeId,
            'identification_method' => 'qr_link',
            'identification_code' => 'QC-APPROVED-WITH-FINDING',
            'item_status' => 'pending',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        app(InspectionChecklistSeeder::class)->run();
        $packagingChecklistId = DB::table('inspection_checklists')->insertGetId([
            'gold_type_id' => $goldTypeId,
            'checklist_name' => 'Kondisi kemasan',
            'input_type' => 'checkbox',
            'is_required' => true,
            'display_order' => 15,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ], 'checklist_id');
        $bullionChecklistId = $this->checklistId($goldTypeId, 'BullionProtect');
        $weightChecklistId = $this->checklistId($goldTypeId, 'Berat Emas');
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $inspection = Livewire::withQueryParams([
            'transaction' => $transactionId,
            'item' => $itemId,
        ])
            ->test(InspectBuyback::class)
            ->set("checklistValues.{$bullionChecklistId}", 'present')
            ->set("checklistValues.{$weightChecklistId}", '1.000')
            ->set("weightConditions.{$weightChecklistId}", 'matching')
            ->set("checklistValues.{$packagingChecklistId}", false)
            ->call('saveInspection')
            ->assertHasNoErrors();

        $confirmedScore = $inspection->instance()->recommendationScore();
        $inspection
            ->call('saveInspection', 'approved', $confirmedScore)
            ->assertHasNoErrors();

        $this->assertDatabaseHas('inspections', [
            'item_id' => $itemId,
            'result_status' => 'approved',
            'rejection_reason' => null,
        ]);
        $this->assertDatabaseHas('buyback_items', [
            'item_id' => $itemId,
            'item_status' => 'approved',
        ]);
        $this->assertDatabaseHas('inspection_details', [
            'checklist_id' => $packagingChecklistId,
            'result' => 'fail',
        ]);
    }

    public function test_inspection_page_forbids_users_without_inspection_permission(): void
    {
        [$transactionId, , , $goldTypeId] = $this->createScannerTransaction(withProduct: true);
        $itemId = DB::table('buyback_items')->insertGetId([
            'transaction_id' => $transactionId,
            'gold_type_id' => $goldTypeId,
            'identification_method' => 'qr_link',
            'identification_code' => 'QC-FORBIDDEN-ITEM',
            'item_status' => 'pending',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $user = User::query()->where('email', 'panel-active@example.test')->firstOrFail();
        $role = AccessRole::findOrCreate('Read Only Test', 'web');
        $role->syncPermissions(['dashboard.view']);
        $user->syncRoles($role);
        $this->actingAs($user);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $this->get(InspectBuyback::getUrl([
            'transaction' => $transactionId,
            'item' => $itemId,
        ]))->assertForbidden();
    }

    public function test_user_with_buyback_inspection_permission_can_access_inspection_page(): void
    {
        [$transactionId, , , $goldTypeId] = $this->createScannerTransaction(withProduct: true);
        $itemId = DB::table('buyback_items')->insertGetId([
            'transaction_id' => $transactionId,
            'gold_type_id' => $goldTypeId,
            'identification_method' => 'qr_link',
            'identification_code' => 'QC-ALLOWED-ITEM',
            'item_status' => 'pending',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $user = User::query()->where('email', 'panel-active@example.test')->firstOrFail();
        $role = AccessRole::findOrCreate('QC Inspector Access Test', 'web');
        $role->syncPermissions(['buyback.inspect']);
        $user->syncRoles($role);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $this->actingAs($user)
            ->get(InspectBuyback::getUrl([
                'transaction' => $transactionId,
                'item' => $itemId,
            ]))
            ->assertOk()
            ->assertSee('Pemeriksaan Emas');
    }

    public function test_qr_scanning_stays_on_verification_until_the_item_target_is_reached(): void
    {
        [$transactionId, , , $goldTypeId] = $this->createScannerTransaction(withProduct: true);
        app(GoldTypeSeeder::class)->run();
        DB::table('buyback_transactions')
            ->where('transaction_id', $transactionId)
            ->update([
                'gold_type_id' => $goldTypeId,
                'expected_item_count' => 2,
            ]);

        config([
            'services.qrem.url' => 'https://qremasku.hrta-dev.com/api/get/item/by_link',
            'services.qrem.username' => 'testAPI',
            'services.qrem.api_key' => 'test-api-key',
        ]);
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
                        'produk_nama' => 'EmasKU - 0.25 gr, BSI, Regular, Green',
                        'collection' => 'Custom Bullion',
                        'series' => 'Custom',
                        'sku' => 'GBCLK-25B002/01-99',
                        'kode_item_core' => '86811250007-1',
                        'kadar' => '99.99',
                        'keaslian' => 'Asli',
                    ],
                ],
            ]),
        ]);

        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $component = Livewire::withQueryParams(['transaction' => $transactionId])
            ->test(VerifyBuyback::class)
            ->set('barcodeInput', 'https://q.hrta-dev.com/2qrvUEOX')
            ->call('scanManual')
            ->assertNoRedirect()
            ->assertSet('qresWasVerified', true)
            ->assertSet('verifiedGoldInfo.source_type', 'manual_link')
            ->assertSet('verifiedGoldInfo.purity', '99.99')
            ->assertSet('verifiedGoldInfo.authenticity', 'Asli')
            ->assertSee('1 dari 2 barang');

        $component->call('verifyQR', 'q.hrta-dev.com/QR-SECOND-ITEM');

        $itemId = (int) DB::table('buyback_items')
            ->where('transaction_id', $transactionId)
            ->where('qr_link_snapshot', 'q.hrta-dev.com/QR-SECOND-ITEM')
            ->value('item_id');

        $component
            ->assertRedirect(InspectBuyback::getUrl([
                'transaction' => $transactionId,
                'item' => $itemId,
            ]))
            ->assertSet('qresWasVerified', true)
            ->assertSet('barcodeWasRecognized', true)
            ->assertSet('verifiedGoldInfo.source_type', 'camera')
            ->assertSet('verifiedGoldInfo.product_name', 'EmasKU - 0.25 gr, BSI, Regular, Green');

        Http::assertSent(fn (ClientRequest $request): bool => $request->method() === 'POST'
            && $request->url() === 'https://qremasku.hrta-dev.com/api/get/item/by_link'
            && $request->hasHeader('Content-Type', 'application/x-www-form-urlencoded')
            && $request->data()['link'] === 'q.hrta-dev.com/2qrvUEOX');
        Http::assertNotSent(fn (ClientRequest $request): bool => str_contains($request->url(), '/view/'));

        $this->assertDatabaseHas('buyback_items', [
            'transaction_id' => $transactionId,
            'identification_method' => 'qr_link',
            'identification_code' => '86811250007-1',
            'qr_link_snapshot' => 'q.hrta-dev.com/2qrvUEOX',
            'production_code_snapshot' => 'BDRCeMuKl',
            'sku_snapshot' => 'GBCLK-25B002/01-99',
            'weight_snapshot' => '0.250',
            'authenticity_snapshot' => 'Asli',
            'purity_snapshot' => null,
            'item_status' => 'pending',
        ]);
        $this->assertDatabaseHas('buyback_items', [
            'transaction_id' => $transactionId,
            'qr_link_snapshot' => 'q.hrta-dev.com/QR-SECOND-ITEM',
            'item_status' => 'pending',
        ]);
    }

    public function test_hardware_scanner_mode_redirects_to_qc_when_qr_reaches_item_target(): void
    {
        [$transactionId, , , $goldTypeId] = $this->createScannerTransaction(withProduct: true);
        DB::table('buyback_transactions')
            ->where('transaction_id', $transactionId)
            ->update([
                'gold_type_id' => null,
                'expected_item_count' => 2,
            ]);
        $now = now();
        $microMintedId = DB::table('gold_types')->insertGetId([
            'type_name' => 'Micro Minted',
            'status' => 'active',
            'created_at' => $now,
            'updated_at' => $now,
        ], 'gold_type_id');
        $kilobarId = DB::table('gold_types')->insertGetId([
            'type_name' => 'Kilobar',
            'status' => 'active',
            'created_at' => $now,
            'updated_at' => $now,
        ], 'gold_type_id');
        DB::table('buyback_transaction_type_targets')->insert([
            [
                'transaction_id' => $transactionId,
                'gold_type_id' => $microMintedId,
                'quantity' => 1,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'transaction_id' => $transactionId,
                'gold_type_id' => $kilobarId,
                'quantity' => 1,
                'created_at' => $now,
                'updated_at' => $now,
            ],
        ]);
        config([
            'services.qrem.url' => 'https://qremasku.hrta-dev.com/api/get/item/by_link',
            'services.qrem.username' => 'testAPI',
            'services.qrem.api_key' => 'test-api-key',
        ]);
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
                        'produk_nama' => 'EmasKU 0.25 gr',
                        'kode_item_core' => '86811250007-1',
                    ],
                ],
            ]),
        ]);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $verification = Livewire::withQueryParams(['transaction' => $transactionId])
            ->test(VerifyBuyback::class)
            ->call('scanBarcode', 'q.hrta-dev.com/2qrvUEOX', 'hardware')
            ->assertSet('scanMode', 'hardware')
            ->assertSet('qresWasVerified', true)
            ->assertSet('verifiedGoldInfo.source_type', 'usb');

        $itemId = (int) DB::table('buyback_items')
            ->where('transaction_id', $transactionId)
            ->value('item_id');

        $verification->assertRedirect(InspectBuyback::getUrl([
            'transaction' => $transactionId,
            'item' => $itemId,
            'scan_mode' => 'hardware',
        ]));

        $this->assertDatabaseHas('buyback_items', [
            'transaction_id' => $transactionId,
            'gold_type_id' => $microMintedId,
            'identification_method' => 'qr_link',
            'qr_link_snapshot' => 'q.hrta-dev.com/2qrvUEOX',
            'item_status' => 'pending',
        ]);
    }

    public function test_different_qr_links_are_saved_as_separate_items_when_qrem_returns_same_core_code(): void
    {
        [$transactionId, , , $goldTypeId] = $this->createScannerTransaction(withProduct: true);
        app(GoldTypeSeeder::class)->run();
        DB::table('buyback_transactions')
            ->where('transaction_id', $transactionId)
            ->update([
                'gold_type_id' => $goldTypeId,
                'expected_item_count' => 2,
            ]);
        config([
            'services.qrem.url' => 'https://qremasku.hrta-dev.com/api/get/item/by_link',
            'services.qrem.username' => 'testAPI',
            'services.qrem.api_key' => 'test-api-key',
        ]);
        Http::preventStrayRequests();
        Http::fake([
            'qremasku.hrta-dev.com/api/get/item/by_link' => Http::response([
                'status' => '200',
                'message' => 'Success',
                'data' => [
                    'item_qr' => [
                        'kode_item_core' => 'CORE-SHARED-001',
                        'kode_produksi' => 'PROD-SHARED-001',
                        'gramasi' => '0.25',
                        'produk_nama' => 'EmasKU 0.25 gr',
                    ],
                ],
            ]),
        ]);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        Livewire::withQueryParams(['transaction' => $transactionId])
            ->test(VerifyBuyback::class)
            ->call('verifyQR', 'q.hrta-dev.com/QR-FIRST-001')
            ->assertSet('qresWasVerified', true)
            ->assertNoRedirect();

        Livewire::withQueryParams(['transaction' => $transactionId])
            ->test(VerifyBuyback::class)
            ->call('verifyQR', 'q.hrta-dev.com/QR-SECOND-002')
            ->assertSet('qresWasVerified', true)
            ->assertRedirect(InspectBuyback::getUrl([
                'transaction' => $transactionId,
                'item' => DB::table('buyback_items')->where('qr_link_snapshot', 'q.hrta-dev.com/QR-SECOND-002')->value('item_id'),
            ]));

        $this->assertDatabaseCount('buyback_items', 2);
        $this->assertDatabaseHas('buyback_items', [
            'transaction_id' => $transactionId,
            'identification_code' => 'CORE-SHARED-001',
            'qr_link_snapshot' => 'q.hrta-dev.com/QR-FIRST-001',
        ]);
        $this->assertDatabaseHas('buyback_items', [
            'transaction_id' => $transactionId,
            'identification_code' => 'CORE-SHARED-001',
            'qr_link_snapshot' => 'q.hrta-dev.com/QR-SECOND-002',
        ]);
    }

    public function test_scanning_the_same_qr_link_again_is_rejected(): void
    {
        [$transactionId, , , $goldTypeId] = $this->createScannerTransaction(withProduct: true);
        DB::table('buyback_transactions')
            ->where('transaction_id', $transactionId)
            ->update([
                'gold_type_id' => $goldTypeId,
                'expected_item_count' => 2,
            ]);
        config([
            'services.qrem.url' => 'https://qremasku.hrta-dev.com/api/get/item/by_link',
            'services.qrem.username' => 'testAPI',
            'services.qrem.api_key' => 'test-api-key',
        ]);
        Http::preventStrayRequests();
        Http::fake([
            'qremasku.hrta-dev.com/api/get/item/by_link' => Http::response([
                'status' => '200',
                'message' => 'Success',
                'data' => [
                    'item_qr' => [
                        'kode_item_core' => 'CORE-SHARED-001',
                        'produk_nama' => 'EmasKU 0.25 gr',
                    ],
                ],
            ]),
        ]);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        Livewire::withQueryParams(['transaction' => $transactionId])
            ->test(VerifyBuyback::class)
            ->call('verifyQR', 'https://q.hrta-dev.com/QR-SAME-001')
            ->assertSet('qresWasVerified', true)
            ->assertNoRedirect();

        Livewire::withQueryParams(['transaction' => $transactionId])
            ->test(VerifyBuyback::class)
            ->call('verifyQR', 'q.hrta-dev.com/QR-SAME-001')
            ->assertSet('qresWasVerified', false)
            ->assertSet('qresStatus', 'QR q.hrta-dev.com/QR-SAME-001 sudah ada di transaksi ini.');

        Http::assertSentCount(1);
        $this->assertDatabaseCount('buyback_items', 1);
    }

    public function test_scanning_a_qr_after_expected_item_count_does_not_call_qrem(): void
    {
        [$transactionId, , , $goldTypeId] = $this->createScannerTransaction(withProduct: true);
        DB::table('buyback_transactions')
            ->where('transaction_id', $transactionId)
            ->update([
                'gold_type_id' => $goldTypeId,
                'expected_item_count' => 1,
            ]);
        DB::table('buyback_items')->insert([
            'transaction_id' => $transactionId,
            'gold_type_id' => $goldTypeId,
            'identification_method' => 'barcode',
            'identification_code' => 'ALREADY-SCANNED-001',
            'item_status' => 'pending',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        config([
            'services.qrem.url' => 'https://qremasku.hrta-dev.com/api/get/item/by_link',
            'services.qrem.username' => 'testAPI',
            'services.qrem.api_key' => 'test-api-key',
        ]);
        Http::preventStrayRequests();
        Http::fake([
            'qremasku.hrta-dev.com/api/get/item/by_link' => Http::response(['status' => '200']),
        ]);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        Livewire::withQueryParams(['transaction' => $transactionId])
            ->test(VerifyBuyback::class)
            ->call('verifyQR', 'q.hrta-dev.com/another-item')
            ->assertSet('qresWasVerified', false)
            ->assertSet('qresStatus', 'Jumlah barang yang dipindai sudah mencapai target transaksi.');

        Http::assertNothingSent();
        $this->assertDatabaseCount('buyback_items', 1);
    }

    public function test_scanning_qr_without_api_key_shows_configuration_error_without_request(): void
    {
        [$transactionId] = $this->createScannerTransaction();

        config([
            'services.qrem.url' => 'https://qremasku.hrta-dev.com/api/get/item/by_link',
            'services.qrem.username' => 'testAPI',
            'services.qrem.api_key' => null,
        ]);
        Http::preventStrayRequests();
        Http::fake();

        Filament::setCurrentPanel(Filament::getPanel('admin'));

        Livewire::withQueryParams(['transaction' => $transactionId])
            ->test(VerifyBuyback::class)
            ->call('verifyQR', 'q.hrta-dev.com/2qrvUEOX')
            ->assertSet(
                'qresStatus',
                'API key QREM belum diatur. Isi QREM_API_KEY di .env lalu jalankan php artisan config:clear.',
            )
            ->assertSet('qresWasVerified', false);

        Http::assertNothingSent();
        $this->assertDatabaseCount('buyback_items', 0);
    }

    public function test_scanning_qr_when_qrem_is_unreachable_shows_a_helpful_verification_error(): void
    {
        [$transactionId] = $this->createScannerTransaction();

        config([
            'services.qrem.url' => 'https://qremasku.hrta-dev.com/api/get/item/by_link',
            'services.qrem.username' => 'testAPI',
            'services.qrem.api_key' => 'test-api-key',
        ]);
        Http::preventStrayRequests();
        Http::fake([
            'qremasku.hrta-dev.com/api/get/item/by_link' => Http::failedConnection(),
        ]);

        Filament::setCurrentPanel(Filament::getPanel('admin'));

        Livewire::withQueryParams(['transaction' => $transactionId])
            ->test(VerifyBuyback::class)
            ->call('verifyQR', 'q.hrta-dev.com/2qrvUEOX')
            ->assertSet(
                'qresStatus',
                'Periksa kembali QR yang dimasukkan. Jika QR sudah benar, periksa koneksi server lalu coba lagi.',
            )
            ->assertSet('qresWasVerified', false)
            ->assertDispatched('sweet-alert', fn (string $event, array $params): bool => $params['title'] === 'QR tidak dapat diverifikasi'
                && $params['text'] === 'Periksa kembali QR yang dimasukkan. Jika QR sudah benar, periksa koneksi server lalu coba lagi.');

        Http::assertSent(fn (ClientRequest $request): bool => $request->method() === 'POST'
            && $request->url() === 'https://qremasku.hrta-dev.com/api/get/item/by_link');
        $this->assertDatabaseCount('buyback_items', 0);
    }

    public function test_scanning_an_unknown_qr_shows_a_clear_not_found_error(): void
    {
        [$transactionId] = $this->createScannerTransaction();
        config([
            'services.qrem.url' => 'https://qremasku.hrta-dev.com/api/get/item/by_link',
            'services.qrem.username' => 'testAPI',
            'services.qrem.api_key' => 'test-api-key',
        ]);
        Http::preventStrayRequests();
        Http::fake([
            'qremasku.hrta-dev.com/api/get/item/by_link' => Http::response([
                'status' => '404',
                'message' => 'Item not found',
            ], 404),
        ]);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        Livewire::withQueryParams(['transaction' => $transactionId])
            ->test(VerifyBuyback::class)
            ->call('verifyQR', 'q.hrta-dev.com/QR-SALAH')
            ->assertSet('qresStatus', 'QR code tidak ditemukan. Pastikan QR yang dimasukkan benar.')
            ->assertSet('qresWasVerified', false)
            ->assertDispatched('sweet-alert', fn (string $event, array $params): bool => $params['title'] === 'QR tidak ditemukan'
                && $params['text'] === 'QR code tidak ditemukan. Pastikan QR yang dimasukkan benar.');

        $this->assertDatabaseCount('buyback_items', 0);
    }

    public function test_scanning_qr_with_rejected_qrem_credentials_shows_authentication_error(): void
    {
        [$transactionId] = $this->createScannerTransaction();
        config([
            'services.qrem.url' => 'https://qremasku.hrta-dev.com/api/get/item/by_link',
            'services.qrem.username' => 'testAPI',
            'services.qrem.api_key' => 'test-api-key',
        ]);
        Http::preventStrayRequests();
        Http::fake([
            'qremasku.hrta-dev.com/api/get/item/by_link' => Http::response([
                'status' => '401',
                'message' => 'api_key=must-not-be-shown',
            ], 401),
        ]);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        Livewire::withQueryParams(['transaction' => $transactionId])
            ->test(VerifyBuyback::class)
            ->call('verifyQR', 'q.hrta-dev.com/QR-AUTH-ERROR')
            ->assertSet('qresStatus', 'Kredensial layanan verifikasi QR ditolak. Hubungi administrator.')
            ->assertDontSee('must-not-be-shown')
            ->assertSet('qresWasVerified', false);

        $this->assertDatabaseCount('buyback_items', 0);
    }

    public function test_scanning_qr_outside_reception_target_shows_a_clear_target_error(): void
    {
        [$transactionId, , , $goldTypeId] = $this->createScannerTransaction(withProduct: true);
        DB::table('buyback_transactions')
            ->where('transaction_id', $transactionId)
            ->update(['expected_item_count' => 1]);
        DB::table('buyback_transaction_type_targets')->insert([
            'transaction_id' => $transactionId,
            'gold_type_id' => $goldTypeId,
            'quantity' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        config([
            'services.qrem.url' => 'https://qremasku.hrta-dev.com/api/get/item/by_link',
            'services.qrem.username' => 'testAPI',
            'services.qrem.api_key' => 'test-api-key',
        ]);
        Http::preventStrayRequests();
        Http::fake([
            'qremasku.hrta-dev.com/api/get/item/by_link' => Http::response([
                'status' => '200',
                'message' => 'Success',
                'data' => [
                    'item_qr' => [
                        'gramasi' => '0.25',
                        'produk_nama' => 'EmasKU 0.25 gr',
                    ],
                ],
            ]),
        ]);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        Livewire::withQueryParams(['transaction' => $transactionId])
            ->test(VerifyBuyback::class)
            ->call('verifyQR', 'q.hrta-dev.com/QR-DI-LUAR-TARGET')
            ->assertSet('qresStatus', 'Jenis atau berat pada QR ini tidak sesuai dengan target penerimaan, atau jumlah target untuk jenis tersebut sudah terpenuhi. Periksa kembali QR dan target barang.')
            ->assertSet('qresWasVerified', false)
            ->assertDispatched('sweet-alert', fn (string $event, array $params): bool => $params['title'] === 'QR tidak dapat ditambahkan');

        $this->assertDatabaseCount('buyback_items', 0);
    }

    public function test_usb_scanner_code_submitted_from_manual_input_adds_the_catalog_product(): void
    {
        [$transactionId, $barcode, $productId] = $this->createScannerTransaction(withProduct: true);

        Filament::setCurrentPanel(Filament::getPanel('admin'));

        Livewire::withQueryParams(['transaction' => $transactionId])
            ->test(VerifyBuyback::class)
            ->set('barcodeInput', $barcode)
            ->call('scanManual')
            ->assertHasNoErrors()
            ->assertSet('barcodeWasRecognized', true)
            ->assertSet('verifiedGoldInfo.source_type', 'manual_code');

        $this->assertDatabaseHas('buyback_items', [
            'transaction_id' => $transactionId,
            'gold_product_id' => $productId,
            'identification_code' => $barcode,
        ]);
    }

    public function test_unrecognized_barcode_does_not_add_a_transaction_item(): void
    {
        $transactionId = $this->createScannerTransaction();

        Filament::setCurrentPanel(Filament::getPanel('admin'));

        Livewire::withQueryParams(['transaction' => $transactionId])
            ->test(VerifyBuyback::class)
            ->call('scanBarcode', 'UNKNOWN-001')
            ->assertSet('scanStatus', 'Barcode UNKNOWN-001 tidak ditemukan di katalog produk Micro Goldbar atau Small Goldbar.')
            ->assertSet('barcodeWasRecognized', false)
            ->assertDontSee('Pengecekan manual')
            ->assertDontSee('Konfirmasi Identitas &amp; Lanjut QC', false);

        $this->assertDatabaseCount('buyback_items', 0);
        $this->assertDatabaseHas('buyback_transactions', [
            'transaction_id' => $transactionId,
            'expected_item_count' => 0,
            'transaction_status' => 'received',
        ]);
    }

    public function test_scanned_item_type_is_determined_by_its_weight(): void
    {
        [$transactionId, $barcode, $productId, $mintedId] = $this->createScannerTransaction(withProduct: true);
        $now = now();
        $microMintedId = DB::table('gold_types')->insertGetId([
            'type_name' => 'Micro Minted',
            'status' => 'active',
            'created_at' => $now,
            'updated_at' => $now,
        ], 'gold_type_id');
        $kilobarId = DB::table('gold_types')->insertGetId([
            'type_name' => 'Kilobar',
            'status' => 'active',
            'created_at' => $now,
            'updated_at' => $now,
        ], 'gold_type_id');
        DB::table('buyback_transactions')
            ->where('transaction_id', $transactionId)
            ->update(['expected_item_count' => 1]);
        DB::table('buyback_transaction_type_targets')->insert([
            [
                'transaction_id' => $transactionId,
                'gold_type_id' => $mintedId,
                'quantity' => 1,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'transaction_id' => $transactionId,
                'gold_type_id' => $microMintedId,
                'quantity' => 1,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'transaction_id' => $transactionId,
                'gold_type_id' => $kilobarId,
                'quantity' => 1,
                'created_at' => $now,
                'updated_at' => $now,
            ],
        ]);

        $transaction = BuybackTransaction::query()->findOrFail($transactionId);
        foreach ([
            ['weight' => 0.1, 'gold_type_id' => $microMintedId],
            ['weight' => 0.25, 'gold_type_id' => $microMintedId],
            ['weight' => 0.5, 'gold_type_id' => $mintedId],
            ['weight' => 100, 'gold_type_id' => $mintedId],
            ['weight' => 125, 'gold_type_id' => $kilobarId],
            ['weight' => 1000, 'gold_type_id' => $kilobarId],
        ] as $case) {
            $this->assertSame(
                $case['gold_type_id'],
                $transaction->resolveGoldTypeIdForNextScannedItem(weight: $case['weight']),
            );
        }
        $this->assertNull($transaction->resolveGoldTypeIdForNextScannedItem(weight: 0.099));
        $this->assertNull($transaction->resolveGoldTypeIdForNextScannedItem(weight: 0.251));
        $this->assertNull($transaction->resolveGoldTypeIdForNextScannedItem(weight: 0.499));
        $this->assertNull($transaction->resolveGoldTypeIdForNextScannedItem(weight: 100.001));
        $this->assertNull($transaction->resolveGoldTypeIdForNextScannedItem(weight: 124.999));
        $this->assertNull($transaction->resolveGoldTypeIdForNextScannedItem(weight: 1000.001));

        DB::table('gold_products')
            ->where('gold_product_id', $productId)
            ->update(['weight' => '0.250']);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        Livewire::withQueryParams(['transaction' => $transactionId])
            ->test(VerifyBuyback::class)
            ->call('scanBarcode', $barcode)
            ->assertSet('barcodeWasRecognized', true)
            ->assertSet('scanStatus', "Barcode {$barcode} dikenali — Micro Goldbar.");

        $this->assertDatabaseHas('buyback_items', [
            'transaction_id' => $transactionId,
            'gold_product_id' => $productId,
            'gold_type_id' => $microMintedId,
            'weight_snapshot' => '0.250',
        ]);

        DB::table('buyback_items')->insert([
            'transaction_id' => $transactionId,
            'gold_type_id' => $mintedId,
            'identification_method' => 'barcode',
            'identification_code' => 'LEGACY-MINTED-0.250',
            'weight_snapshot' => '0.250',
            'item_status' => 'pending',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        Livewire::withQueryParams(['transaction' => $transactionId])
            ->test(VerifyBuyback::class)
            ->assertSeeInOrder([
                'LEGACY-MINTED-0.250',
                'Micro Goldbar',
                '0,250 g',
            ])
            ->assertDontSee('LEGACY-MINTED-0.250</strong> Minted', false);
    }

    public function test_scan_page_accepts_minted_and_micro_minted_but_not_kilobar(): void
    {
        [$transactionId, , , $mintedId] = $this->createScannerTransaction(withProduct: true);
        $now = now();
        $microMintedId = DB::table('gold_types')->insertGetId([
            'type_name' => 'Micro Minted',
            'status' => 'active',
            'created_at' => $now,
            'updated_at' => $now,
        ], 'gold_type_id');
        $kilobarId = DB::table('gold_types')->insertGetId([
            'type_name' => 'Kilobar',
            'status' => 'active',
            'created_at' => $now,
            'updated_at' => $now,
        ], 'gold_type_id');
        DB::table('buyback_transactions')
            ->where('transaction_id', $transactionId)
            ->update(['expected_item_count' => 3, 'gold_type_id' => null]);
        DB::table('buyback_transaction_type_targets')->insert([
            [
                'transaction_id' => $transactionId,
                'gold_type_id' => $mintedId,
                'quantity' => 1,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'transaction_id' => $transactionId,
                'gold_type_id' => $microMintedId,
                'quantity' => 1,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'transaction_id' => $transactionId,
                'gold_type_id' => $kilobarId,
                'quantity' => 1,
                'created_at' => $now,
                'updated_at' => $now,
            ],
        ]);
        $microMintedBarcode = '8997215001843';
        $kilobarBarcode = '8997215001844';
        foreach ([
            [$microMintedId, $microMintedBarcode, 'PROD-MICRO-001'],
            [$kilobarId, $kilobarBarcode, 'PROD-KILOBAR-001'],
        ] as [$goldTypeId, $barcode, $productionCode]) {
            DB::table('gold_products')->insert([
                'gold_type_id' => $goldTypeId,
                'barcode_value' => $barcode,
                'production_code' => $productionCode,
                'status' => 'active',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        Filament::setCurrentPanel(Filament::getPanel('admin'));

        Livewire::withQueryParams(['transaction' => $transactionId])
            ->test(VerifyBuyback::class)
            ->call('scanBarcode', '8997215001842', 'hardware')
            ->assertNoRedirect()
            ->assertSet('barcodeWasRecognized', true);
        $this->assertSame(
            $microMintedId,
            BuybackTransaction::query()->findOrFail($transactionId)->resolveGoldTypeIdForNextScannedItem(),
        );

        Livewire::withQueryParams(['transaction' => $transactionId])
            ->test(VerifyBuyback::class)
            ->call('scanBarcode', $microMintedBarcode, 'hardware')
            ->assertRedirect(InspectBuyback::getUrl([
                'transaction' => $transactionId,
                'item' => DB::table('buyback_items')
                    ->where('transaction_id', $transactionId)
                    ->where('identification_code', $microMintedBarcode)
                    ->value('item_id'),
                'scan_mode' => 'hardware',
            ]))
            ->assertSet('barcodeWasRecognized', true);

        Livewire::withQueryParams(['transaction' => $transactionId])
            ->test(VerifyBuyback::class)
            ->call('scanBarcode', $kilobarBarcode, 'hardware')
            ->assertSet('barcodeWasRecognized', false)
            ->assertSee('QR terdeteksi sebagai Goldbar, tetapi jenis ini tidak sesuai dengan target penerimaan atau jumlah targetnya sudah terpenuhi. Periksa kembali QR dan target barang.')
            ->assertDispatched('sweet-alert', fn (string $event, array $params): bool => $params['title'] === 'QR tidak dapat ditambahkan');

        $this->assertDatabaseCount('buyback_items', 2);
        $this->assertDatabaseHas('buyback_items', [
            'transaction_id' => $transactionId,
            'gold_type_id' => $mintedId,
            'identification_code' => '8997215001842',
        ]);
        $this->assertDatabaseHas('buyback_items', [
            'transaction_id' => $transactionId,
            'gold_type_id' => $microMintedId,
            'identification_code' => $microMintedBarcode,
        ]);
    }

    public function test_manual_code_lookup_controls_remain_hidden(): void
    {
        $transactionId = $this->createScannerTransaction();

        Filament::setCurrentPanel(Filament::getPanel('admin'));

        Livewire::withQueryParams(['transaction' => $transactionId])
            ->test(VerifyBuyback::class)
            ->assertDontSee('Verifikasi QR Code')
            ->assertSee('Kembali ke dashboard')
            ->assertSee('<section hidden', false)
            ->call('toggleManualCodeInput')
            ->assertSet('manualCodeInputVisible', true)
            ->assertSee('<section hidden', false);
    }

    public function test_manual_production_code_lookup_is_explicitly_unsupported_without_qrem_request(): void
    {
        [$transactionId] = $this->createScannerTransaction();
        Http::preventStrayRequests();
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        Livewire::withQueryParams(['transaction' => $transactionId])
            ->test(VerifyBuyback::class)
            ->set('qresStatus', 'hasil lama')
            ->set('qresWasVerified', true)
            ->call('scanManual', 'BDRCeMuKl', 1)
            ->assertSet('qresStatus', 'Pencarian kode produksi belum didukung oleh kontrak API QREM.')
            ->assertSet('qresWasVerified', false)
            ->assertSet('verifiedGoldInfo', null)
            ->assertDispatched('sweet-alert', fn (string $event, array $params): bool => $params['title'] === 'Pencarian kode belum didukung');

        Http::assertNothingSent();
        $this->assertDatabaseCount('buyback_items', 0);
    }

    public function test_stale_manual_lookup_request_cannot_replace_the_latest_result(): void
    {
        [$transactionId] = $this->createScannerTransaction();
        Http::preventStrayRequests();
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        Livewire::withQueryParams(['transaction' => $transactionId])
            ->test(VerifyBuyback::class)
            ->call('scanManual', 'BDRCeMuKl', 2)
            ->set('qresStatus', 'hasil terbaru')
            ->set('qresWasVerified', false)
            ->call('scanManual', '2qrvUEOX', 1)
            ->assertSet('qresStatus', 'hasil terbaru')
            ->assertSet('verificationRequestToken', 2);

        Http::assertNothingSent();
        $this->assertDatabaseCount('buyback_items', 0);
    }

    public function test_invalid_manual_lookup_is_rejected_before_making_an_http_request(): void
    {
        [$transactionId] = $this->createScannerTransaction();
        Http::preventStrayRequests();
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        Livewire::withQueryParams(['transaction' => $transactionId])
            ->test(VerifyBuyback::class)
            ->call('scanManual', '', 1)
            ->assertHasErrors('barcodeInput')
            ->assertSet('verificationRequestToken', 1);

        Livewire::withQueryParams(['transaction' => $transactionId])
            ->test(VerifyBuyback::class)
            ->call('scanManual', 'has spaces', 1)
            ->assertHasErrors('barcodeInput');

        Http::assertNothingSent();
    }

    public function test_duplicate_barcode_is_not_added_twice_to_one_transaction(): void
    {
        [$transactionId, $barcode] = $this->createScannerTransaction(withProduct: true);

        Filament::setCurrentPanel(Filament::getPanel('admin'));

        Livewire::withQueryParams(['transaction' => $transactionId])
            ->test(VerifyBuyback::class)
            ->call('scanBarcode', $barcode)
            ->assertNoRedirect();

        Livewire::withQueryParams(['transaction' => $transactionId])
            ->test(VerifyBuyback::class)
            ->call('scanBarcode', $barcode)
            ->assertSet('scanStatus', "Barcode {$barcode} sudah ada di transaksi ini.")
            ->assertSet('barcodeWasRecognized', false);

        $this->assertDatabaseCount('buyback_items', 1);
        $this->assertDatabaseHas('buyback_transactions', [
            'transaction_id' => $transactionId,
            'expected_item_count' => 0,
        ]);
    }

    public function test_verification_page_rejects_an_invalid_transaction_query_parameter(): void
    {
        $this->signIn();

        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $this->get('/admin/verifikasi-buyback')
            ->assertNotFound();
    }

    public function test_reception_form_requires_channel_and_letter_number_before_saving(): void
    {
        $user = $this->signIn();
        $goldTypeIds = $this->createSupportedReceptionGoldTypes();

        Filament::setCurrentPanel(Filament::getPanel('admin'));

        Livewire::test(ReceiveBuybackTransaction::class)
            ->fillForm([
                'department_id' => $user->department_id,
                'channel_id' => null,
                'letter_number' => null,
                'item_type_targets' => [[
                    'quantity' => null,
                    'gold_type_id' => null,
                ]],
            ])
            ->call('save')
            ->assertHasFormErrors([
                'channel_id' => 'required',
                'letter_number' => 'required',
                'item_type_targets.0.quantity' => 'required',
                'item_type_targets.0.gold_type_id' => 'required',
            ]);

        $this->assertDatabaseCount('buyback_transactions', 0);
    }

    public function test_reception_form_rejects_duplicate_letter_numbers_after_trimming_and_case_folding(): void
    {
        $user = $this->signIn();
        $goldTypeIds = $this->createSupportedReceptionGoldTypes();
        $now = now();
        $channelId = DB::table('channels')->insertGetId([
            'channel_name' => 'BSI',
            'status' => 'active',
            'created_at' => $now,
            'updated_at' => $now,
        ], 'channel_id');
        $this->assignChannelToDepartment($channelId, (int) $user->department_id);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        Livewire::test(ReceiveBuybackTransaction::class)
            ->fillForm([
                'department_id' => $user->department_id,
                'channel_id' => $channelId,
                'received_date' => '2026-10-19',
                'letter_number' => 'BSI/BB/DUPLICATE-001',
                'item_type_targets' => [[
                    'quantity' => 1,
                    'gold_type_id' => $goldTypeIds['minted'],
                ]],
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        Livewire::test(ReceiveBuybackTransaction::class)
            ->fillForm([
                'department_id' => $user->department_id,
                'channel_id' => $channelId,
                'received_date' => '2026-10-19',
                'letter_number' => '  bsi/bb/duplicate-001  ',
                'item_type_targets' => [[
                    'quantity' => 1,
                    'gold_type_id' => $goldTypeIds['minted'],
                ]],
            ])
            ->call('save')
            ->assertHasFormErrors(['letter_number']);

        $this->assertDatabaseCount('buyback_transactions', 1);
    }

    public function test_reception_form_rejects_a_zero_item_count(): void
    {
        $user = $this->signIn();

        $now = now();
        $channelId = DB::table('channels')->insertGetId([
            'channel_name' => 'BSI',
            'status' => 'active',
            'created_at' => $now,
            'updated_at' => $now,
        ], 'channel_id');
        $this->assignChannelToDepartment($channelId, (int) $user->department_id);
        $goldTypeId = DB::table('gold_types')->insertGetId([
            'type_name' => 'Minted',
            'status' => 'active',
            'created_at' => $now,
            'updated_at' => $now,
        ], 'gold_type_id');
        $this->createSupportedReceptionGoldTypes();
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        Livewire::test(ReceiveBuybackTransaction::class)
            ->fillForm([
                'department_id' => $user->department_id,
                'channel_id' => $channelId,
                'received_date' => '2026-10-19',
                'letter_number' => 'BSI/BB/INVALID-COUNT',
                'item_type_targets' => [[
                    'quantity' => 0,
                    'gold_type_id' => $goldTypeId,
                ]],
            ])
            ->call('save')
            ->assertHasFormErrors(['item_type_targets.0.quantity' => 'min']);

        $this->assertDatabaseCount('buyback_transactions', 0);
    }

    public function test_reception_form_saves_item_counts_by_gold_type(): void
    {
        $user = $this->signIn();
        $goldTypeIds = $this->createSupportedReceptionGoldTypes();
        $now = now();
        $channelId = DB::table('channels')->insertGetId([
            'channel_name' => 'BSI',
            'status' => 'active',
            'created_at' => $now,
            'updated_at' => $now,
        ], 'channel_id');
        $this->assignChannelToDepartment($channelId, (int) $user->department_id);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        Livewire::test(ReceiveBuybackTransaction::class)
            ->assertSee('Tambah tipe barang')
            ->fillForm([
                'department_id' => $user->department_id,
                'channel_id' => $channelId,
                'received_date' => '2026-10-19',
                'letter_number' => 'BSI/BB/MULTI-TYPE',
                'item_type_targets' => [
                    ['quantity' => 2, 'gold_type_id' => $goldTypeIds['minted']],
                    ['quantity' => 3, 'gold_type_id' => $goldTypeIds['micro minted']],
                    ['quantity' => 1, 'gold_type_id' => $goldTypeIds['kilobar']],
                ],
            ])
            ->assertSee('Hapus tipe barang')
            ->call('save')
            ->assertHasNoErrors();

        $transactionId = (int) DB::table('buyback_transactions')->value('transaction_id');

        $this->assertDatabaseHas('buyback_transactions', [
            'transaction_id' => $transactionId,
            'expected_item_count' => 6,
            'gold_type_id' => null,
            'department_id' => $user->department_id,
        ]);
        $this->assertDatabaseHas('buyback_transaction_type_targets', [
            'transaction_id' => $transactionId,
            'gold_type_id' => $goldTypeIds['minted'],
            'quantity' => 2,
        ]);
        $this->assertDatabaseHas('buyback_transaction_type_targets', [
            'transaction_id' => $transactionId,
            'gold_type_id' => $goldTypeIds['micro minted'],
            'quantity' => 3,
        ]);
        $this->assertDatabaseHas('buyback_transaction_type_targets', [
            'transaction_id' => $transactionId,
            'gold_type_id' => $goldTypeIds['kilobar'],
            'quantity' => 1,
        ]);
    }

    public function test_transaction_resource_does_not_offer_creation_or_a_create_route(): void
    {
        $user = $this->createUser('active');
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $this->actingAs($user)
            ->get('/admin/buyback-transactions')
            ->assertOk()
            ->assertDontSee('New buyback transaction')
            ->assertDontSee('Create buyback transaction');

        $this->get('/admin/buyback-transactions/create')->assertNotFound();
    }

    private function createUser(string $status): User
    {
        $now = now();
        $department = Department::query()->firstOrCreate(
            ['department_name' => 'Operations'],
            ['status' => 'active'],
        );
        $role = Role::query()->firstOrCreate(
            ['role_name' => 'Administrator'],
            ['status' => 'active'],
        );

        if (! AccessPermission::query()->exists()) {
            app(PermissionRoleSeeder::class)->run();
        }

        $user = User::query()->create([
            'department_id' => $department->department_id,
            'role_id' => $role->role_id,
            'full_name' => 'Panel Test User',
            'email' => "panel-{$status}@example.test",
            'password_hash' => 'test-password',
            'status' => $status,
        ]);

        $user->assignRole('Administrator');

        return $user;
    }

    private function createDashboardTransaction(
        User $creator,
        int $channelId,
        string $number,
        string $status,
    ): BuybackTransaction {
        $now = now();
        $transactionId = DB::table('buyback_transactions')->insertGetId([
            'transaction_number' => $number,
            'channel_id' => $channelId,
            'created_by' => $creator->user_id,
            'received_date' => $now->toDateString(),
            'letter_number' => "LETTER-{$number}",
            'expected_item_count' => 1,
            'transaction_status' => $status,
            'created_at' => $now,
            'updated_at' => $now,
        ], 'transaction_id');

        return BuybackTransaction::query()->findOrFail($transactionId);
    }

    private function signIn(): User
    {
        $user = User::query()->where('email', 'panel-active@example.test')->first()
            ?? $this->createUser('active');

        $this->actingAs($user);

        return $user;
    }

    private function assignChannelToDepartment(int $channelId, int $departmentId, string $status = 'active'): void
    {
        DB::table('channel_department')->insert([
            'channel_id' => $channelId,
            'department_id' => $departmentId,
            'status' => $status,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function checklistId(int $goldTypeId, string $checklistName): int
    {
        return (int) DB::table('inspection_checklists')
            ->where('gold_type_id', $goldTypeId)
            ->where('checklist_name', $checklistName)
            ->value('checklist_id');
    }

    /**
     * @return array{0: User, 1: int, 2: int, 3: int}
     */
    private function createTransactionWithApprovedAndPendingItems(User $user): void
    {
        $now = now();
        $channelId = DB::table('channels')->insertGetId([
            'channel_name' => 'Retail',
            'status' => 'active',
            'created_at' => $now,
            'updated_at' => $now,
        ], 'channel_id');
        $goldTypeId = DB::table('gold_types')->insertGetId([
            'type_name' => 'Ring',
            'status' => 'active',
            'created_at' => $now,
            'updated_at' => $now,
        ], 'gold_type_id');
        $transactionId = DB::table('buyback_transactions')->insertGetId([
            'transaction_number' => 'BB-20261015-001',
            'channel_id' => $channelId,
            'created_by' => $user->user_id,
            'received_date' => '2026-10-15',
            'letter_number' => 'LETTER-001',
            'expected_item_count' => 2,
            'transaction_status' => 'completed',
            'created_at' => $now,
            'updated_at' => $now,
        ], 'transaction_id');
        $approvedItemId = DB::table('buyback_items')->insertGetId([
            'transaction_id' => $transactionId,
            'gold_type_id' => $goldTypeId,
            'identification_method' => 'barcode',
            'identification_code' => 'RING-001',
            'weight_snapshot' => '10.500',
            'item_status' => 'approved',
            'created_at' => $now,
            'updated_at' => $now,
        ], 'item_id');
        DB::table('buyback_items')->insert([
            'transaction_id' => $transactionId,
            'gold_type_id' => $goldTypeId,
            'identification_method' => 'barcode',
            'identification_code' => 'RING-002',
            'weight_snapshot' => '5.250',
            'item_status' => 'pending',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $rejectedItemId = DB::table('buyback_items')->insertGetId([
            'transaction_id' => $transactionId,
            'gold_type_id' => $goldTypeId,
            'identification_method' => 'barcode',
            'identification_code' => 'RING-003',
            'weight_snapshot' => '2.500',
            'item_status' => 'rejected',
            'created_at' => $now,
            'updated_at' => $now,
        ], 'item_id');
        DB::table('inspections')->insert([
            'item_id' => $approvedItemId,
            'inspected_by' => $user->user_id,
            'result_status' => 'approved',
            'inspected_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        DB::table('inspections')->insert([
            'item_id' => $rejectedItemId,
            'inspected_by' => $user->user_id,
            'result_status' => 'rejected',
            'inspected_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    /**
     * @return array{0: int, 1?: string, 2?: int, 3?: int}
     */
    private function createScannerTransaction(bool $withProduct = false): array
    {
        $this->signIn();

        $now = now();
        $channelId = DB::table('channels')->insertGetId([
            'channel_name' => 'BSI',
            'status' => 'active',
            'created_at' => $now,
            'updated_at' => $now,
        ], 'channel_id');
        $transactionId = DB::table('buyback_transactions')->insertGetId([
            'transaction_number' => 'BB-20261019-SCAN-001',
            'channel_id' => $channelId,
            'created_by' => null,
            'received_date' => '2026-10-19',
            'letter_number' => 'BSI/BB/SCAN-001',
            'expected_item_count' => 0,
            'transaction_status' => 'received',
            'created_at' => $now,
            'updated_at' => $now,
        ], 'transaction_id');

        if (! $withProduct) {
            return [$transactionId];
        }

        $goldTypeId = DB::table('gold_types')->insertGetId([
            'type_name' => 'Minted',
            'status' => 'active',
            'created_at' => $now,
            'updated_at' => $now,
        ], 'gold_type_id');
        $barcode = '8997215001842';
        $productId = DB::table('gold_products')->insertGetId([
            'gold_type_id' => $goldTypeId,
            'barcode_value' => $barcode,
            'production_code' => 'PROD-SCAN-001',
            'ema_code' => 'EMA-SCAN-001',
            'weight' => '12.500',
            'authenticity_status' => 'Minted',
            'status' => 'active',
            'created_at' => $now,
            'updated_at' => $now,
        ], 'gold_product_id');

        return [$transactionId, $barcode, $productId, $goldTypeId];
    }

    /**
     * @return array{minted: int, 'micro minted': int, kilobar: int}
     */
    private function createSupportedReceptionGoldTypes(): array
    {
        $goldTypeIds = [];
        $now = now();

        foreach ([
            'minted' => 'Minted',
            'micro minted' => 'Micro Minted',
            'kilobar' => 'Kilobar',
        ] as $key => $name) {
            $goldTypeIds[$key] = DB::table('gold_types')
                ->whereRaw('LOWER(type_name) = ?', [$key])
                ->value('gold_type_id');

            if ($goldTypeIds[$key] === null) {
                $goldTypeIds[$key] = DB::table('gold_types')->insertGetId([
                    'type_name' => $name,
                    'status' => 'active',
                    'minimum_weight' => match ($key) {
                        'micro minted' => 0.1,
                        'minted' => 0.5,
                        'kilobar' => 125,
                    },
                    'maximum_weight' => match ($key) {
                        'micro minted' => 0.25,
                        'minted' => 100,
                        'kilobar' => 1000,
                    },
                    'created_at' => $now,
                    'updated_at' => $now,
                ], 'gold_type_id');
            }

            $goldTypeIds[$key] = (int) $goldTypeIds[$key];
        }

        return $goldTypeIds;
    }
}
