<?php

namespace App\Filament\Widgets;

use App\Filament\Pages\BuybackItemDetails;
use App\Models\BuybackItem;
use App\Models\BuybackTransaction;
use App\Models\InspectionDetail;
use Filament\Tables\Actions\Action;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget as BaseWidget;
use Illuminate\Database\Eloquent\Builder;

class WeightDiscrepancies extends BaseWidget
{
    use ScopesDashboardDataByDepartment;

    public const float TOLERANCE_GRAMS = 0.010;

    protected static bool $isLazy = false;

    protected static ?int $sort = 3;

    protected static ?string $heading = 'Rekap Selisih Berat QR vs QC (di atas 0,010 g)';

    protected int|string|array $columnSpan = 'full';

    public function table(Table $table): Table
    {
        return $table
            ->recordAction(null)
            ->recordUrl(null)
            ->searchPlaceholder('Cari nomor transaksi atau kode barang')
            ->query(
                $this->scopeDashboardQueryToDepartment(
                    BuybackItem::query(),
                    'transaction',
                )
                    ->select('buyback_items.*')
                    ->join('inspections', 'inspections.item_id', '=', 'buyback_items.item_id')
                    ->join('inspection_details', 'inspection_details.inspection_id', '=', 'inspections.inspection_id')
                    ->with([
                        'transaction.channel',
                        'goldType',
                        'inspection.details',
                    ])
                    ->whereNotNull('weight_snapshot')
                    ->whereRaw('LOWER(TRIM(inspection_details.checklist_name_snapshot)) = ?', ['berat emas'])
                    ->whereNotNull('inspection_details.manual_value')
                    ->whereRaw(
                        'ABS(inspection_details.manual_value - buyback_items.weight_snapshot) > '
                            .number_format(self::TOLERANCE_GRAMS, 3, '.', ''),
                    )
                    ->distinct()
                    ->orderByDesc('buyback_items.transaction_id')
                    ->orderBy('buyback_items.item_id')
            )
            ->columns([
                TextColumn::make('transaction.transaction_number')
                    ->label('Nomor Transaksi')
                    ->searchable(),
                TextColumn::make('transaction.channel_name_snapshot')
                    ->label('Channel')
                    ->state(fn (BuybackItem $record): ?string => $record->transaction?->channelNameForHistory())
                    ->placeholder('-'),
                TextColumn::make('production_code_snapshot')
                    ->label('Kode Barang')
                    ->formatStateUsing(fn (?string $state, BuybackItem $record): string => $state
                        ?: ($record->ema_code_snapshot ?: $record->identification_code))
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query
                        ->where(fn (Builder $query): Builder => $query
                            ->where('production_code_snapshot', 'like', "%{$search}%")
                            ->orWhere('ema_code_snapshot', 'like', "%{$search}%")
                            ->orWhere('identification_code', 'like', "%{$search}%"))),
                TextColumn::make('gold_type_name_snapshot')
                    ->label('Jenis Emas')
                    ->formatStateUsing(fn (?string $state, BuybackItem $record): string => BuybackTransaction::goldTypeLabel(
                        $record->goldTypeNameForHistory(),
                        null,
                    ) ?? '—'),
                TextColumn::make('weight_snapshot')
                    ->label('Berat QR')
                    ->formatStateUsing(fn ($state): string => self::formatWeight((float) $state).' g'),
                TextColumn::make('qc_weight')
                    ->label('Berat QC')
                    ->getStateUsing(fn (BuybackItem $record): ?string => $record->inspection?->details
                        ->first(fn (InspectionDetail $detail): bool => mb_strtolower(trim($detail->checklist_name_snapshot)) === 'berat emas')
                        ?->manual_value)
                    ->formatStateUsing(fn ($state): string => is_numeric($state) ? self::formatWeight((float) $state).' g' : '—'),
                TextColumn::make('weight_difference')
                    ->label('Selisih')
                    ->getStateUsing(fn (BuybackItem $record): string => self::formatWeight(self::weightDifference($record)).' g')
                    ->color('danger')
                    ->icon('heroicon-o-exclamation-triangle'),
                TextColumn::make('inspection.result_status')
                    ->label('Status QC')
                    ->formatStateUsing(fn (?string $state): string => match ($state) {
                        'approved' => 'Lolos',
                        'rejected' => 'Ditolak',
                        default => 'Belum diperiksa',
                    })
                    ->badge()
                    ->color(fn (?string $state): string => $state === 'rejected' ? 'danger' : 'warning'),
            ])
            ->actions([
                Action::make('viewItem')
                    ->label('Lihat barang')
                    ->icon('heroicon-o-eye')
                    ->url(fn (BuybackItem $record): string => BuybackItemDetails::getUrl([
                        'record' => $record->getKey(),
                    ])),
            ])
            ->emptyStateHeading('Tidak ada selisih berat di atas 0,010 g')
            ->emptyStateDescription('Barang dengan berat QR dan QC yang melewati toleransi akan muncul di sini.')
            ->paginated([8, 15, 25])
            ->defaultPaginationPageOption(8);
    }

    public static function weightDifference(BuybackItem $item): float
    {
        $qcWeight = $item->inspection?->details
            ->first(fn (InspectionDetail $detail): bool => mb_strtolower(trim($detail->checklist_name_snapshot)) === 'berat emas')
            ?->manual_value;

        return is_numeric($qcWeight)
            ? abs((float) $qcWeight - (float) $item->weight_snapshot)
            : 0.0;
    }

    public static function formatWeight(float $weight): string
    {
        return rtrim(rtrim(number_format($weight, 3, ',', '.'), '0'), ',');
    }
}
