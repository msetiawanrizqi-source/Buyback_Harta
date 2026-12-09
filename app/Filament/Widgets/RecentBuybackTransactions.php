<?php

namespace App\Filament\Widgets;

use App\Filament\Pages\BuybackTransactionDetails;
use App\Models\BuybackTransaction;
use App\Models\Department;
use App\Models\User;
use Filament\Forms\Components\DatePicker;
use Filament\Tables\Actions\Action;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget as BaseWidget;
use Illuminate\Database\Eloquent\Builder;

class RecentBuybackTransactions extends BaseWidget
{
    use ScopesDashboardDataByDepartment;

    protected static bool $isLazy = false;

    protected static ?string $heading = 'Riwayat Transaksi Buyback Terbaru';

    protected static ?int $sort = 2;

    protected int|string|array $columnSpan = 'full';

    public function table(Table $table): Table
    {
        $transactions = $this->scopeDashboardQueryToDepartment(
            BuybackTransaction::query(),
            'creator',
        );

        return $table
            ->recordAction(null)
            ->recordUrl(null)
            ->searchPlaceholder('Cari nomor transaksi, channel, atau nomor surat')
            ->query(
                $transactions
                    ->with(['channel', 'creator.department'])
                    ->withCount('items')
                    ->withCount([
                        'items as pending_items_count' => fn (Builder $query): Builder => $query
                            ->where('item_status', 'pending'),
                    ])
                    ->withCount([
                        'items as rejected_items_count' => fn (Builder $query): Builder => $query->whereHas(
                            'inspection',
                            fn (Builder $query): Builder => $query->where('result_status', 'rejected'),
                        ),
                    ])
                    ->orderByDesc('received_date')
                    ->orderByDesc('transaction_id')
            )
            ->columns([
                TextColumn::make('transaction_number')
                    ->label('Nomor Transaksi')
                    ->placeholder('Belum dibuat')
                    ->searchable(),
                TextColumn::make('channel.channel_name')
                    ->label('Channel')
                    ->placeholder('-')
                    ->searchable(),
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
                        $record->rejected_items_count > 0
                            ? " · {$record->rejected_items_count} ditolak"
                            : '',
                        $record->isWorkflowStale()
                            ? ' · Tertunda (>24 jam)'
                            : '',
                    ))
                    ->color(fn (BuybackTransaction $record): string => BuybackTransaction::transactionStatusColor(
                        $record->transaction_status,
                    ))
                    ->badge(),
                TextColumn::make('creator.full_name')
                    ->label('Pelaksana')
                    ->placeholder('-'),
                TextColumn::make('creator.department.department_name')
                    ->label('Departemen')
                    ->placeholder('-'),
            ])
            ->filters([
                SelectFilter::make('department_id')
                    ->label('Departemen')
                    ->options(fn (): array => Department::query()
                        ->orderBy('department_name')
                        ->pluck('department_name', 'department_id')
                        ->all())
                    ->query(function (Builder $query, array $data): Builder {
                        $departmentId = $data['value'] ?? null;

                        return blank($departmentId)
                            ? $query
                            : $query->whereHas(
                                'creator',
                                fn (Builder $creatorQuery): Builder => $creatorQuery->where(
                                    'department_id',
                                    $departmentId,
                                ),
                            );
                    })
                    ->visible(fn (): bool => $this->isDashboardAdministrator()),
                SelectFilter::make('created_by')
                    ->label('Pelaksana')
                    ->options(function (HasTable $livewire): array {
                        $user = auth()->user();
                        $departmentId = $this->isDashboardAdministrator()
                            ? $livewire->getTableFilterState('department_id')['value'] ?? null
                            : $user?->department_id;

                        if (blank($departmentId)) {
                            return [];
                        }

                        return User::query()
                            ->where('department_id', $departmentId)
                            ->orderBy('full_name')
                            ->pluck('full_name', 'user_id')
                            ->all();
                    })
                    ->searchable()
                    ->query(fn (Builder $query, array $data): Builder => blank($data['value'] ?? null)
                        ? $query
                        : $query->where('created_by', $data['value'])),
                Filter::make('stale')
                    ->label('Tertunda lebih dari 24 jam')
                    ->query(fn (Builder $query): Builder => $query->stale()),
                SelectFilter::make('transaction_status')
                    ->label('Status')
                    ->options(BuybackTransaction::transactionStatusFilterOptions())
                    ->query(fn (Builder $query, array $data): Builder => $query->filterByTransactionStatus(
                        $data['value'] ?? null,
                    )),
                SelectFilter::make('channel_id')
                    ->label('Channel')
                    ->relationship('channel', 'channel_name')
                    ->searchable()
                    ->preload(),
                Filter::make('received_date')
                    ->label('Tanggal penerimaan')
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
            ->actions([
                Action::make('viewDetails')
                    ->label('Lihat detail')
                    ->icon('heroicon-o-eye')
                    ->url(fn (BuybackTransaction $record): string => BuybackTransactionDetails::getUrl([
                        'record' => $record->getKey(),
                    ])),
            ])
            ->defaultSort('received_date', 'desc')
            ->paginated([8, 15, 25])
            ->defaultPaginationPageOption(8);
    }
}
