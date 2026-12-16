<x-filament-panels::page>
    @php
        $item = $this->item;
    @endphp

    <div class="buyback-transaction-detail">
        <section class="buyback-transaction-detail-header">
            <div>
                <p>Informasi barang dan hasil pemeriksaan QC.</p>
                <strong>{{ $item->production_code_snapshot ?: $item->identification_code ?: 'Detail barang' }}</strong>
            </div>

            <x-filament::button
                tag="a"
                color="gray"
                icon="heroicon-o-arrow-left"
                href="{{ \App\Filament\Resources\BuybackItemResource::getUrl('index') }}"
            >
                Kembali ke transaksi buyback selesai
            </x-filament::button>
        </section>

        <section class="buyback-transaction-items">
            <div class="buyback-transaction-items-heading">
                <div>
                    <h2>Identitas barang</h2>
                    <p>Data barang buyback dan transaksi terkait.</p>
                </div>
            </div>

            <div class="buyback-transaction-summary">
                <div>
                    <span>Kode identifikasi</span>
                    <strong>{{ $item->identification_code ?: '—' }}</strong>
                </div>
                <div>
                    <span>Metode identifikasi</span>
                    <strong>{{ $this->identificationMethodLabel($item->identification_method) }}</strong>
                </div>
                <div>
                    <span>Nomor transaksi</span>
                    <strong>{{ $item->transaction?->transaction_number ?: '—' }}</strong>
                </div>
                <div>
                    <span>Channel</span>
                    <strong>{{ $item->transaction?->channelNameForHistory() ?: '—' }}</strong>
                </div>
                <div>
                    <span>Jenis emas</span>
                    <strong>{{ $item->goldTypeLabelForHistory() ?: '—' }}</strong>
                </div>
                <div>
                    <span>Produk emas</span>
                    <strong>{{ $item->production_code_snapshot ?? $item->goldProduct?->production_code ?? '—' }}</strong>
                </div>
                <div>
                    <span>Kode produksi</span>
                    <strong>{{ $item->production_code_snapshot ?: '—' }}</strong>
                </div>
                <div>
                    <span>Kode EMA</span>
                    <strong>{{ $item->ema_code_snapshot ?: '—' }}</strong>
                </div>
                <div>
                    <span>Berat</span>
                    <strong>{{ $item->weight_snapshot !== null ? rtrim(rtrim(number_format((float) $item->weight_snapshot, 3, ',', '.'), '0'), ',').' g' : '—' }}</strong>
                </div>
                <div>
                    <span>Keaslian</span>
                    <strong>{{ $item->authenticity_snapshot ?: '—' }}</strong>
                </div>
                <div>
                    <span>Status barang</span>
                    <strong>
                        <span @class([
                            'buyback-detail-badge',
                            'is-complete' => $item->item_status === 'approved',
                            'is-rejected' => $item->item_status === 'rejected',
                        ])>
                            {{ $this->itemStatusLabel($item->item_status) }}
                        </span>
                    </strong>
                </div>
            </div>
        </section>

        <section class="buyback-transaction-items">
            <div class="buyback-transaction-items-heading">
                <div>
                    <h2>Hasil pemeriksaan QC</h2>
                    <p>Ringkasan pemeriksaan dan rincian checklist.</p>
                </div>
                <span @class([
                    'buyback-detail-badge',
                    'is-complete' => $item->inspection?->result_status === 'approved',
                    'is-rejected' => $item->inspection?->result_status === 'rejected',
                ])>
                    {{ $this->inspectionStatusLabel($item->inspection?->result_status) }}
                </span>
            </div>

            @if ($item->inspection)
                <div class="buyback-transaction-summary">
                    <div>
                        <span>Pemeriksa</span>
                        <strong>{{ $item->inspection->inspectorNameForHistory() ?: '—' }}</strong>
                    </div>
                    <div>
                        <span>Departemen</span>
                        <strong>{{ $item->inspection->inspectorDepartmentNameForHistory() ?: '—' }}</strong>
                    </div>
                    <div>
                        <span>Waktu pemeriksaan</span>
                        <strong>{{ $item->inspection->inspected_at?->timezone('Asia/Jakarta')->format('d M Y H.i') ?: '—' }}</strong>
                    </div>
                    <div>
                        <span>Hasil rekomendasi</span>
                        <strong>{{ $item->inspection->recommendationLabelForHistory() ?? '—' }}</strong>
                    </div>
                    @if (filled($item->inspection->recommendationNoteForHistory()))
                        <div>
                            <span>Catatan rekomendasi</span>
                            <strong>{{ $item->inspection->recommendationNoteForHistory() }}</strong>
                        </div>
                    @endif
                    @if (filled($item->inspection->qc_notes))
                        <div>
                            <span>Catatan QC</span>
                            <strong>{{ $item->inspection->qc_notes }}</strong>
                        </div>
                    @endif
                    @if ($item->inspection->rejection_reason)
                        <div>
                            <span>Alasan penolakan</span>
                            <strong>{{ $item->inspection->rejection_reason }}</strong>
                        </div>
                    @endif
                </div>

                @if ($item->inspection->details->isNotEmpty())
                    <div class="buyback-transaction-table-wrap">
                        <table class="buyback-transaction-table">
                            <thead>
                                <tr>
                                    <th>Checklist</th>
                                    <th>Hasil</th>
                                    <th>Catatan</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($item->inspection->details as $detail)
                                    <tr>
                                        <td>{{ $detail->checklistNameForHistory() ?? '—' }}</td>
                                        <td>
                                            @if ($detail->manual_value !== null)
                                                {{ mb_strtolower(trim((string) $detail->checklistNameForHistory())) === 'berat emas'
                                                    ? \App\Filament\Widgets\WeightDiscrepancies::formatWeight((float) $detail->manual_value).' g'
                                                    : $detail->manual_value }}
                                                @if (filled($detail->conditionDescriptionForHistory()))
                                                    <small class="block">{{ $detail->conditionDescriptionForHistory() }}</small>
                                                @endif
                                                @if (mb_strtolower(trim((string) $detail->checklistNameForHistory())) === 'berat emas' && $detail->standard_weight_snapshot !== null)
                                                    <small class="block">
                                                        Standar {{ \App\Filament\Widgets\WeightDiscrepancies::formatWeight((float) $detail->standard_weight_snapshot) }} g
                                                        · Selisih {{ \App\Filament\Widgets\WeightDiscrepancies::formatWeight((float) $detail->weight_difference_snapshot) }} g
                                                        @if ($detail->tolerance_minimum_snapshot !== null)
                                                            · Toleransi {{ \App\Filament\Widgets\WeightDiscrepancies::formatWeight((float) $detail->tolerance_minimum_snapshot) }}
                                                            – {{ \App\Filament\Widgets\WeightDiscrepancies::formatWeight((float) $detail->tolerance_maximum_snapshot) }} g
                                                        @endif
                                                    </small>
                                                @endif
                                            @else
                                                {{ $this->inspectionDetailValue($detail) }}
                                            @endif
                                            @if ($detail->scale_value_snapshot !== null)
                                                <small class="block">
                                                    Skala {{ $detail->scale_value_snapshot }} ·
                                                    {{ number_format((float) $detail->scale_percentage_snapshot, 2, ',', '.') }}% ·
                                                    Skor {{ number_format((float) $detail->score_snapshot, 2, ',', '.') }}
                                                </small>
                                            @endif
                                        </td>
                                        <td>{{ $detail->notes ?: '—' }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @else
                    <div class="buyback-transaction-empty">
                        Belum ada rincian checklist pemeriksaan.
                    </div>
                @endif
            @else
                <div class="buyback-transaction-empty">
                    Barang ini belum memiliki hasil pemeriksaan QC.
                </div>
            @endif
        </section>
    </div>
</x-filament-panels::page>
