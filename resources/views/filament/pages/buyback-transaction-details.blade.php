<x-filament-panels::page>
    @php
        $transaction = $this->transaction;
        $items = $transaction->items->sortBy('item_id')->values();
        $itemTypeTotals = collect([
            'Micro Goldbar',
            'Small Goldbar',
            'Goldbar',
        ])->map(function (string $label) use ($items): array {
            $typeItems = $items->filter(fn ($item): bool => $item->goldTypeLabelForHistory() === $label);
            $totalWeight = $typeItems->sum(function ($item) use ($label): float {
                $weight = $label === 'Goldbar'
                    ? $item->inspection?->details
                        ->first(fn ($detail) => mb_strtolower(trim((string) $detail->checklistNameForHistory())) === 'berat emas')
                        ?->manual_value
                    : $item->weight_snapshot;

                return is_numeric($weight) ? (float) $weight : 0;
            });

            return [
                'name' => $label,
                'count' => $typeItems->count(),
                'weight' => $totalWeight,
            ];
        })->filter(fn (array $type): bool => $type['count'] > 0);
        $allTypesTotalCount = $itemTypeTotals->sum('count');
        $allTypesTotalWeight = $itemTypeTotals->sum('weight');
    @endphp

    <div class="buyback-transaction-detail">
        <section class="buyback-transaction-detail-header">
            <div>
                <p>Ringkasan transaksi dan seluruh barang yang tercatat.</p>
                <strong>{{ $transaction->transaction_number ?: 'Transaksi belum memiliki nomor' }}</strong>
            </div>

            <x-filament::button
                tag="a"
                color="gray"
                icon="heroicon-o-arrow-left"
                href="{{ $this->backUrl() }}"
            >
                {{ $this->backLabel() }}
            </x-filament::button>
        </section>

        @if ($transaction->isCompleted())
            <section class="buyback-printer-bar">
                <x-filament::button
                    tag="a"
                    color="primary"
                    icon="heroicon-o-printer"
                    size="sm"
                    href="{{ route('buyback.transactions.receipt.device', ['transaction' => $transaction->getKey()]) }}"
                    target="_blank"
                    rel="noopener"
                >
                    Pilih Printer & Cetak Dokumen
                </x-filament::button>
            </section>
        @endif

        <section class="buyback-transaction-summary" aria-label="Informasi transaksi">
            <div>
                <span>Channel</span>
                <strong>{{ $transaction->channelNameForHistory() ?? '—' }}</strong>
            </div>
            <div>
                <span>Tanggal penerimaan</span>
                <strong>{{ $transaction->received_date ? \Illuminate\Support\Carbon::parse($transaction->received_date)->format('d M Y') : '—' }}</strong>
            </div>
            <div>
                <span>Nomor surat</span>
                <strong>{{ $transaction->letter_number ?: '—' }}</strong>
            </div>
            <div>
                <span>Status transaksi</span>
                <strong>
                    <span @class([
                        'buyback-detail-badge',
                        'is-'.$this->transactionStatusColor($transaction->transaction_status) => true,
                    ])>
                        {{ $this->transactionStatusLabel($transaction->transaction_status) }}
                    </span>
                </strong>
            </div>
            <div>
                <span>Pelaksana</span>
                <strong>{{ $transaction->creator?->full_name ?? '—' }}</strong>
            </div>
            <div>
                <span>Departemen</span>
                <strong>{{ $transaction->departmentNameForHistory() ?? '—' }}</strong>
            </div>
            <div>
                <span>Jumlah barang</span>
                <strong>{{ $items->count() }} dari {{ $transaction->expected_item_count }} barang</strong>
            </div>
        </section>

        <section class="buyback-transaction-items">
            <div class="buyback-transaction-items-heading">
                <div>
                    <h2>Rincian barang</h2>
                    <p>Informasi identitas barang dan hasil pemeriksaan QC.</p>
                </div>
                <span>{{ $items->count() }} barang</span>
            </div>

            @if ($items->isEmpty())
                <div class="buyback-transaction-empty">
                    Belum ada barang yang tercatat pada transaksi ini.
                </div>
            @else
                <div class="buyback-transaction-table-wrap">
                    <table class="buyback-transaction-table">
                        <thead>
                            <tr>
                                <th>Barang / identitas</th>
                                <th>Jenis emas</th>
                                <th>Berat Standar/QC</th>
                                <th>Selisih</th>
                                <th>Status</th>
                                <th>Hasil bobot QC</th>
                                <th>Rekomendasi bobot</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($items as $index => $item)
                                @php
                                    $weightDetail = $item->inspection?->details
                                        ->first(fn ($detail) => mb_strtolower(trim((string) $detail->checklistNameForHistory())) === 'berat emas');
                                    $manualWeight = $weightDetail?->manual_value;
                                    $displayWeight = $item->weight_snapshot;
                                    if ($displayWeight === null && $item->goldTypeLabelForHistory() === 'Goldbar') {
                                        $displayWeight = $weightDetail?->standard_weight_snapshot;
                                    }
                                    $weightDifference = is_numeric($weightDetail?->weight_difference_snapshot)
                                        ? (float) $weightDetail->weight_difference_snapshot
                                        : (is_numeric($item->weight_snapshot) && is_numeric($manualWeight)
                                            ? \App\Filament\Widgets\WeightDiscrepancies::weightDifference($item)
                                            : null);
                                    $formattedWeightDifference = $weightDifference !== null
                                        ? \App\Filament\Widgets\WeightDiscrepancies::formatWeight($weightDifference)
                                        : null;
                                    $isWeightDifferenceAboveTolerance = $weightDifference !== null
                                        && ($weightDetail?->tolerance_minimum_snapshot !== null
                                            ? $weightDetail->result === 'fail'
                                            : $weightDifference > \App\Filament\Widgets\WeightDiscrepancies::TOLERANCE_GRAMS);
                                    $displayIdentificationCode = mb_strtolower(trim($item->goldTypeNameForHistory() ?? '')) === 'kilobar'
                                        && filled($item->ema_code_snapshot)
                                        ? $item->ema_code_snapshot
                                        : ($item->identification_code ?: '—');
                                @endphp
                                <tr>
                                    <td>
                                        <div class="buyback-detail-primary">
                                            <span>{{ str_pad((string) ($index + 1), 2, '0', STR_PAD_LEFT) }}</span>
                                            <div>
                                                <strong>{{ $item->production_code_snapshot ?: $displayIdentificationCode }}</strong>
                                                <small>{{ $this->identificationMethodLabel($item->identification_method) }} · {{ $displayIdentificationCode }}</small>
                                                @if ($item->ema_code_snapshot && $displayIdentificationCode !== $item->ema_code_snapshot)
                                                    <small>Kode EMA: {{ $item->ema_code_snapshot }}</small>
                                                @endif
                                            </div>
                                        </div>
                                    </td>
                                    <td>
                                        <div class="buyback-detail-stacked">
                                            <span>{{ $item->goldTypeLabelForHistory() ?? '—' }}</span>
                                            <small>{{ $item->inspection?->inspected_at ? \Illuminate\Support\Carbon::parse($item->inspection->inspected_at)->format('d M Y H.i') : '—' }}</small>
                                        </div>
                                    </td>
                                    <td>
                                        <div class="buyback-detail-stacked">
                                            <span>{{ $displayWeight !== null ? rtrim(rtrim(number_format((float) $displayWeight, 3, ',', '.'), '0'), ',').' g' : '—' }}</span>
                                            <small>QC: {{ $manualWeight !== null ? rtrim(rtrim(number_format((float) $manualWeight, 3, ',', '.'), '0'), ',').' g' : '—' }}</small>
                                        </div>
                                    </td>
                                    <td>
                                        @if ($weightDifference !== null)
                                            <span
                                                @class([
                                                    'buyback-detail-weight-difference',
                                                    'is-over-tolerance' => $isWeightDifferenceAboveTolerance,
                                                    'is-within-tolerance' => ! $isWeightDifferenceAboveTolerance,
                                                ])
                                                @if ($isWeightDifferenceAboveTolerance)
                                                    aria-label="Selisih di atas toleransi: {{ $formattedWeightDifference }} g"
                                                @endif
                                            >
                                                @if ($isWeightDifferenceAboveTolerance)
                                                    <x-filament::icon icon="heroicon-o-exclamation-triangle" class="h-4 w-4" aria-hidden="true" />
                                                @endif
                                                {{ $formattedWeightDifference }} g
                                            </span>
                                            @if ($weightDetail?->tolerance_minimum_snapshot !== null)
                                                <small class="block">
                                                    Toleransi
                                                    {{ \App\Filament\Widgets\WeightDiscrepancies::formatWeight((float) $weightDetail->tolerance_minimum_snapshot) }}
                                                    – {{ \App\Filament\Widgets\WeightDiscrepancies::formatWeight((float) $weightDetail->tolerance_maximum_snapshot) }} g
                                                </small>
                                            @endif
                                        @else
                                            <span class="buyback-detail-weight-difference is-unavailable">—</span>
                                        @endif
                                    </td>
                                    <td>
                                        @if (in_array($item->item_status, ['approved', 'rejected'], true))
                                            <span @class([
                                                'buyback-detail-badge',
                                                'is-complete' => $item->item_status === 'approved',
                                                'is-rejected' => $item->item_status === 'rejected',
                                            ])>
                                                {{ $item->item_status === 'approved' ? 'Lolos' : 'Ditolak' }}
                                            </span>
                                        @else
                                            —
                                        @endif
                                    </td>
                                    <td>
                                        @if ($item->inspection)
                                            <strong>
                                                {{ is_numeric($item->inspection->recommendation_score)
                                                    ? number_format((float) $item->inspection->recommendation_score, 0, ',', '.').' / 100'
                                                    : '—' }}
                                            </strong>
                                            <details class="buyback-weight-details">
                                                <summary>Detail Bobot</summary>
                                                <div>
                                                    @if ((bool) $item->ema_code_mismatch && filled($item->ema_code_mismatch_reason))
                                                        <span>
                                                            <strong>Kode EMA</strong>
                                                            <span>Kode tidak sesuai</span>
                                                            <small>{{ $item->ema_code_mismatch_reason }}</small>
                                                        </span>
                                                    @endif
                                                    @forelse ($item->inspection->details as $detail)
                                                        <span>
                                                            <strong>{{ $detail->checklistNameForHistory() ?? '—' }}</strong>
                                                            <span>
                                                                @if ($detail->manual_value !== null)
                                                                    {{ mb_strtolower(trim((string) $detail->checklistNameForHistory())) === 'berat emas'
                                                                        ? \App\Filament\Widgets\WeightDiscrepancies::formatWeight((float) $detail->manual_value).' g'
                                                                        : $detail->manual_value }}
                                                                    @if (filled($detail->conditionDescriptionForHistory()))
                                                                        <small>{{ $detail->conditionDescriptionForHistory() }}</small>
                                                                    @endif
                                                                @else
                                                                    {{ $this->inspectionDetailValue($detail) }}
                                                                @endif
                                                            </span>
                                                            @if (is_numeric($detail->weightPercentageForHistory()))
                                                                <small>
                                                                    Bobot: {{ number_format((float) $detail->weightPercentageForHistory(), 2, ',', '.') }}%
                                                                </small>
                                                            @endif
                                                            @if ($detail->scale_value_snapshot !== null)
                                                                <small>
                                                                    Skala {{ $detail->scale_value_snapshot }} ·
                                                                    Nilai {{ number_format((float) $detail->scale_percentage_snapshot, 2, ',', '.') }}% ·
                                                                    Skor {{ number_format((float) $detail->score_snapshot, 2, ',', '.') }}
                                                                </small>
                                                            @endif
                                                            @if (filled($detail->notes))
                                                                <small>{{ $detail->notes }}</small>
                                                            @endif
                                                        </span>
                                                    @empty
                                                        <span>Rincian bobot tidak tersedia.</span>
                                                    @endforelse
                                                    <strong>
                                                        Total:
                                                        {{ is_numeric($item->inspection->recommendation_score)
                                                            ? rtrim(rtrim(number_format((float) $item->inspection->recommendation_score, 2, ',', '.'), '0'), ',').' / 100'
                                                            : '—' }}
                                                    </strong>
                                                </div>
                                            </details>
                                        @else
                                            —
                                        @endif
                                    </td>
                                    <td>
                                        @if ($item->inspection)
                                            @php
                                                $recommendationLabel = $item->inspection->recommendationLabelForHistory()
                                                    ?? $this->recommendationTextForInspection($item->inspection);
                                                $recommendationNote = $item->inspection->recommendationNoteForHistory()
                                                    ?? $this->recommendationTextForInspection($item->inspection);
                                            @endphp
                                            <span class="buyback-detail-recommendation">
                                                {{ $recommendationLabel ?? '-' }}
                                            </span>
                                            @if (filled($recommendationNote) && trim((string) $recommendationNote) !== trim((string) ($recommendationLabel ?? '')))
                                                <small class="block">
                                                    {{ $recommendationNote }}
                                                </small>
                                            @endif
                                            @if (filled($item->inspection->qc_notes))
                                                <small class="block">Catatan QC: {{ $item->inspection->qc_notes }}</small>
                                            @endif
                                        @else
                                            -
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>

        @if ($itemTypeTotals->isNotEmpty())
            <section class="buyback-completion-card buyback-completion-totals">
                <h3>Jumlah total per jenis emas</h3>
                <div class="buyback-completion-table-wrap">
                    <table class="buyback-completion-table">
                        <thead>
                            <tr>
                                <th>Jenis emas</th>
                                <th>Jumlah barang</th>
                                <th>Total berat</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($itemTypeTotals as $typeTotal)
                                <tr>
                                    <td>{{ $typeTotal['name'] }}</td>
                                    <td>{{ $typeTotal['count'] }}</td>
                                    <td>{{ rtrim(rtrim(number_format($typeTotal['weight'], 3, ',', '.'), '0'), ',') }} g</td>
                                </tr>
                            @endforeach
                            <tr>
                                <th>Total keseluruhan</th>
                                <td>{{ $allTypesTotalCount }}</td>
                                <th>{{ rtrim(rtrim(number_format($allTypesTotalWeight, 3, ',', '.'), '0'), ',') }} g</th>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>
        @endif
    </div>

</x-filament-panels::page>
