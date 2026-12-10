<?php

namespace App\Filament\Resources;

use App\Filament\Pages\BuybackTransactionDetails;
use App\Filament\Resources\BuybackItemResource\Pages;
use App\Filament\Resources\Concerns\AuthorizesFilamentResource;
use App\Filament\Resources\Concerns\ScopesBuybackTransactionsByDepartment;
use App\Models\BuybackTransaction;
use App\Models\Department;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Support\Enums\FontWeight;
use Filament\Tables\Actions\Action;
use Filament\Tables\Columns\TextColumn;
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
                    ->label('Nomor transaksi')
                    ->weight(FontWeight::SemiBold)
                    ->placeholder('Belum dibuat')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('channel.channel_name')
                    ->label('Channel')
                    ->sortable(),
                TextColumn::make('department_name')
                    ->label('Departemen')
                    ->state(fn (BuybackTransaction $record): ?string => $record->department?->department_name
                        ?? $record->creator?->department?->department_name)
                    ->placeholder('—')
                    ->visible(fn (): bool => static::isBuybackTransactionAdministrator()),
                TextColumn::make('received_date')
                    ->label('Tanggal penerimaan')
                    ->date('d M Y')
                    ->sortable(),
                TextColumn::make('letter_number')
                    ->label('Nomor surat')
                    ->searchable(),
                TextColumn::make('items_count')
                    ->label('Jumlah barang')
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
                SelectFilter::make('channel_id')
                    ->label('Channel')
                    ->relationship('channel', 'channel_name')
                    ->searchable()
                    ->preload(),
                SelectFilter::make('department_id')
                    ->label('Departemen')
                    ->options(fn (): array => Department::query()
                        ->orderBy('department_name')
                        ->pluck('department_name', 'department_id')
                        ->all())
                    ->searchable()
                    ->preload()
                    ->visible(fn (): bool => static::isBuybackTransactionAdministrator())
                    ->query(fn (Builder $query, array $data): Builder => static::filterBuybackTransactionsByDepartment(
                        $query,
                        $data['value'] ?? null,
                    )),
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
                    ->visible(fn (): bool => auth()->user()?->can('dashboard.view')
                        || auth()->user()?->can('transactions.view'))
                    ->url(fn (BuybackTransaction $record): string => BuybackTransactionDetails::getUrl([
                        'record' => $record->getKey(),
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
}
