<?php

namespace App\Filament\Resources;

use App\Filament\Resources\Concerns\AuthorizesFilamentResource;
use App\Filament\Resources\PartnerResource\Pages;
use App\Models\BuybackTransaction;
use App\Models\Channel;
use App\Models\ChannelDepartment;
use App\Models\Department;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Section;
use Filament\Forms\Components\Select;
use Filament\Forms\Form;
use Filament\Forms\Set;
use Filament\Resources\Resource;
use Filament\Tables\Actions\Action;
use Filament\Tables\Actions\DeleteAction;
use Filament\Tables\Actions\EditAction;
use Filament\Tables\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class PartnerResource extends Resource
{
    use AuthorizesFilamentResource;

    private const ADMINISTRATOR_ROLE_NAMES = ['Admin', 'Administrator'];

    protected static string $permissionPrefix = 'channels';

    protected static ?string $model = ChannelDepartment::class;

    protected static ?string $navigationIcon = 'heroicon-o-link';

    protected static ?string $navigationGroup = 'Data Master';

    protected static ?string $navigationLabel = 'Partner';

    protected static ?int $navigationSort = 4;

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Section::make('Penugasan partner')
                    ->columns(2)
                    ->schema([
                        Select::make('department_id')
                            ->label('Departemen')
                            ->relationship(
                                name: 'department',
                                titleAttribute: 'department_name',
                                modifyQueryUsing: fn (Builder $query): Builder => self::excludeAdministratorDepartments($query),
                            )
                            ->searchable()
                            ->preload()
                            ->disabled(fn (?ChannelDepartment $record): bool => $record !== null)
                            ->dehydrated()
                            ->rules(fn (): array => [
                                'bail',
                                'required',
                                'integer',
                                Rule::exists('departments', 'department_id'),
                                Rule::notIn(self::administratorDepartmentIds()),
                            ])
                            ->validationMessages([
                                'not_in' => 'Departemen ini memiliki user administrator dan tidak dapat digunakan untuk penugasan partner.',
                            ])
                            ->required(),
                        CheckboxList::make('channel_ids')
                            ->label('Partner (Channel)')
                            ->options(fn (): array => Channel::query()
                                ->orderBy('channel_name')
                                ->pluck('channel_name', 'channel_id')
                                ->all())
                            ->columns(2)
                            ->rules(['required', 'array', Rule::exists('channels', 'channel_id')])
                            ->required(),
                    ]),
            ]);
    }

    private static function excludeAdministratorDepartments(Builder $query): Builder
    {
        return $query->whereNotIn('departments.department_id', self::administratorDepartmentIds());
    }

    /**
     * @return array<int, int>
     */
    private static function administratorDepartmentIds(): array
    {
        $roleTable = config('permission.table_names.roles');

        return Department::query()
            ->whereHas('users')
            ->whereDoesntHave('users', function (Builder $usersQuery) use ($roleTable): void {
                $usersQuery
                    ->whereDoesntHave('roles', fn (Builder $rolesQuery): Builder => $rolesQuery
                        ->where("{$roleTable}.status", 'active')
                        ->whereIn("{$roleTable}.name", self::ADMINISTRATOR_ROLE_NAMES))
                    ->whereDoesntHave('role', fn (Builder $roleQuery): Builder => $roleQuery
                        ->where('status', 'active')
                        ->whereIn('role_name', self::ADMINISTRATOR_ROLE_NAMES));
            })
            ->pluck('department_id')
            ->all();
    }

    /**
     * @param  array<int, int|string>  $channelIds
     */
    public static function addDepartmentChannels(int $departmentId, array $channelIds): ChannelDepartment
    {
        return DB::transaction(function () use ($departmentId, $channelIds): ChannelDepartment {
            $department = Department::query()->findOrFail($departmentId);
            $syncData = self::departmentChannelSyncData($departmentId, $channelIds);

            $department->channels()->syncWithoutDetaching($syncData);

            return self::firstDepartmentChannel($departmentId, array_keys($syncData));
        });
    }

    /**
     * @param  array<int, int|string>  $channelIds
     */
    public static function syncDepartmentChannels(int $departmentId, array $channelIds): ChannelDepartment
    {
        return DB::transaction(function () use ($departmentId, $channelIds): ChannelDepartment {
            $department = Department::query()->findOrFail($departmentId);
            $syncData = self::departmentChannelSyncData($departmentId, $channelIds);
            $removedChannelIds = ChannelDepartment::query()
                ->where('department_id', $departmentId)
                ->whereNotIn('channel_id', array_keys($syncData))
                ->pluck('channel_id');

            if (
                $removedChannelIds->isNotEmpty()
                && BuybackTransaction::query()
                    ->where('department_id', $departmentId)
                    ->whereIn('channel_id', $removedChannelIds)
                    ->exists()
            ) {
                throw ValidationException::withMessages([
                    'channel_ids' => 'Partner yang sudah digunakan pada transaksi tidak dapat dihapus dari departemen.',
                ]);
            }

            $department->channels()->sync($syncData);

            return self::firstDepartmentChannel($departmentId, array_keys($syncData));
        });
    }

    public static function deleteDepartmentChannels(int $departmentId): void
    {
        if (! self::canDeleteDepartmentChannels($departmentId)) {
            throw ValidationException::withMessages([
                'record' => 'Penugasan partner sudah digunakan pada transaksi buyback sehingga tidak dapat dihapus.',
            ]);
        }

        ChannelDepartment::query()
            ->where('department_id', $departmentId)
            ->delete();
    }

    public static function canDeleteDepartmentChannels(int $departmentId): bool
    {
        return ! BuybackTransaction::query()
            ->where('department_id', $departmentId)
            ->exists();
    }

    public static function updateDepartmentChannelStatus(int $departmentId, int $channelId, string $status): void
    {
        ChannelDepartment::query()
            ->where('department_id', $departmentId)
            ->where('channel_id', $channelId)
            ->firstOrFail()
            ->update(['status' => $status]);
    }

    /**
     * @param  array<int, int|string>  $channelIds
     * @return array<int, array{status: string}>
     */
    private static function departmentChannelSyncData(int $departmentId, array $channelIds): array
    {
        $existingStatuses = ChannelDepartment::query()
            ->where('department_id', $departmentId)
            ->pluck('status', 'channel_id');

        return collect($channelIds)
            ->map(fn (int|string $channelId): int => (int) $channelId)
            ->unique()
            ->mapWithKeys(fn (int $channelId): array => [
                $channelId => ['status' => $existingStatuses->get($channelId, 'active')],
            ])
            ->all();
    }

    /**
     * @param  array<int, int>  $channelIds
     */
    private static function firstDepartmentChannel(int $departmentId, array $channelIds): ChannelDepartment
    {
        return ChannelDepartment::query()
            ->where('department_id', $departmentId)
            ->whereIn('channel_id', $channelIds)
            ->orderBy('id')
            ->firstOrFail();
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query
                ->whereIn(
                    'channel_department.id',
                    ChannelDepartment::query()
                        ->selectRaw('MIN(id)')
                        ->groupBy('department_id'),
                )
                ->addSelect([
                    'used_transactions_count' => BuybackTransaction::query()
                        ->selectRaw('COUNT(*)')
                        ->whereColumn('buyback_transactions.department_id', 'channel_department.department_id'),
                ])
                ->with(['department.channels']))
            ->columns([
                TextColumn::make('department.department_name')
                    ->label('Departemen')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('partner_channels')
                    ->label('Partner (Channel)')
                    ->state(fn (ChannelDepartment $record): array => $record->department->channels
                        ->sortBy('channel_id')
                        ->map(fn (Channel $channel): string => $channel->channel_name)
                        ->all())
                    ->badge()
                    ->color('gray')
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query
                        ->whereHas('department.channels', fn (Builder $query): Builder => $query
                            ->whereRaw('LOWER(channels.channel_name) LIKE ?', ['%'.mb_strtolower($search).'%']))),
                TextColumn::make('partner_statuses')
                    ->label('Status')
                    ->state(fn (ChannelDepartment $record): array => $record->department->channels
                        ->sortBy('channel_id')
                        ->map(fn (Channel $channel): string => $channel->pivot->status === 'active' ? 'Aktif' : 'Nonaktif')
                        ->all())
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'Aktif' => 'success',
                        'Nonaktif' => 'gray',
                        default => 'gray',
                    }),
                TextColumn::make('usage_status')
                    ->label('Penggunaan data')
                    ->state(fn (ChannelDepartment $record): string => (int) $record->used_transactions_count > 0
                        ? 'Sudah digunakan; tidak dapat dihapus.'
                        : 'Belum digunakan'),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label('Status penugasan')
                    ->options([
                        'active' => 'Aktif',
                        'inactive' => 'Nonaktif',
                    ])
                    ->query(fn (Builder $query, array $data): Builder => $query->when(
                        $data['value'] ?? null,
                        fn (Builder $query, string $status): Builder => $query->whereHas(
                            'department.channels',
                            fn (Builder $query): Builder => $query->where('channel_department.status', $status),
                        ),
                    )),
            ])
            ->actions([
                ViewAction::make()
                    ->mutateRecordDataUsing(fn (array $data, ChannelDepartment $record): array => [
                        ...$data,
                        'channel_ids' => $record->department->channels->sortBy('channel_id')->pluck('channel_id')->all(),
                    ]),
                EditAction::make(),
                Action::make('updatePartnerStatus')
                    ->label('Ubah status partner')
                    ->form([
                        Select::make('channel_id')
                            ->label('Partner (Channel)')
                            ->options(fn (ChannelDepartment $record): array => $record->department->channels
                                ->pluck('channel_name', 'channel_id')
                                ->all())
                            ->rules(fn (ChannelDepartment $record): array => [
                                'required',
                                Rule::exists('channel_department', 'channel_id')
                                    ->where('department_id', $record->department_id),
                            ])
                            ->live()
                            ->afterStateUpdated(function (mixed $state, Set $set, ChannelDepartment $record): void {
                                $status = $record->department->channels
                                    ->firstWhere('channel_id', (int) $state)
                                    ?->pivot
                                    ->status ?? 'active';

                                $set('status', $status);
                            })
                            ->required(),
                        Select::make('status')
                            ->label('Status penugasan')
                            ->options([
                                'active' => 'Aktif',
                                'inactive' => 'Nonaktif',
                            ])
                            ->default('active')
                            ->rules(['required', Rule::in(['active', 'inactive'])])
                            ->required(),
                    ])
                    ->fillForm(fn (ChannelDepartment $record): array => [
                        'channel_id' => $record->channel_id,
                        'status' => $record->status,
                    ])
                    ->action(fn (ChannelDepartment $record, array $data) => self::updateDepartmentChannelStatus(
                        $record->department_id,
                        (int) $data['channel_id'],
                        $data['status'],
                    )),
                DeleteAction::make()
                    ->visible(fn (ChannelDepartment $record): bool => (int) $record->used_transactions_count === 0)
                    ->action(fn (ChannelDepartment $record) => self::deleteDepartmentChannels($record->department_id)),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListPartners::route('/'),
            'create' => Pages\CreatePartner::route('/create'),
            'edit' => Pages\EditPartner::route('/{record}/edit'),
        ];
    }
}
