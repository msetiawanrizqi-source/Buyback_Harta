<?php

namespace App\Filament\Widgets;

use App\Filament\Pages\BuybackTransactionDetails;
use App\Models\BuybackTransaction;
use App\Models\User;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Tables\Actions\Action;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Filament\Widgets\TableWidget as BaseWidget;
use Illuminate\Database\Eloquent\Builder;

class RecentBuybackTransactions extends BaseWidget
{
    use InteractsWithPageFilters;
    use ScopesDashboardDataByDepartment;

    protected static bool $isLazy = false;

    protected static ?string $heading = 'Riwayat Transaksi Buyback Terbaru';

    protected static ?int $sort = 2;

    protected int|string|array $columnSpan = 'full';

    public function table(Table $table): Table
    {
        $transactions = $this->scopeDashboardQueryToDepartment(
            BuybackTransaction::query(),
            null,
        );
        $transactions = $this->scopeDashboardQueryToChannel($transactions, null);

        return $table
            ->recordAction(null)
            ->recordUrl(null)
            ->searchPlaceholder('Cari nomor transaksi, channel, atau nomor surat')
            ->query(
                $transactions
                    ->with(['department', 'channel', 'creator.department'])
                    ->withCount('items')
                    ->withCount([
                        'items as pending_items_count' => fn (Builder $query): Builder => $query
                            ->where('item_status', 'pending'),
                    ])
                    ->withCount([
                        'items as rejected_inspections_count' => fn (Builder $query): Builder => $query->whereHas(
                            'inspection',
                            fn (Builder $query): Builder => $query->where('result_status', 'rejected'),
                        ),
                    ])
                    ->withCount([
                        'items as rejected_items_count' => fn (Builder $query): Builder => $query
                            ->where('item_status', 'rejected'),
                    ])
                    ->orderByDesc('received_date')
                    ->orderByDesc('transaction_id')
                    ->limit(5)
            )
            ->columns([
                TextColumn::make('transaction_number')
                    ->label('Nomor Transaksi')
                    ->placeholder('Belum dibuat')
                    ->searchable(),
                TextColumn::make('department_name_snapshot')
                    ->label('Departemen')
                    ->state(fn (BuybackTransaction $record): ?string => $record->departmentNameForHistory())
                    ->placeholder('-')
                    ->visible(fn (): bool => $this->isDashboardAdministrator()),
                TextColumn::make('channel_name_snapshot')
                    ->label('Channel')
                    ->state(fn (BuybackTransaction $record): ?string => $record->channelNameForHistory())
                    ->placeholder('-')
                    ->searchable(),
                TextColumn::make('creator.full_name')
                    ->label('Pelaksana')
                    ->placeholder('-'),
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
                    ->formatStateUsing(fn (string $state, BuybackTransaction $record): string => sprintf(
                        '%s%s%s%s',
                        BuybackTransaction::transactionStatusLabel($state),
                        $record->pending_items_count > 0
                            ? " · {$record->pending_items_count} belum diperiksa"
                            : '',
                        $record->rejected_inspections_count > 0
                            ? " · {$record->rejected_inspections_count} ditolak"
                            : '',
                        $record->isWorkflowStale()
                            ? ' · Tertunda (>24 jam)'
                            : '',
                    ))
                    ->color(fn (BuybackTransaction $record): string => BuybackTransaction::transactionStatusColor(
                        $record->transaction_status,
                    ))
                    ->badge(),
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
                    ->label('Tertunda 24 jam')
                    ->query(fn (Builder $query): Builder => $query->stale()),
                SelectFilter::make('department_id')
                    ->label('Departemen')
                    ->options(fn (): array => $this->recentTransactionDepartmentOptions())
                    ->visible(fn (): bool => $this->isDashboardAdministrator())
                    ->modifyFormFieldUsing(fn (Select $field): Select => $field
                        ->options(fn (): array => $this->recentTransactionDepartmentOptions())
                        ->live()
                        ->afterStateUpdated(function (): void {
                            $this->tableFilters['channel_id'] = ['value' => null];
                            $this->tableFilters['created_by'] = ['value' => null];
                        }))
                    ->query(function (Builder $query, array $data): Builder {
                        $departmentId = $data['value'] ?? null;

                        if (blank($departmentId)) {
                            return $query;
                        }

                        if (! array_key_exists((int) $departmentId, $this->recentTransactionDepartmentOptions())) {
                            return $query->whereKey([]);
                        }

                        return $query->where(function (Builder $query) use ($departmentId): void {
                            $query->where('department_id', $departmentId)
                                ->orWhere(function (Builder $query) use ($departmentId): void {
                                    $query->whereNull('department_id')
                                        ->whereHas(
                                            'creator',
                                            fn (Builder $query): Builder => $query
                                                ->where('department_id', $departmentId),
                                        );
                                });
                        });
                    }),
                SelectFilter::make('channel_id')
                    ->label('Channel')
                    ->options(fn (): array => $this->recentTransactionChannelOptions())
                    ->modifyFormFieldUsing(fn (Select $field): Select => $field
                        ->options(fn (): array => $this->recentTransactionChannelOptions())
                        ->live()
                        ->afterStateUpdated(function (): void {
                            $this->tableFilters['created_by'] = ['value' => null];
                        }))
                    ->query(function (Builder $query, array $data): Builder {
                        $channelId = $data['value'] ?? null;

                        if (blank($channelId)) {
                            return $query;
                        }

                        if (! array_key_exists((int) $channelId, $this->recentTransactionChannelOptions())) {
                            return $query->whereKey([]);
                        }

                        return $query->where('channel_id', $channelId);
                    }),
                SelectFilter::make('created_by')
                    ->label('Pelaksana')
                    ->options(fn (): array => $this->recentTransactionPerformerOptions())
                    ->searchable()
                    ->preload()
                    ->getSearchResultsUsing(fn (?string $search): array => $this->searchRecentTransactionOptions(
                        $this->recentTransactionPerformerOptions(),
                        $search,
                    ))
                    ->modifyFormFieldUsing(fn (Select $field): Select => $field
                        ->options(fn (): array => $this->recentTransactionPerformerOptions()))
                    ->query(fn (Builder $query, array $data): Builder => blank($data['value'] ?? null)
                        ? $query
                        : $query->where('created_by', $data['value'])),
                SelectFilter::make('transaction_status')
                    ->label('Status')
                    ->options(BuybackTransaction::transactionStatusFilterOptions())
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
                Action::make('viewDetails')
                    ->label('Lihat detail')
                    ->icon('heroicon-o-eye')
                    ->url(fn (BuybackTransaction $record): string => BuybackTransactionDetails::getUrl([
                        'record' => $record->getKey(),
                        'from' => 'dashboard',
                    ])),
            ])
            ->defaultSort('received_date', 'desc')
            ->paginated(false);
    }

    /**
     * @return array<int, string>
     */
    private function recentTransactionDepartmentOptions(): array
    {
        $options = $this->dashboardDepartmentOptions();

        if (! $this->isDashboardAdministrator()) {
            $departmentId = auth()->user()?->department_id;

            if (blank($departmentId)) {
                return [];
            }

            return array_intersect_key($options, [(int) $departmentId => true]);
        }

        $selectedDepartmentId = $this->dashboardDepartmentFilterId();

        if ($selectedDepartmentId === null) {
            return $options;
        }

        return array_intersect_key($options, [$selectedDepartmentId => true]);
    }

    /**
     * @return array<int, string>
     */
    private function recentTransactionChannelOptions(): array
    {
        $departmentOptions = $this->recentTransactionDepartmentOptions();
        $selectedDepartmentId = $this->getTableFilterState('department_id')['value'] ?? null;

        if (blank($selectedDepartmentId)) {
            $selectedDepartmentId = $this->dashboardDepartmentFilterId();
        }

        if (
            blank($selectedDepartmentId)
            || ! array_key_exists((int) $selectedDepartmentId, $departmentOptions)
        ) {
            return [];
        }

        $departmentOptions = array_intersect_key($departmentOptions, [(int) $selectedDepartmentId => true]);
        $options = [];

        foreach (array_keys($departmentOptions) as $departmentId) {
            $options += $this->dashboardChannelOptions($departmentId);
        }

        $selectedDashboardChannelId = $this->filters['channel_id'] ?? null;

        if (filled($selectedDashboardChannelId)) {
            return array_intersect_key($options, [(int) $selectedDashboardChannelId => true]);
        }

        return $options;
    }

    /**
     * @return array<int, string>
     */
    private function recentTransactionPerformerOptions(): array
    {
        $transactions = $this->scopeDashboardQueryToDepartment(BuybackTransaction::query(), null);
        $transactions = $this->scopeDashboardQueryToChannel($transactions, null);
        $departmentId = $this->getTableFilterState('department_id')['value'] ?? null;

        if (blank($departmentId)) {
            $departmentId = $this->dashboardDepartmentFilterId();
        }

        if (
            blank($departmentId)
            || ! array_key_exists((int) $departmentId, $this->recentTransactionDepartmentOptions())
        ) {
            return [];
        }

        $transactions->where(function (Builder $query) use ($departmentId): void {
            $query->where('department_id', $departmentId)
                ->orWhere(function (Builder $query) use ($departmentId): void {
                    $query->whereNull('department_id')
                        ->whereHas(
                            'creator',
                            fn (Builder $query): Builder => $query
                                ->where('department_id', $departmentId),
                        );
                });
        });

        $channelId = $this->getTableFilterState('channel_id')['value'] ?? null;

        if (filled($channelId)) {
            if (! array_key_exists((int) $channelId, $this->recentTransactionChannelOptions())) {
                return [];
            }

            $transactions->where('channel_id', $channelId);
        }

        $isStaleActive = $this->getTableFilterState('stale')['isActive'] ?? false;

        if ($isStaleActive) {
            $transactions->stale();
        }

        $performers = User::query();
        $hasChannelFilter = filled($channelId) || filled($this->filters['channel_id'] ?? null);

        if ($hasChannelFilter || $isStaleActive) {
            $performers->whereIn('user_id', $transactions->select('created_by')->distinct());
        } else {
            $performers->where(function (Builder $query) use ($departmentId, $transactions): void {
                $query->where('department_id', $departmentId)
                    ->orWhereIn('user_id', $transactions->select('created_by')->distinct());
            });
        }

        return $performers
            ->orderBy('full_name')
            ->pluck('full_name', 'user_id')
            ->all();
    }

    /**
     * @param  array<int, string>  $options
     * @return array<int, string>
     */
    private function searchRecentTransactionOptions(array $options, ?string $search): array
    {
        if (blank($search)) {
            return $options;
        }

        return array_filter(
            $options,
            fn (string $label): bool => str_contains(mb_strtolower($label), mb_strtolower($search)),
        );
    }
}
