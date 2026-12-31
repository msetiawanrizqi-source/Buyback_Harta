<?php

namespace App\Filament\Resources;

use App\Filament\Pages\BuybackTransactionDetails;
use App\Filament\Resources\BuybackItemResource\Pages;
use App\Filament\Resources\Concerns\AuthorizesFilamentResource;
use App\Filament\Resources\Concerns\ScopesBuybackTransactionsByDepartment;
use App\Models\BuybackTransaction;
use App\Models\Channel;
use App\Models\Department;
use App\Models\User;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Support\Enums\FontWeight;
use Filament\Tables\Actions\Action;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class BuybackItemResource extends Resource
{
    use AuthorizesFilamentResource;
    use ScopesBuybackTransactionsByDepartment;

    protected static string $permissionPrefix = 'items';

    protected static ?string $model = BuybackTransaction::class;

    protected static ?string $navigationIcon = 'heroicon-o-check-badge';

    protected static ?string $navigationGroup = 'Operasional';

    protected static ?string $navigationLabel = 'Buyback Selesai';

    protected static ?int $navigationSort = 2;

    protected static ?string $modelLabel = 'Transaksi Buyback Selesai';

    protected static ?string $pluralModelLabel = 'Transaksi Buyback Selesai';

    public static function form(Form $form): Form
    {
        return $form->schema([]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(
                fn (Builder $query): Builder => $query
                    ->with(['channel', 'department', 'creator.department'])
                    ->withCount([
                        'items',
                        'items as rejected_items_count' => fn (Builder $itemsQuery): Builder => $itemsQuery
                            ->where('item_status', 'rejected'),
                    ])
            )
            ->columns([
                TextColumn::make('transaction_number')
                    ->label('Nomor Transaksi')
                    ->weight(FontWeight::SemiBold)
                    ->placeholder('Belum dibuat')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('department_name')
                    ->label('Departemen')
                    ->state(fn (BuybackTransaction $record): ?string => $record->departmentNameForHistory())
                    ->placeholder('—')
                    ->visible(fn (): bool => static::isBuybackTransactionAdministrator()),
                TextColumn::make('channel_name_snapshot')
                    ->state(fn (BuybackTransaction $record): ?string => $record->channelNameForHistory())
                    ->label('Channel')
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query
                        ->channelNameMatches($search))
                    ->sortable(),
                TextColumn::make('creator.full_name')
                    ->label('Pelaksana')
                    ->searchable()
                    ->placeholder('—'),
                TextColumn::make('received_date')
                    ->label('Tanggal Penerimaan')
                    ->date('d M Y')
                    ->sortable(),
                TextColumn::make('letter_number')
                    ->label('Nomor Surat')
                    ->searchable(isIndividual: false, isGlobal: false),
                TextColumn::make('items_count')
                    ->label('Jumlah Barang')
                    ->state(fn (BuybackTransaction $record): int => $record->itemCountForDisplay())
                    ->numeric()
                    ->suffix(' barang'),
                TextColumn::make('transaction_status')
                    ->label('Status')
                    ->formatStateUsing(fn (?string $state): string => BuybackTransaction::transactionStatusLabel($state))
                    ->badge()
                    ->color('success'),
                TextColumn::make('rejected_items_count')
                    ->label('Catatan QC')
                    ->formatStateUsing(fn (int $state): ?string => $state > 0 ? "{$state} barang ditolak" : null)
                    ->placeholder('—')
                    ->badge()
                    ->color(fn (BuybackTransaction $record): string => (int) $record->rejected_items_count > 0
                        ? 'danger'
                        : 'gray'),
            ])
            ->filters([
                SelectFilter::make('department_id')
                    ->label('Departemen')
                    ->options(fn (): array => static::completedTransactionDepartmentOptions())
                    ->searchable()
                    ->preload()
                    ->visible(fn (): bool => static::isBuybackTransactionAdministrator())
                    ->query(function (Builder $query, array $data): Builder {
                        $departmentId = $data['value'] ?? null;

                        if (blank($departmentId)) {
                            return $query;
                        }

                        if (! array_key_exists((int) $departmentId, static::completedTransactionDepartmentOptions())) {
                            return $query->whereKey([]);
                        }

                        return static::filterBuybackTransactionsByDepartment($query, $departmentId);
                    }),
                SelectFilter::make('channel_id')
                    ->label('Channel')
                    ->options(fn (HasTable $livewire): array => static::completedTransactionChannelOptions($livewire))
                    ->searchable()
                    ->preload()
                    ->query(function (Builder $query, array $data, HasTable $livewire): Builder {
                        $channelId = $data['value'] ?? null;

                        if (blank($channelId)) {
                            return $query;
                        }

                        if (! array_key_exists((int) $channelId, static::completedTransactionChannelOptions($livewire))) {
                            return $query->whereKey([]);
                        }

                        return $query->where('channel_id', $channelId);
                    }),
                SelectFilter::make('created_by')
                    ->label('Pelaksana')
                    ->options(fn (HasTable $livewire): array => static::completedTransactionPerformerOptions($livewire))
                    ->searchable()
                    ->query(fn (Builder $query, array $data): Builder => blank($data['value'] ?? null)
                        ? $query
                        : $query->where('created_by', $data['value'])),
                Filter::make('received_date')
                    ->label('Tanggal')
                    ->form([
                        DatePicker::make('from')
                            ->label('Dari tanggal'),
                        DatePicker::make('until')
                            ->label('Sampai tanggal'),
                    ])
                    ->query(fn (Builder $query, array $data): Builder => $query
                        ->when(
                            $data['from'] ?? null,
                            fn (Builder $query, string $date): Builder => $query->whereDate('received_date', '>=', $date),
                        )
                        ->when(
                            $data['until'] ?? null,
                            fn (Builder $query, string $date): Builder => $query->whereDate('received_date', '<=', $date),
                        )),
            ])
            ->actionsColumnLabel('Detail')
            ->actions([
                Action::make('viewDetails')
                    ->label('Lihat detail')
                    ->icon('heroicon-o-eye')
                    ->visible(fn (): bool => auth()->user()?->can('dashboard.view')
                        || auth()->user()?->can('transactions.view'))
                    ->url(fn (BuybackTransaction $record): string => BuybackTransactionDetails::getUrl([
                        'record' => $record->getKey(),
                        'from' => 'completed',
                    ])),
            ])
            ->defaultSort(
                fn (Builder $query): Builder => $query
                    ->orderByDesc('received_date')
                    ->orderByDesc('transaction_id'),
            );
    }

    public static function getEloquentQuery(): Builder
    {
        return static::scopeBuybackTransactionsToDepartment(parent::getEloquentQuery())
            ->whereIn(
                'transaction_status',
                BuybackTransaction::TRANSACTION_STATUS_GROUPS['completed']['statuses'],
            );
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListBuybackItems::route('/'),
        ];
    }

    /**
     * @return array<int, string>
     */
    private static function completedTransactionDepartmentOptions(): array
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
                                ->whereIn("{$roleTable}.name", ['Admin', 'Administrator']))
                            ->whereDoesntHave('role', fn (Builder $roleQuery): Builder => $roleQuery
                                ->where('status', 'active')
                                ->whereIn('role_name', ['Admin', 'Administrator']));
                    });
            })
            ->orderBy('department_name')
            ->pluck('department_name', 'department_id')
            ->all();
    }

    /**
     * @return array<int, string>
     */
    private static function completedTransactionChannelOptions(HasTable $livewire): array
    {
        $departmentOptions = static::completedTransactionDepartmentOptions();

        if (static::isBuybackTransactionAdministrator()) {
            $selectedDepartmentId = $livewire->getTableFilterState('department_id')['value'] ?? null;

            if (filled($selectedDepartmentId)) {
                if (! array_key_exists((int) $selectedDepartmentId, $departmentOptions)) {
                    return [];
                }

                $departmentIds = [(int) $selectedDepartmentId];
            } else {
                $departmentIds = array_map('intval', array_keys($departmentOptions));
            }
        } else {
            $departmentId = auth()->user()?->department_id;

            if (blank($departmentId)) {
                return [];
            }

            $departmentIds = [(int) $departmentId];
        }

        if ($departmentIds === []) {
            return [];
        }

        return Channel::query()
            ->where('status', 'active')
            ->whereHas('departments', fn (Builder $query): Builder => $query
                ->whereIn('departments.department_id', $departmentIds)
                ->where('departments.status', 'active')
                ->where('channel_department.status', 'active'))
            ->orderBy('channel_name')
            ->pluck('channel_name', 'channel_id')
            ->all();
    }

    /**
     * @return array<int, string>
     */
    private static function completedTransactionPerformerOptions(HasTable $livewire): array
    {
        $transactions = static::getEloquentQuery();
        $departmentId = $livewire->getTableFilterState('department_id')['value'] ?? null;

        if (filled($departmentId)) {
            if (! array_key_exists((int) $departmentId, static::completedTransactionDepartmentOptions())) {
                return [];
            }

            $transactions = static::filterBuybackTransactionsByDepartment($transactions, $departmentId);
        }

        $channelId = $livewire->getTableFilterState('channel_id')['value'] ?? null;

        if (filled($channelId)) {
            if (! array_key_exists((int) $channelId, static::completedTransactionChannelOptions($livewire))) {
                return [];
            }

            $transactions->where('channel_id', $channelId);
        }

        return User::query()
            ->whereIn('user_id', $transactions->select('created_by')->distinct())
            ->orderBy('full_name')
            ->pluck('full_name', 'user_id')
            ->all();
    }
}
