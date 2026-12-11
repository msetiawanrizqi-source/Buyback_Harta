<?php

namespace App\Filament\Widgets;

use App\Filament\Pages\BuybackTransactionDetails;
use App\Models\BuybackTransaction;
use App\Models\User;
use Filament\Forms\Components\DatePicker;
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
                TextColumn::make('department_name')
                    ->label('Departemen')
                    ->state(fn (BuybackTransaction $record): ?string => $record->department?->department_name
                        ?? $record->creator?->department?->department_name)
                    ->placeholder('-'),
                TextColumn::make('channel.channel_name')
                    ->label('Channel')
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
                    ->query(function (Builder $query, array $data): Builder {
                        $departmentId = $data['value'] ?? null;

                        if (blank($departmentId)) {
                            return $query;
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

        if (filled($selectedDepartmentId)) {
            if (! array_key_exists((int) $selectedDepartmentId, $departmentOptions)) {
                return [];
            }

            $departmentOptions = array_intersect_key(
                $departmentOptions,
                [(int) $selectedDepartmentId => true],
            );
        }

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

        if (filled($departmentId)) {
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
        }

        $channelId = $this->getTableFilterState('channel_id')['value'] ?? null;

        if (filled($channelId)) {
            if (! array_key_exists((int) $channelId, $this->recentTransactionChannelOptions())) {
                return [];
            }

            $transactions->where('channel_id', $channelId);
        }

        if ($this->getTableFilterState('stale')['isActive'] ?? false) {
            $transactions->stale();
        }

        return User::query()
            ->whereIn('user_id', $transactions->select('created_by')->distinct())
            ->orderBy('full_name')
            ->pluck('full_name', 'user_id')
            ->all();
    }
}
