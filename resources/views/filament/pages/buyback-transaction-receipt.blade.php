<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <style>
        @page {
            size: A4 portrait;
            margin: 14mm;
        }

        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            background: #f4f4f5;
            color: #18181b;
            font-family: Arial, sans-serif;
            font-size: 13px;
            line-height: 1.5;
        }

        .document {
            width: 100%;
            max-width: 210mm;
            margin: 24px auto;
            padding: 14mm;
            background: #fff;
            box-shadow: 0 8px 28px rgb(24 24 27 / 8%);
        }

        .document-header {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            gap: 24px;
            padding-bottom: 16px;
            border-bottom: 2px solid #c99700;
        }

        .document-header h1 {
            margin: 0;
            font-size: 24px;
            line-height: 1.25;
        }

        .document-header p {
            margin: 4px 0 0;
            color: #52525b;
        }

        .document-label {
            color: #71717a;
            font-size: 11px;
            font-weight: 700;
            letter-spacing: 0.08em;
        }

        .document-header > strong {
            border-radius: 5px;
            background: #fff8df;
            padding: 6px 10px;
            color: #5c4600;
            font-size: 12px;
            white-space: nowrap;
        }

        .document-meta {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 10px 14px;
            margin: 18px 0 24px;
        }

        .document-meta div {
            display: grid;
            gap: 3px;
            border-left: 2px solid #e4c34d;
            border-radius: 0 4px 4px 0;
            background: #fafafa;
            padding: 7px 10px;
        }

        .document-meta span {
            color: #71717a;
            font-size: 10px;
            font-weight: 600;
            letter-spacing: 0.03em;
        }

        .document-section-title {
            margin: 0 0 9px;
            font-size: 15px;
            line-height: 1.3;
        }

        .document-item-results {
            display: grid;
            grid-template-columns: minmax(0, 1fr);
            gap: 12px;
            margin: 20px 0;
        }

        .document-item-results > div {
            min-width: 0;
            overflow: hidden;
            border: 1px solid #e4e4e7;
            border-radius: 6px;
            background: #fff;
        }

        .document-item-result-table {
            width: 100%;
            table-layout: fixed;
        }

        .document-item-results .document-section-title {
            margin: 0;
            border-bottom: 1px solid #e4e4e7;
            background: #fafafa;
            padding: 9px 10px;
            font-size: 14px;
        }

        .document-item-result-table th:first-child,
        .document-item-result-table td:first-child {
            width: 8%;
        }

        .document-item-result-table th:nth-child(2),
        .document-item-result-table td:nth-child(2) {
            width: 12%;
        }

        .document-item-result-table th:nth-child(3),
        .document-item-result-table td:nth-child(3) {
            width: 35%;
        }

        .document-item-result-table th:nth-child(4),
        .document-item-result-table td:nth-child(4) {
            width: 12%;
        }

        .document-item-result-table th:nth-child(5),
        .document-item-result-table td:nth-child(5) {
            width: 15%;
        }

        .document-item-result-table th:nth-child(6),
        .document-item-result-table td:nth-child(6) {
            width: 18%;
        }

        .document-item-result-table th {
            padding: 8px 7px;
            font-size: 10px;
            white-space: nowrap;
        }

        .document-item-result-table td {
            overflow-wrap: anywhere;
            padding: 9px 7px;
        }

        .document-qc-weight {
            display: grid;
            gap: 2px;
        }

        .document-weight-difference {
            display: inline-flex;
            align-items: center;
            gap: 3px;
            color: #52525b;
            font-size: 10px;
            line-height: 1.3;
            white-space: nowrap;
        }

        .document-weight-difference.is-over-tolerance {
            color: #dc2626;
            font-weight: 600;
        }

        .document-weight-difference.is-unavailable {
            color: #a1a1aa;
        }

        .document-item-results .document-empty-cell {
            background: #fafafa;
            padding: 14px 8px;
        }

        .document-item-detail small {
            display: block;
            margin-top: 2px;
            color: #52525b;
            line-height: 1.4;
        }

        .document-empty-cell {
            text-align: center;
            color: #71717a;
        }

        @media (max-width: 760px) {
            .document {
                margin: 0 auto;
                padding: 24px 18px;
                box-shadow: none;
            }

        }

        .items-table {
            width: 100%;
            border-collapse: collapse;
            text-align: left;
        }

        .items-table th,
        .items-table td {
            padding: 9px 7px;
            border-bottom: 1px solid #d4d4d8;
            vertical-align: top;
        }

        .items-table th {
            background: #f4f4f5;
            color: #3f3f46;
            font-size: 11px;
            font-weight: 700;
        }

        .items-table td {
            font-size: 12px;
        }

        .items-table tbody tr:nth-child(even) {
            background: #fcfcfc;
        }

        .item-code {
            font-weight: 700;
            overflow-wrap: anywhere;
        }

        .document-summary {
            margin-top: 20px;
            border-top: 2px solid #d4d4d8;
            padding-top: 14px;
            text-align: right;
            font-weight: 700;
        }

        .document-closing {
            break-inside: avoid;
            page-break-inside: avoid;
        }

        .document-totals-table {
            margin-top: 12px;
        }

        .document-summary > .document-section-title {
            text-align: left;
        }

        .document-footer {
            margin-top: 32px;
            color: #52525b;
            text-align: center;
        }

        .document-signatures {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
            gap: 20px;
        }

        .document-signature {
            display: grid;
            gap: 4px;
            break-inside: avoid;
            page-break-inside: avoid;
        }

        .document-signature-line {
            width: 80%;
            margin: 44px auto 4px;
            border-top: 1px solid #71717a;
        }

        .document-print-button {
            display: block;
            margin: 16px auto;
            border: 0;
            border-radius: 6px;
            background: #c99700;
            padding: 9px 16px;
            color: #18181b;
            font-weight: 700;
            cursor: pointer;
        }

        @media print {
            body {
                background: #fff;
            }

            .document-header {
                padding-bottom: 12px;
            }

            .document {
                max-width: none;
                margin: 0;
                padding: 0;
                box-shadow: none;
            }

            .document-meta {
                gap: 8px 24px;
                margin: 12px 0 16px;
            }

            .document-item-results {
                grid-template-columns: minmax(0, 1fr);
                gap: 12px;
            }

            .document-section-title {
                margin-bottom: 6px;
            }

            .document-print-button {
                display: none;
            }
        }
    </style>
</head>
<body>
    @php
        $items = $transaction->items->sortBy('item_id')->values();
        $inspectors = $items
            ->map(fn ($item) => $item->inspection)
            ->filter()
            ->unique(fn ($inspection) => $inspection->inspectorNameForHistory())
            ->values();
        $passedItems = $items
            ->filter(fn ($item): bool => $item->inspection?->result_status === 'approved')
            ->values();
        $notPassedItems = $items
            ->reject(fn ($item): bool => $item->inspection?->result_status === 'approved')
            ->values();
        $recommendationTextForScore = static function ($inspection) use ($recommendations): ?string {
            if ($inspection?->recommendation_text_snapshot !== null) {
                return $inspection->recommendation_text_snapshot !== ''
                    ? $inspection->recommendation_text_snapshot
                    : null;
            }

            if (! is_numeric($inspection?->recommendation_score)) {
                return null;
            }

            $score = (float) $inspection->recommendation_score;
            $recommendation = $recommendations->first(
                fn (\App\Models\InspectionRecommendation $recommendation): bool => (float) $recommendation->minimum_score <= $score
                    && (float) $recommendation->maximum_score >= $score,
            );

            return $recommendation?->recommendation_text;
        };
        $recommendationLabelForScore = static fn ($inspection): ?string => $inspection?->recommendationLabelForHistory();
        $formatQcScore = static function (mixed $score): string {
            if (! is_numeric($score)) {
                return '-';
            }

            return rtrim(rtrim(number_format((float) $score, 2, ',', '.'), '0'), ',').' / 100';
        };
        $groupItemsBySku = fn ($items) => $items->groupBy(
            fn ($item): string => filled($item->sku_snapshot)
                ? 'sku:'.mb_strtolower(trim($item->sku_snapshot))
                : 'item:'.$item->getKey(),
        );
        $itemsBySku = $groupItemsBySku($items);
        $passedItemsBySku = $groupItemsBySku($passedItems);
        $notPassedItemsBySku = $groupItemsBySku($notPassedItems);
        $microSmallItems = $items
            ->filter(fn ($item): bool => mb_strtolower(trim($item->goldTypeNameForHistory() ?? '')) !== 'kilobar')
            ->values();
        $goldbarItems = $items->filter(
            fn ($item): bool => mb_strtolower(trim($item->goldTypeNameForHistory() ?? '')) === 'kilobar',
        )->values();
        $standardWeightForItem = fn ($item): mixed => $item->inspection?->details
            ->first(fn ($detail) => mb_strtolower(trim((string) $detail->checklistNameForHistory())) === 'berat emas')
            ?->standard_weight_snapshot;
        $microSmallQrWeight = $microSmallItems->sum(
            fn ($item): float => is_numeric($item->weight_snapshot) ? (float) $item->weight_snapshot : 0,
        );
        $microSmallQcWeights = $microSmallItems->map(
            fn ($item): mixed => $item->inspection?->details
                ->first(fn ($detail) => mb_strtolower(trim((string) $detail->checklistNameForHistory())) === 'berat emas')
                ?->manual_value,
        )->filter(fn ($weight): bool => is_numeric($weight));
        $goldbarQcWeights = $goldbarItems->map(
            fn ($item): mixed => $item->inspection?->details
                ->first(fn ($detail) => mb_strtolower(trim((string) $detail->checklistNameForHistory())) === 'berat emas')
                ?->manual_value,
        )->filter(fn ($weight): bool => is_numeric($weight));
        $goldbarStandardWeights = $goldbarItems->map($standardWeightForItem)
            ->filter(fn ($weight): bool => is_numeric($weight));
        $typeTotals = collect(['Micro Goldbar', 'Small Goldbar', 'Goldbar'])
            ->map(function (string $typeName) use ($items, $standardWeightForItem): array {
                $typeItems = $items->filter(fn ($item): bool => $item->goldTypeLabelForHistory() === $typeName);
                $qcWeights = $typeItems->map(
                    fn ($item): mixed => $item->inspection?->details
                        ->first(fn ($detail) => mb_strtolower(trim((string) $detail->checklistNameForHistory())) === 'berat emas')
                        ?->manual_value,
                )->filter(fn ($weight): bool => is_numeric($weight));
                $standardWeights = $typeName === 'Goldbar'
                    ? $typeItems->map($standardWeightForItem)->filter(fn ($weight): bool => is_numeric($weight))
                    : collect();

                return [
                    'name' => $typeName,
                    'count' => $typeItems->count(),
                    'standard_weight' => $typeName === 'Goldbar'
                        ? ($standardWeights->isNotEmpty() ? (float) $standardWeights->sum() : null)
                        : $typeItems->sum(fn ($item): float => is_numeric($item->weight_snapshot) ? (float) $item->weight_snapshot : 0),
                    'qc_weight' => $typeName !== 'Micro Goldbar' && $qcWeights->isNotEmpty()
                        ? (float) $qcWeights->sum()
                        : null,
                ];
            })
            ->filter(fn (array $total): bool => $total['count'] > 0);
        $registeredWeightTotal = $microSmallQrWeight + (float) $goldbarStandardWeights->sum();
        $totalQcWeight = $microSmallQcWeights->sum() + $goldbarQcWeights->sum();
    @endphp

    <main class="document">
        <header class="document-header">
            <div>
                <span class="document-label">HARTADINATA ABADI</span>
                <h1>Dokumen Transaksi Buyback</h1>
            </div>
            <strong>{{ $transaction->transaction_number ?: '—' }}</strong>
        </header>

        <section class="document-meta" aria-label="Informasi transaksi">
            <div><span>No. Surat</span><strong>{{ $transaction->letter_number ?: '—' }}</strong></div>
            <div><span>Tanggal</span><strong>{{ $transaction->received_date ? \Illuminate\Support\Carbon::parse($transaction->received_date)->format('d/m/Y') : '—' }}</strong></div>
            <div><span>Channel</span><strong>{{ $transaction->channelNameForHistory() ?? '—' }}</strong></div>
            <div><span>Pelaksana</span><strong>{{ $transaction->creator?->full_name ?? '—' }}</strong></div>
        </section>

        @if ($items->isNotEmpty())
            <section class="document-item-results" aria-label="Hasil pemeriksaan barang">
                <div>
                    <h2 class="document-section-title">Barang Lolos</h2>
                    <table class="items-table document-item-result-table">
                        <thead>
                            <tr>
                                <th>No.</th>
                                <th>SKU</th>
                                <th>Barang</th>
                                <th>Berat QC</th>
                                <th>Hasil bobot QC</th>
                                <th>Rekomendasi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @php
                                $skuNumber = 0;
                            @endphp
                            @forelse ($passedItemsBySku as $skuItems)
                                @foreach ($skuItems as $item)
                                    @php
                                        if ($loop->first) {
                                            $skuNumber++;
                                        }
                                        $measuredWeight = $item->inspection?->details
                                            ->first(fn ($detail) => mb_strtolower(trim((string) $detail->checklistNameForHistory())) === 'berat emas')
                                        ?->manual_value;
                                        $displayItemCode = filled($item->ema_code_snapshot)
                                            ? $item->ema_code_snapshot
                                            : ($item->production_code_snapshot ?: $item->identification_code ?: 'Barang');
                                        $displayType = $item->goldTypeLabelForHistory() ?? '—';
                                        $weightDifference = is_numeric($item->weight_snapshot) && is_numeric($measuredWeight)
                                            ? \App\Filament\Widgets\WeightDiscrepancies::weightDifference($item)
                                            : null;
                                        $isWeightDifferenceAboveTolerance = $weightDifference !== null
                                            && $weightDifference > \App\Filament\Widgets\WeightDiscrepancies::TOLERANCE_GRAMS;
                                    @endphp
                                    <tr>
                                        @if ($loop->first)
                                            <td rowspan="{{ $skuItems->count() }}">{{ $skuNumber }}</td>
                                            <td rowspan="{{ $skuItems->count() }}">{{ $item->sku_snapshot ?: '—' }}</td>
                                        @endif
                                        <td class="document-item-detail">
                                            <strong class="item-code">{{ $displayItemCode }}</strong>
                                            <small>{{ $displayType }}@if ($item->weight_snapshot !== null) · Data produk: {{ rtrim(rtrim(number_format((float) $item->weight_snapshot, 3, ',', '.'), '0'), ',') }} g @endif</small>
                                        </td>
                                        <td>
                                            <div class="document-qc-weight">
                                                <span>{{ is_numeric($measuredWeight) ? rtrim(rtrim(number_format((float) $measuredWeight, 3, ',', '.'), '0'), ',').' g' : '—' }}</span>
                                                <small @class([
                                                    'document-weight-difference',
                                                    'is-over-tolerance' => $isWeightDifferenceAboveTolerance,
                                                    'is-within-tolerance' => $weightDifference !== null && ! $isWeightDifferenceAboveTolerance,
                                                    'is-unavailable' => $weightDifference === null,
                                                ])>
                                                    @if ($isWeightDifferenceAboveTolerance)
                                                        <x-filament::icon
                                                            icon="heroicon-o-exclamation-triangle"
                                                            style="width: 12px; height: 12px;"
                                                            aria-hidden="true"
                                                        />
                                                    @endif
                                                    Selisih: {{ $weightDifference !== null
                                                        ? \App\Filament\Widgets\WeightDiscrepancies::formatWeight($weightDifference).' g'
                                                        : '—' }}
                                                </small>
                                            </div>
                                        </td>
                                        <td>{{ $formatQcScore($item->inspection?->recommendation_score) }}</td>
                                        <td>
                                            <strong>{{ $recommendationLabelForScore($item->inspection) ?? '-' }}</strong>
                                            @if (filled($recommendationTextForScore($item->inspection)))
                                                <small class="block">{{ $recommendationTextForScore($item->inspection) }}</small>
                                            @endif
                                            @if (filled($item->inspection?->qc_notes))
                                                <small class="block">Catatan QC: {{ $item->inspection->qc_notes }}</small>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            @empty
                                <tr>
                                    <td colspan="6" class="document-empty-cell">Belum ada barang yang lolos.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                <div>
                    <h2 class="document-section-title">Barang Tidak Lolos</h2>
                    <table class="items-table document-item-result-table">
                        <thead>
                            <tr>
                                <th>No.</th>
                                <th>SKU</th>
                                <th>Barang</th>
                                <th>Berat QC</th>
                                <th>Hasil bobot QC</th>
                                <th>Rekomendasi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @php
                                $skuNumber = 0;
                            @endphp
                            @forelse ($notPassedItemsBySku as $skuItems)
                                @foreach ($skuItems as $item)
                                    @php
                                        if ($loop->first) {
                                            $skuNumber++;
                                        }
                                        $measuredWeight = $item->inspection?->details
                                            ->first(fn ($detail) => mb_strtolower(trim((string) $detail->checklistNameForHistory())) === 'berat emas')
                                        ?->manual_value;
                                        $displayItemCode = filled($item->ema_code_snapshot)
                                            ? $item->ema_code_snapshot
                                            : ($item->production_code_snapshot ?: $item->identification_code ?: 'Barang');
                                        $displayType = $item->goldTypeLabelForHistory() ?? '—';
                                        $weightDifference = is_numeric($item->weight_snapshot) && is_numeric($measuredWeight)
                                            ? \App\Filament\Widgets\WeightDiscrepancies::weightDifference($item)
                                            : null;
                                        $isWeightDifferenceAboveTolerance = $weightDifference !== null
                                            && $weightDifference > \App\Filament\Widgets\WeightDiscrepancies::TOLERANCE_GRAMS;
                                    @endphp
                                    <tr>
                                        @if ($loop->first)
                                            <td rowspan="{{ $skuItems->count() }}">{{ $skuNumber }}</td>
                                            <td rowspan="{{ $skuItems->count() }}">{{ $item->sku_snapshot ?: '—' }}</td>
                                        @endif
                                        <td class="document-item-detail">
                                            <strong class="item-code">{{ $displayItemCode }}</strong>
                                            <small>
                                                {{ $displayType }}
                                                @if ($item->weight_snapshot !== null)
                                                    · Data produk: {{ rtrim(rtrim(number_format((float) $item->weight_snapshot, 3, ',', '.'), '0'), ',') }} g
                                                @endif
                                                · {{ $item->inspection?->result_status === 'rejected' ? 'Ditolak' : 'Belum diperiksa' }}
                                            </small>
                                        </td>
                                        <td>
                                            <div class="document-qc-weight">
                                                <span>{{ is_numeric($measuredWeight) ? rtrim(rtrim(number_format((float) $measuredWeight, 3, ',', '.'), '0'), ',').' g' : '—' }}</span>
                                                <small @class([
                                                    'document-weight-difference',
                                                    'is-over-tolerance' => $isWeightDifferenceAboveTolerance,
                                                    'is-within-tolerance' => $weightDifference !== null && ! $isWeightDifferenceAboveTolerance,
                                                    'is-unavailable' => $weightDifference === null,
                                                ])>
                                                    @if ($isWeightDifferenceAboveTolerance)
                                                        <x-filament::icon
                                                            icon="heroicon-o-exclamation-triangle"
                                                            style="width: 12px; height: 12px;"
                                                            aria-hidden="true"
                                                        />
                                                    @endif
                                                    Selisih: {{ $weightDifference !== null
                                                        ? \App\Filament\Widgets\WeightDiscrepancies::formatWeight($weightDifference).' g'
                                                        : '—' }}
                                                </small>
                                            </div>
                                        </td>
                                        <td>{{ $formatQcScore($item->inspection?->recommendation_score) }}</td>
                                        <td>
                                            <strong>{{ $recommendationLabelForScore($item->inspection) ?? '-' }}</strong>
                                            @if (filled($recommendationTextForScore($item->inspection)))
                                                <small class="block">{{ $recommendationTextForScore($item->inspection) }}</small>
                                            @endif
                                            @if (filled($item->inspection?->qc_notes))
                                                <small class="block">Catatan QC: {{ $item->inspection->qc_notes }}</small>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            @empty
                                <tr>
                                    <td colspan="6" class="document-empty-cell">Tidak ada barang yang ditolak atau menunggu pemeriksaan.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </section>
        @endif

        <section class="document-closing" aria-label="Ringkasan dan pengesahan transaksi">
            <div class="document-summary">
                <h2 class="document-section-title">Total Barang</h2>
                <table class="items-table document-totals-table">
                    <thead>
                        <tr>
                            <th>Jenis Emas</th>
                            <th>Jumlah</th>
                            @if ($items->isNotEmpty())
                                <th>Berat Standar</th>
                            @endif
                            <th>Berat Hasil Pemeriksaan</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($typeTotals as $typeTotal)
                            <tr>
                                <td>{{ $typeTotal['name'] }}</td>
                                <td>{{ $typeTotal['count'] }}</td>
                                @if ($items->isNotEmpty())
                                    <td>{{ $typeTotal['standard_weight'] !== null
                                        ? rtrim(rtrim(number_format((float) $typeTotal['standard_weight'], 3, ',', '.'), '0'), ',').' g'
                                        : '—' }}</td>
                                @endif
                                <td>{{ $typeTotal['qc_weight'] !== null
                                    ? rtrim(rtrim(number_format((float) $typeTotal['qc_weight'], 3, ',', '.'), '0'), ',').' g'
                                    : '—' }}</td>
                            </tr>
                        @endforeach
                        <tr>
                            <th>Total keseluruhan</th>
                            <th>{{ $items->count() }}</th>
                            @if ($items->isNotEmpty())
                                <th>{{ $microSmallItems->isNotEmpty() || $goldbarStandardWeights->isNotEmpty()
                                    ? rtrim(rtrim(number_format($registeredWeightTotal, 3, ',', '.'), '0'), ',').' g'
                                    : '—' }}</th>
                            @endif
                            <th>{{ $microSmallQcWeights->isNotEmpty() || $goldbarQcWeights->isNotEmpty()
                                ? rtrim(rtrim(number_format((float) $totalQcWeight, 3, ',', '.'), '0'), ',').' g'
                                : '—' }}</th>
                        </tr>
                    </tbody>
                </table>
            </div>
            <footer class="document-footer document-signatures">
                <div class="document-signature">
                    <span> Mengetahui</span>
                    <div class="document-signature-line"></div>
                </div>
                @forelse ($inspectors as $inspector)
                    <div class="document-signature">
                        <span>Pemeriksa</span>
                        <div class="document-signature-line"></div>
                        <strong>{{ $inspector->inspectorNameForHistory() ?? '—' }}</strong>
                    </div>
                @empty
                    <div class="document-signature">
                        <span>Pemeriksa QC</span>
                        <div class="document-signature-line"></div>
                        <strong>—</strong>
                    </div>
                @endforelse
            </footer>
        </section>

        <button class="document-print-button" type="button" onclick="window.print()">Cetak Dokumen</button>
    </main>

    <script>
        window.addEventListener('load', () => window.print());
    </script>
</body>
</html>
