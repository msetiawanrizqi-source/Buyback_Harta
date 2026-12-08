<?php

namespace App\Filament\Resources;

use App\Filament\Pages\BuybackItemDetails;
use App\Filament\Resources\BuybackItemResource\Pages;
use App\Filament\Resources\Concerns\AuthorizesFilamentResource;
use App\Models\BuybackItem;
use App\Models\BuybackTransaction;
use Filament\Forms\Components\Section;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables\Actions\Action;
use Filament\Tables\Actions\DeleteAction;
use Filament\Tables\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class BuybackItemResource extends Resource
{
    use AuthorizesFilamentResource;

    protected static string $permissionPrefix = 'items';

    protected static ?string $model = BuybackItem::class;

    protected static ?string $navigationIcon = 'heroicon-o-cube';

    protected static ?string $navigationGroup = 'Operasional';

    protected static ?string $navigationLabel = 'Barang Buyback';

    protected static ?int $navigationSort = 2;

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Section::make('Identitas barang')
                    ->columns(2)
                    ->schema([
                        Select::make('transaction_id')
                            ->label('Transaksi')
                            ->relationship('transaction', 'transaction_number')
                            ->getOptionLabelFromRecordUsing(
                                fn ($record): string => $record->transaction_number
                                    ?? "Transaksi #{$record->transaction_id}"
                            )
                            ->searchable()
                            ->required(),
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
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(
                fn (Builder $query): Builder => $query
                    ->with(['transaction', 'goldType', 'inspection'])
                    ->withCount('inspection')
            )
            ->columns([
                TextColumn::make('identification_code')
                    ->label('Kode identifikasi')
                    ->formatStateUsing(fn (?string $state, BuybackItem $record): ?string => mb_strtolower(trim($record->goldType?->type_name ?? '')) === 'kilobar'
                        && filled($record->ema_code_snapshot)
                        ? $record->ema_code_snapshot
                        : $state)
                    ->searchable()
                    ->sortable(),
                TextColumn::make('transaction.transaction_number')
                    ->label('Nomor transaksi')
                    ->placeholder('Belum dibuat')
                    ->searchable(),
                TextColumn::make('goldType.type_name')
                    ->label('Jenis emas')
                    ->formatStateUsing(fn (?string $state, BuybackItem $record): ?string => BuybackTransaction::goldTypeLabel(
                        $state,
                        is_numeric($record->weight_snapshot) ? (float) $record->weight_snapshot : null,
                    )),
                TextColumn::make('weight_snapshot')
                    ->label('Berat')
                    ->formatStateUsing(fn ($state): ?string => is_numeric($state)
                        ? rtrim(rtrim(number_format((float) $state, 3, ',', '.'), '0'), ',').' g'
                        : null)
                    ->placeholder('—'),
                TextColumn::make('item_status')
                    ->label('Status barang')
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'pending' => 'Terverifikasi',
                        'approved' => 'Lolos (data lama)',
                        'rejected' => 'Ditolak (data lama)',
                        default => str($state)->headline()->toString(),
                    })
                    ->badge(),
            ])
            ->actions([
                Action::make('viewDetails')
                    ->label('Lihat detail')
                    ->icon('heroicon-o-eye')
                    ->url(fn (BuybackItem $record): string => BuybackItemDetails::getUrl([
                        'record' => $record->getKey(),
                    ])),
                EditAction::make()
                    ->visible(fn (BuybackItem $record): bool => (int) $record->inspection_count === 0),
                DeleteAction::make()
                    ->visible(fn (BuybackItem $record): bool => (int) $record->inspection_count === 0),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListBuybackItems::route('/'),
            'edit' => Pages\EditBuybackItem::route('/{record}/edit'),
        ];
    }
}
