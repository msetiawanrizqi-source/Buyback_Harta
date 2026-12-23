<?php

namespace App\Filament\Resources;

use App\Filament\Resources\Concerns\AuthorizesFilamentResource;
use App\Filament\Resources\RoleResource\Pages;
use App\Models\AccessPermission;
use App\Models\AccessRole;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Section;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables\Actions\DeleteAction;
use Filament\Tables\Actions\EditAction;
use Filament\Tables\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class RoleResource extends Resource
{
    use AuthorizesFilamentResource;

    protected static string $permissionPrefix = 'roles';

    protected static ?string $model = AccessRole::class;

    protected static ?string $navigationIcon = 'heroicon-o-shield-check';

    protected static ?string $navigationGroup = 'Manajemen Akses';

    protected static ?string $navigationLabel = 'Role';

    protected static ?int $navigationSort = 2;

    /**
     * @return array<string, array{label: string, description: string, prefixes: array<int, string>}>
     */
    public static function permissionCategories(): array
    {
        return [
            'dashboard' => [
                'label' => 'Dashboard',
                'description' => 'Akses ringkasan informasi dan aktivitas.',
                'prefixes' => ['dashboard.'],
            ],
            'buyback' => [
                'label' => 'Operasional Buyback',
                'description' => 'Akses transaksi dan barang, termasuk pemeriksaan QC, detail bobot per barang, serta receipt buyback.',
                'prefixes' => ['transactions.', 'items.', 'buyback.receive', 'buyback.scan', 'buyback.inspect', 'buyback.complete'],
            ],
            'master_data' => [
                'label' => 'Data Master',
                'description' => 'Kelola channel, partner, jenis emas, checklist pemeriksaan, rekomendasi QC, dan konfigurasi printer.',
                'prefixes' => [
                    'channels.',
                    'partners.',
                    'gold-types.',
                    'printers.',
                    'inspection.checklists.manage',
                    'inspection.recommendations.',
                ],
            ],
            'access_management' => [
                'label' => 'Manajemen Akses',
                'description' => 'Kelola pengguna, departemen, role, dan hak akses.',
                'prefixes' => ['departments.', 'users.', 'roles.'],
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function permissionOptionsForCategory(string $category): array
    {
        $categoryDefinition = static::permissionCategories()[$category] ?? null;

        if ($categoryDefinition === null) {
            return [];
        }

        $currentUser = auth()->user();

        if ($currentUser === null) {
            return [];
        }

        $assignablePermissionNames = $currentUser->getAllPermissions()->pluck('name');

        return AccessPermission::query()
            ->where('guard_name', 'web')
            ->where('name', 'not like', '%.delete')
            ->whereIn('name', $assignablePermissionNames)
            ->orderBy('display_name')
            ->get(['name', 'display_name'])
            ->filter(fn (AccessPermission $permission): bool => collect($categoryDefinition['prefixes'])
                ->contains(fn (string $prefix): bool => static::permissionMatchesPrefix($permission, $prefix)))
            ->mapWithKeys(fn (AccessPermission $permission): array => [
                $permission->name => $permission->display_name ?? $permission->name,
            ])
            ->all();
    }

    /**
     * @return array<string, array<string, string>>
     */
    private static function allPermissionOptionsByCategory(): array
    {
        $permissions = AccessPermission::query()
            ->where('guard_name', 'web')
            ->where('name', 'not like', '%.delete')
            ->orderBy('display_name')
            ->get(['name', 'display_name']);

        $optionsByCategory = collect(static::permissionCategories())
            ->mapWithKeys(fn (array $category, string $key): array => [
                $key => $permissions
                    ->filter(fn (AccessPermission $permission): bool => collect($category['prefixes'])
                        ->contains(fn (string $prefix): bool => static::permissionMatchesPrefix($permission, $prefix)))
                    ->mapWithKeys(fn (AccessPermission $permission): array => [
                        $permission->name => $permission->display_name ?? $permission->name,
                    ])
                    ->all(),
            ]);

        $categorizedPermissionNames = $optionsByCategory
            ->flatMap(fn (array $options): array => array_keys($options))
            ->values();
        $otherPermissions = $permissions
            ->reject(fn (AccessPermission $permission): bool => $categorizedPermissionNames->contains($permission->name))
            ->mapWithKeys(fn (AccessPermission $permission): array => [
                $permission->name => $permission->display_name ?? $permission->name,
            ])
            ->all();

        if ($otherPermissions !== []) {
            $optionsByCategory->put('other', $otherPermissions);
        }

        return $optionsByCategory->all();
    }

    private static function permissionMatchesPrefix(AccessPermission $permission, string $prefix): bool
    {
        return str_ends_with($prefix, '.')
            ? str_starts_with($permission->name, $prefix)
            : $permission->name === $prefix;
    }

    public static function canDelete(Model $record): bool
    {
        return auth()->user()?->isAdministrator() === true
            && $record instanceof AccessRole
            && $record->canBeDeleted();
    }

    public static function canDeleteAny(): bool
    {
        return auth()->user()?->isAdministrator() ?? false;
    }

    /**
     * @param  array<string, array<int, string>>  $selections
     * @return array<int, string>
     */
    public static function selectedPermissionNames(array $selections): array
    {
        $selectedNames = collect($selections)
            ->flatten()
            ->filter(fn (mixed $name): bool => is_string($name) && ! str_ends_with($name, '.delete'))
            ->unique()
            ->values();
        $assignableNames = auth()->user()?->getAllPermissions()->pluck('name') ?? collect();

        return $selectedNames
            ->intersect($assignableNames)
            ->values()
            ->all();
    }

    /**
     * @return array<string, array<int, string>>
     */
    public static function permissionSelectionsForRole(AccessRole $role): array
    {
        $existingNames = $role->permissions()->pluck('name');

        return collect(static::permissionCategories())
            ->mapWithKeys(fn (array $category, string $key): array => [
                $key => collect(static::permissionOptionsForCategory($key))
                    ->keys()
                    ->intersect($existingNames)
                    ->values()
                    ->all(),
            ])
            ->all();
    }

    /**
     * @param  array<int, string>  $selectedNames
     */
    public static function syncSelectedPermissions(AccessRole $role, array $selectedNames): void
    {
        $assignableNames = auth()->user()?->getAllPermissions()->pluck('name') ?? collect();
        $existingNames = $role->permissions()->pluck('name');
        $preservedNames = $existingNames
            ->diff($assignableNames)
            ->merge($existingNames->filter(fn (string $name): bool => str_ends_with($name, '.delete')));
        $permittedSelections = collect($selectedNames)
            ->intersect($assignableNames)
            ->reject(fn (string $name): bool => str_ends_with($name, '.delete'));

        $role->syncPermissions($preservedNames->merge($permittedSelections)->unique()->values()->all());
    }

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Section::make('Data role')
                    ->columns(2)
                    ->schema([
                        TextInput::make('name')
                            ->label('Nama role')
                            ->maxLength(255)
                            ->unique(ignoreRecord: true)
                            ->required(),
                        TextInput::make('guard_name')
                            ->default('web')
                            ->required()
                            ->hidden(),
                        Select::make('status')
                            ->label('Status')
                            ->options([
                                'active' => 'Aktif',
                                'inactive' => 'Nonaktif',
                            ])
                            ->default('active')
                            ->required(),
                        Textarea::make('description')
                            ->label('Deskripsi')
                            ->maxLength(255)
                            ->columnSpanFull(),
                    ]),
                Section::make('Hak akses')
                    ->description('Pilih kategori untuk melihat izinnya. Kamu hanya bisa memberikan izin yang kamu miliki.')
                    ->columns([
                        'default' => 1,
                        'xl' => 2,
                    ])
                    ->schema(collect(static::permissionCategories())
                        ->map(fn (array $category, string $key): Section => Section::make($category['label'])
                            ->description($category['description'])
                            ->schema([
                                CheckboxList::make("permission_groups.{$key}")
                                    ->label('Izin')
                                    ->options(fn (): array => static::permissionOptionsForCategory($key))
                                    ->searchable()
                                    ->bulkToggleable()
                                    ->columns(2),
                            ])
                            ->visible(fn (): bool => static::permissionOptionsForCategory($key) !== [])
                            ->collapsible()
                            ->collapsed())
                        ->values()
                        ->all())
                    ->columnSpanFull(),
            ]);
    }

    public static function table(Table $table): Table
    {
        $permissionOptionsByCategory = static::allPermissionOptionsByCategory();

        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query
                ->withCount(['users', 'permissions'])
                ->with('permissions'))
            ->columns([
                TextColumn::make('name')
                    ->label('Nama role')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('description')
                    ->label('Deskripsi')
                    ->limit(60)
                    ->placeholder('-'),
                TextColumn::make('users_count')
                    ->label('Pengguna')
                    ->numeric(),
                TextColumn::make('permissions_count')
                    ->label('Hak akses')
                    ->numeric(),
                TextColumn::make('status')
                    ->label('Status')
                    ->badge(),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->options([
                        'active' => 'Aktif',
                        'inactive' => 'Nonaktif',
                    ]),
            ])
            ->actions([
                ViewAction::make()
                    ->form([
                        Section::make('Data role')
                            ->columns(2)
                            ->schema([
                                TextInput::make('name')
                                    ->label('Nama role')
                                    ->disabled(),
                                TextInput::make('status')
                                    ->label('Status')
                                    ->disabled(),
                                Textarea::make('description')
                                    ->label('Deskripsi')
                                    ->disabled()
                                    ->columnSpanFull(),
                            ]),
                        Section::make('Hak akses')
                            ->columns([
                                'default' => 1,
                                'xl' => 2,
                            ])
                            ->schema(collect($permissionOptionsByCategory)
                                ->map(fn (array $options, string $key): Section => Section::make(
                                    static::permissionCategories()[$key]['label'] ?? 'Izin lainnya',
                                )
                                    ->description(static::permissionCategories()[$key]['description'] ?? 'Izin lainnya.')
                                    ->schema([
                                        CheckboxList::make("view_permission_groups.{$key}")
                                            ->label('Izin')
                                            ->options($options)
                                            ->disabled()
                                            ->columns(2),
                                    ])
                                    ->collapsible()
                                    ->collapsed())
                                ->values()
                                ->all())
                            ->columnSpanFull(),
                    ])
                    ->mutateRecordDataUsing(function (array $data, AccessRole $record) use ($permissionOptionsByCategory): array {
                        $assignedPermissionNames = $record->permissions->pluck('name')->all();
                        $data['view_permission_groups'] = collect($permissionOptionsByCategory)
                            ->map(fn (array $options): array => array_values(array_intersect(
                                array_keys($options),
                                $assignedPermissionNames,
                            )))
                            ->all();

                        return $data;
                    }),
                EditAction::make(),
                DeleteAction::make()
                    ->visible(fn (AccessRole $record): bool => static::canDelete($record)),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListRoles::route('/'),
            'create' => Pages\CreateRole::route('/create'),
            'edit' => Pages\EditRole::route('/{record}/edit'),
        ];
    }
}
