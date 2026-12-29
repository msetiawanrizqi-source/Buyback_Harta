<?php

namespace App\Filament\Resources;

use App\Filament\Pages\BuybackTransactionDetails;
use App\Filament\Pages\CompleteBuyback;
use App\Filament\Pages\InspectBuyback;
use App\Filament\Pages\VerifyBuyback;
use App\Filament\Resources\BuybackTransactionResource\Pages;
use App\Filament\Resources\Concerns\AuthorizesFilamentResource;
use App\Filament\Resources\Concerns\ScopesBuybackTransactionsByDepartment;
use App\Models\BuybackTransaction;
use App\Models\BuybackTransactionTypeTarget;
use App\Models\Channel;
use App\Models\Department;
use App\Models\User;
use Filament\Forms\Components\Actions\Action as FormAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Section;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Forms\Set;
use Filament\Resources\Resource;
use Filament\Support\Enums\FontWeight;
use Filament\Tables\Actions\Action;
use Filament\Tables\Actions\DeleteAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Component;

class BuybackTransactionResource extends Resource
{
    use AuthorizesFilamentResource;
    use ScopesBuybackTransactionsByDepartment;

    protected static string $permissionPrefix = 'transactions';

    protected static ?string $model = BuybackTransaction::class;

    protected static ?string $navigationIcon = 'heroicon-o-arrow-path-rounded-square';

    protected static ?string $navigationGroup = 'Operasional';

    protected static ?string $navigationLabel = 'Transaksi Buyback';

    protected static ?int $navigationSort = 1;

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Section::make('Informasi transaksi')
                    ->columns(2)
                    ->schema([
                        TextInput::make('transaction_number')
                            ->label('Nomor transaksi')
                            ->maxLength(50)
                            ->unique(ignoreRecord: true),
                        Select::make('channel_id')
                            ->label('Channel')
                            ->relationship('channel', 'channel_name')
                            ->searchable()
                            ->preload()
                            ->required(),
                        Select::make('created_by')
                            ->label('Pelaksana')
                            ->relationship('creator', 'full_name')
                            ->searchable()
                            ->nullable(),
                        DatePicker::make('received_date')
                            ->label('Tanggal penerimaan')
                            ->native(false)
                            ->required(),
                        TextInput::make('letter_number')
                            ->label('Nomor surat')
                            ->maxLength(100)
                            ->required(),
                        Select::make('transaction_status')
                            ->label('Status transaksi')
                            ->options(BuybackTransaction::transactionStatusFilterOptions())
                            ->default('draft')
                            ->required(),
                        Hidden::make('expected_item_count')
                            ->default(0)
                            ->required(),
                    ]),
                Section::make('Barang buyback')
                    ->schema([
                        Repeater::make('items')
                            ->label('Daftar barang')
                            ->relationship()
                            ->deleteAction(fn (FormAction $action): FormAction => $action
                                ->visible(fn (array $arguments, Repeater $component): bool => $component
                                    ->getCachedExistingRecords()
                                    ->get($arguments['item'] ?? '')?->canBeDeleted() ?? true))
                            ->defaultItems(0)
                            ->minItems(1)
                            ->columns(2)
                            ->live()
                            ->afterStateUpdated(function (?array $state, Set $set): void {
                                $set('expected_item_count', count($state ?? []));
                            })
                            ->schema([
                                Select::make('gold_type_id')
                                    ->label('Jenis emas')
                                    ->relationship('goldType', 'type_name')
                                    ->getOptionLabelFromRecordUsing(
                                        fn ($record): string => BuybackTransaction::goldTypeLabel(
                                            $record->type_name,
                                            null,
                                        ) ?? $record->type_name
                                    )
                                    ->searchable()
                                    ->preload()
                                    ->required(),
                                Select::make('gold_product_id')
                                    ->label('Produk emas')
                                    ->relationship('goldProduct', 'production_code')
                                    ->getOptionLabelFromRecordUsing(
                                        fn ($record): string => $record->production_code
                                            ?? $record->barcode_value
                                            ?? "Produk #{$record->gold_product_id}"
                                    )
                                    ->searchable(),
                                Select::make('identification_method')
                                    ->label('Metode identifikasi')
                                    ->options([
                                        'barcode' => 'Barcode',
                                        'production_code' => 'Kode produksi',
                                        'ema_code' => 'Kode EMA',
                                        'manual' => 'Manual',
                                    ])
                                    ->required(),
                                TextInput::make('identification_code')
                                    ->label('Kode identifikasi')
                                    ->maxLength(191)
                                    ->required(),
                                TextInput::make('production_code_snapshot')
                                    ->label('Snapshot kode produksi')
                                    ->maxLength(100),
                                TextInput::make('ema_code_snapshot')
                                    ->label('Snapshot kode EMA')
                                    ->maxLength(100),
                                TextInput::make('weight_snapshot')
                                    ->label('Berat (gram)')
                                    ->numeric()
                                    ->step(0.001)
                                    ->maxValue(999999999.999),
                                TextInput::make('authenticity_snapshot')
                                    ->label('Snapshot keaslian')
                                    ->maxLength(30),
                            ]),
                    ]),
            ]);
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
                        'items as uninspected_items_count' => fn (Builder $itemsQuery): Builder => $itemsQuery
                            ->whereDoesntHave('inspection'),
                    ])
                    ->withMin([
                        'items as next_uninspected_item_id' => fn (Builder $itemsQuery): Builder => $itemsQuery
                            ->whereDoesntHave('inspection'),
                    ], 'item_id')
            )
            ->columns([
                TextColumn::make('transaction_number')
                    ->label('Nomor Transaksi')
                    ->weight(FontWeight::SemiBold)
                    ->placeholder('Belum dibuat')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('department_name_snapshot')
                    ->label('Departemen')
                    ->state(fn (BuybackTransaction $record): ?string => $record->departmentNameForHistory())
                    ->placeholder('—')
                    ->visible(fn (): bool => static::isBuybackTransactionAdministrator()),
                TextColumn::make('channel_name_snapshot')
                    ->state(fn (BuybackTransaction $record): ?string => $record->channelNameForHistory())
                    ->label('Channel')
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query
                        ->where(function (Builder $query) use ($search): void {
                            $searchPattern = '%'.mb_strtolower($search).'%';

                            $query->whereRaw('LOWER(channel_name_snapshot) LIKE ?', [$searchPattern])
                                ->orWhereHas('channel', fn (Builder $channelQuery): Builder => $channelQuery
                                    ->whereRaw('LOWER(channels.channel_name) LIKE ?', [$searchPattern]));
                        }))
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
                    ->searchable(),
                TextColumn::make('items_count')
                    ->label('Jumlah Barang')
                    ->state(fn (BuybackTransaction $record): int => $record->itemCountForDisplay())
                    ->numeric()
                    ->suffix(' barang'),
                TextColumn::make('transaction_status')
                    ->label('Status')
                    ->formatStateUsing(fn (string $state): string => BuybackTransaction::transactionStatusLabel($state))
                    ->badge()
                    ->color(fn (BuybackTransaction $record): string => BuybackTransaction::transactionStatusColor(
                        $record->transaction_status,
                    )),
                TextColumn::make('workflow_delay')
                    ->label('Peringatan')
                    ->state(fn (BuybackTransaction $record): ?string => $record->isWorkflowStale()
                        ? 'Tertunda (>24 jam)'
                        : null)
                    ->placeholder('—')
                    ->badge()
                    ->color('danger'),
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
                Filter::make('stale')
                    ->label('Tertunda lebih dari 24 jam')
                    ->query(fn (Builder $query): Builder => $query->stale()),
                SelectFilter::make('department_id')
                    ->label('Departemen')
                    ->options(fn (): array => static::buybackDepartmentFilterOptions())
                    ->searchable()
                    ->preload()
                    ->visible(fn (): bool => static::isBuybackTransactionAdministrator())
                    ->modifyFormFieldUsing(fn (Select $field): Select => $field
                        ->live()
                        ->afterStateUpdated(function (Component $livewire): void {
                            $livewire->tableFilters['channel_id'] = ['value' => null];
                            $livewire->tableFilters['created_by'] = ['value' => null];
                        }))
                    ->query(function (Builder $query, array $data): Builder {
                        $departmentId = $data['value'] ?? null;

                        if (blank($departmentId)) {
                            return $query;
                        }

                        if (! array_key_exists((int) $departmentId, static::buybackDepartmentFilterOptions())) {
                            return $query->whereKey([]);
                        }

                        return static::filterBuybackTransactionsByDepartment($query, $departmentId);
                    }),
                SelectFilter::make('channel_id')
                    ->label('Channel')
                    ->options(fn (HasTable $livewire): array => static::buybackChannelFilterOptions($livewire))
                    ->searchable()
                    ->preload()
                    ->modifyFormFieldUsing(fn (Select $field): Select => $field
                        ->options(fn (Get $get): array => static::buybackChannelFilterOptionsForDepartment(
                            $get('tableFilters.department_id.value', true),
                        ))
                        ->live()
                        ->afterStateUpdated(function (Component $livewire): void {
                            $livewire->tableFilters['created_by'] = ['value' => null];
                        }))
                    ->query(function (Builder $query, array $data, HasTable $livewire): Builder {
                        $channelId = $data['value'] ?? null;

                        if (blank($channelId)) {
                            return $query;
                        }

                        if (! array_key_exists((int) $channelId, static::buybackChannelFilterOptions($livewire))) {
                            return $query->whereKey([]);
                        }

                        return $query->where('channel_id', $channelId);
                    }),
                SelectFilter::make('created_by')
                    ->label('Pelaksana')
                    ->options(fn (HasTable $livewire): array => static::buybackPerformerFilterOptions($livewire))
                    ->searchable()
                    ->modifyFormFieldUsing(fn (Select $field): Select => $field
                        ->options(fn (Get $get): array => static::buybackPerformerFilterOptionsForFilters(
                            $get('tableFilters.department_id.value', true),
                            $get('tableFilters.channel_id.value', true),
                        )))
                    ->query(fn (Builder $query, array $data): Builder => blank($data['value'] ?? null)
                        ? $query
                        : $query->where('created_by', $data['value'])),
                SelectFilter::make('transaction_status')
                    ->label('Status')
                    ->options(array_diff_key(
                        BuybackTransaction::transactionStatusFilterOptions(),
                        ['completed' => true],
                    ))
                    ->query(fn (Builder $query, array $data): Builder => $query->filterByTransactionStatus(
                        $data['value'] ?? null,
                    )),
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
                Action::make('continueInspection')
                    ->label('Lanjutkan')
                    ->icon('heroicon-o-arrow-right')
                    ->color('primary')
                    ->url(fn (BuybackTransaction $record): ?string => self::continuationUrl($record))
                    ->visible(fn (BuybackTransaction $record): bool => self::continuationUrl($record) !== null),
                Action::make('viewDetails')
                    ->label('Lihat detail')
                    ->icon('heroicon-o-eye')
                    ->url(fn (BuybackTransaction $record): string => BuybackTransactionDetails::getUrl([
                        'record' => $record->getKey(),
                        'from' => 'transactions',
                    ])),
                DeleteAction::make()
                    ->visible(fn (BuybackTransaction $record): bool => $record->canBeDeleted())
                    ->using(fn (BuybackTransaction $record): bool => $record->deleteIfUnused())
                    ->successNotificationTitle('Transaksi buyback berhasil dihapus'),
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
            ->whereNotIn(
                'transaction_status',
                BuybackTransaction::TRANSACTION_STATUS_GROUPS['completed']['statuses'],
            );
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListBuybackTransactions::route('/'),
            'edit' => Pages\EditBuybackTransaction::route('/{record}/edit'),
        ];
    }

    /**
     * @return array<int, string>
     */
    private static function buybackDepartmentFilterOptions(): array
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
    private static function buybackChannelFilterOptions(HasTable $livewire): array
    {
        return static::buybackChannelFilterOptionsForDepartment(
            $livewire->getTableFilterState('department_id')['value'] ?? null,
        );
    }

    /**
     * @return array<int, string>
     */
    private static function buybackChannelFilterOptionsForDepartment(int|string|null $selectedDepartmentId): array
    {
        $departmentOptions = static::buybackDepartmentFilterOptions();

        if (static::isBuybackTransactionAdministrator()) {
            if (blank($selectedDepartmentId) || ! array_key_exists((int) $selectedDepartmentId, $departmentOptions)) {
                return [];
            }

            $departmentIds = [(int) $selectedDepartmentId];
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
    private static function buybackPerformerFilterOptions(HasTable $livewire): array
    {
        return static::buybackPerformerFilterOptionsForFilters(
            $livewire->getTableFilterState('department_id')['value'] ?? null,
            $livewire->getTableFilterState('channel_id')['value'] ?? null,
        );
    }

    /**
     * @return array<int, string>
     */
    private static function buybackPerformerFilterOptionsForFilters(
        int|string|null $departmentId,
        int|string|null $channelId,
    ): array {
        $transactions = static::getEloquentQuery();

        if (static::isBuybackTransactionAdministrator() && blank($departmentId)) {
            return [];
        }

        if (filled($departmentId)) {
            if (! array_key_exists((int) $departmentId, static::buybackDepartmentFilterOptions())) {
                return [];
            }

            $transactions = static::filterBuybackTransactionsByDepartment($transactions, $departmentId);
        }

        if (filled($channelId)) {
            if (! array_key_exists(
                (int) $channelId,
                static::buybackChannelFilterOptionsForDepartment($departmentId),
            )) {
                return [];
            }

            $transactions->where('channel_id', $channelId);
        }

        return User::query()
            ->whereHas('roles', fn (Builder $query): Builder => $query
                ->where('name', 'Operator Buyback')
                ->where('status', 'active'))
            ->whereIn('user_id', $transactions->select('created_by')->distinct())
            ->orderBy('full_name')
            ->pluck('full_name', 'user_id')
            ->all();
    }

    private static function continuationUrl(BuybackTransaction $record): ?string
    {
        $user = auth()->user();

        if ($record->transaction_status === 'completed') {
            return null;
        }

        $canProceedToCompletion = $record->canProceedToCompletion();

        if (
            $canProceedToCompletion
            && $record->transaction_status === 'in_inspection'
            && $user?->can('buyback.complete')
        ) {
            return CompleteBuyback::getUrl([
                'transaction' => $record->getKey(),
            ]);
        }

        if (
            $canProceedToCompletion
            && in_array($record->transaction_status, ['in_progress', 'in_inspection'], true)
            && $user?->can('buyback.inspect')
        ) {
            return InspectBuyback::getUrl([
                'transaction' => $record->getKey(),
                'item' => $record->items()->orderBy('item_id')->value('item_id'),
            ]);
        }

        if ($user?->can('buyback.complete') && $canProceedToCompletion) {
            return CompleteBuyback::getUrl([
                'transaction' => $record->getKey(),
            ]);
        }

        if ((int) $record->uninspected_items_count > 0 && $user?->can('buyback.inspect')) {
            return InspectBuyback::getUrl([
                'transaction' => $record->getKey(),
                'item' => $record->next_uninspected_item_id,
            ]);
        }

        $targets = $record->itemTypeTargets()
            ->with('goldType')
            ->get();
        $hasGoldbarTarget = $targets->contains(fn (BuybackTransactionTypeTarget $target): bool => mb_strtolower(
            trim($target->goldTypeNameForHistory() ?? ''),
        ) === 'kilobar');
        $hasNonGoldbarTarget = $targets->contains(fn (BuybackTransactionTypeTarget $target): bool => mb_strtolower(
            trim($target->goldTypeNameForHistory() ?? ''),
        ) !== 'kilobar');

        if ($hasGoldbarTarget && ! $hasNonGoldbarTarget && $user?->can('buyback.inspect')) {
            return InspectBuyback::getUrl([
                'transaction' => $record->getKey(),
                'item' => 0,
            ]);
        }

        if (
            (int) $record->items_count < (int) $record->expected_item_count
            && $user?->can('buyback.scan')
        ) {
            return VerifyBuyback::getUrl([
                'transaction' => $record->getKey(),
            ]);
        }

        return null;
    }
}
