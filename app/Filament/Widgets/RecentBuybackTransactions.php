<?php

namespace App\Filament\Widgets;

use App\Filament\Pages\BuybackTransactionDetails;
use App\Models\BuybackTransaction;
use Filament\Forms\Components\DatePicker;
use Filament\Tables\Actions\Action;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget as BaseWidget;
use Illuminate\Database\Eloquent\Builder;

class RecentBuybackTransactions extends BaseWidget
{
    protected static bool $isLazy = false;

    protected static ?string $heading = 'Riwayat Transaksi Buyback Terbaru';

    protected static ?int $sort = 2;

    protected int|string|array $columnSpan = 'full';

    public function table(Table $table): Table
    {
        return $table
            ->recordAction(null)
            ->recordUrl(null)
            ->searchPlaceholder('Cari nomor transaksi, channel, atau nomor surat')
            ->query(
                BuybackTransaction::query()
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
                        match ($state) {
                            'in_progress', 'in_inspection' => 'Barang terverifikasi',
                            'received' => 'Menunggu verifikasi',
                            'completed' => 'Selesai',
                            default => str($state)->headline()->toString(),
                        },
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
                    ->color(fn (BuybackTransaction $record): string => match (true) {
                        $record->rejected_items_count > 0 || $record->isWorkflowStale() => 'danger',
                        $record->transaction_status === 'received' => 'warning',
                        $record->transaction_status === 'completed' => 'success',
                        in_array($record->transaction_status, ['in_progress', 'in_inspection'], true) => 'primary',
                        default => 'gray',
                    })
                    ->badge(),
                TextColumn::make('creator.full_name')
                    ->label('Pelaksana')
                    ->placeholder('-'),
                TextColumn::make('creator.department.department_name')
                    ->label('Departemen')
                    ->placeholder('-'),
            ])
            ->filters([
                Filter::make('stale')
                    ->label('Tertunda lebih dari 24 jam')
                    ->query(fn (Builder $query): Builder => $query->stale()),
                SelectFilter::make('transaction_status')
                    ->label('Status')
                    ->options([
                        'draft' => 'Draft',
                        'received' => 'Menunggu verifikasi',
                        'in_progress' => 'Barang terverifikasi',
                        'in_inspection' => 'Barang terverifikasi',
                        'completed' => 'Selesai',
                    ]),
                SelectFilter::make('channel_id')
                    ->label('Channel')
                    ->relationship('channel', 'channel_name')
                    ->searchable()
                    ->preload(),
                SelectFilter::make('created_by')
                    ->label('Pelaksana')
                    ->relationship('creator', 'full_name')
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
