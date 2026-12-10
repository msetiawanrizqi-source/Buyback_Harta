<x-filament-panels::page>
    <ol class="receipt-progress" aria-label="Tahapan transaksi buyback">
        <li class="receipt-progress-step is-complete">
            <span class="receipt-progress-number">1</span>
            <span class="receipt-progress-copy">
                <strong>Informasi penerimaan</strong>
                <small>Selesai</small>
            </span>
        </li>
        <li class="receipt-progress-step is-complete">
            <span class="receipt-progress-number">2</span>
            <span class="receipt-progress-copy">
                <strong>Verifikasi BuyBack</strong>
                <small>Selesai</small>
            </span>
        </li>
        <li class="receipt-progress-step is-complete">
            <span class="receipt-progress-number">3</span>
            <span class="receipt-progress-copy">
                <strong>Pemeriksaan Emas</strong>
                <small>Selesai</small>
            </span>
        </li>
        <li class="receipt-progress-step is-active">
            <span class="receipt-progress-number">4</span>
            <span class="receipt-progress-copy">
                <strong>Penyelesaian</strong>
                <small>{{ $this->transaction->transaction_status === 'completed' ? 'Selesai' : 'Konfirmasi' }}</small>
            </span>
        </li>
    </ol>

    <div class="buyback-completion-layout">
        <section class="buyback-completion-card">
            <div class="buyback-completion-heading">
                <div>
                    <h2>Konfirmasi penyelesaian</h2>
                    <p>Pastikan seluruh barang sudah diperiksa dan keputusan akhir sudah ditetapkan oleh petugas.</p>
                </div>
                <span @class([
                    'buyback-completion-badge',
                    'is-'.\App\Models\BuybackTransaction::transactionStatusColor($this->transaction->transaction_status) => true,
                ])>
                    {{ \App\Models\BuybackTransaction::transactionStatusLabel($this->transaction->transaction_status) }}
                </span>
            </div>

            <dl class="buyback-completion-summary">
                <div>
                    <dt>Nomor transaksi</dt>
                    <dd>{{ $this->transaction->transaction_number }}</dd>
                </div>
                <div>
                    <dt>Channel</dt>
                    <dd>{{ $this->transaction->channel?->channel_name ?? '—' }}</dd>
                </div>
                <div>
                    <dt>Jumlah barang</dt>
                    <dd>{{ $this->items->count() }}</dd>
                </div>
            </dl>
        </section>

        @php
            $itemTypeTotals = collect([
                'Micro Goldbar',
                'Small Goldbar',
                'Goldbar',
            ])->map(function (string $label): array {
                $items = $this->items->filter(fn ($item): bool => \App\Models\BuybackTransaction::goldTypeLabel(
                    $item->goldType?->type_name,
                    is_numeric($item->weight_snapshot) ? (float) $item->weight_snapshot : null,
                ) === $label);
                $totalWeight = $items->sum(function ($item) use ($label): float {
                    $weight = $label === 'Goldbar'
                        ? $item->inspection?->details->firstWhere('checklist_name_snapshot', 'Berat Emas')?->manual_value
                        : $item->weight_snapshot;

                    return is_numeric($weight) ? (float) $weight : 0;
                });

                return [
                    'name' => $label,
                    'count' => $items->count(),
                    'weight' => $totalWeight,
                ];
            })->filter(fn (array $type): bool => $type['count'] > 0);
            $allTypesTotalWeight = $itemTypeTotals->sum('weight');
        @endphp

        <section class="buyback-completion-card buyback-completion-items-card">
            <div class="buyback-completion-list-heading">
                <h2>Daftar barang</h2>
                <div class="buyback-completion-filters">
                    <label class="buyback-completion-status-filter">
                        <span class="sr-only">Filter status pemeriksaan</span>
                        <select wire:model.live="statusFilter" aria-label="Filter status pemeriksaan">
                            <option value="all">Semua status</option>
                            <option value="approved">Lolos</option>
                            <option value="rejected">Ditolak</option>
                            <option value="pending">Belum diperiksa</option>
                        </select>
                    </label>
                    <label class="qc-search-field">
                        <span class="sr-only">Cari barang</span>
                        <input
                            type="search"
                            wire:model.live.debounce.250ms="itemSearch"
                            placeholder="Cari kode, jenis emas, atau status..."
                            aria-label="Cari barang"
                        >
                    </label>
                </div>
            </div>
            <div @class(['buyback-completion-table-wrap', 'is-scrollable' => $this->filteredItems->count() > 10])>
            <table class="buyback-completion-table">
                <thead>
                    <tr>
                        <th>No</th>
                        <th>Barang</th>
                        <th>Jenis emas</th>
                        <th>Berat</th>
                        <th>Berat QC</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($this->filteredItems as $index => $item)
                        @php
                            $isKilobar = mb_strtolower(trim($item->goldType?->type_name ?? '')) === 'kilobar';
                            $measuredWeight = $item->inspection?->details
                                ->firstWhere('checklist_name_snapshot', 'Berat Emas')?->manual_value;
                            $weight = $isKilobar ? $measuredWeight : $item->weight_snapshot;
                        @endphp
                        <tr>
                            <td>{{ str_pad((string) ($index + 1), 2, '0', STR_PAD_LEFT) }}</td>
                            <td>
                                {{ $isKilobar
                                    ? ($item->ema_code_snapshot ?: '—')
                                    : ($item->production_code_snapshot ?: $item->identification_code) }}
                            </td>
                            <td>{{ \App\Models\BuybackTransaction::goldTypeLabel(
                                $item->goldType?->type_name,
                                is_numeric($item->weight_snapshot) ? (float) $item->weight_snapshot : null,
                            ) ?? '—' }}</td>
                            <td>{{ $weight !== null ? rtrim(rtrim(number_format((float) $weight, 3, ',', '.'), '0'), ',').' g' : '—' }}</td>
                            <td>{{ $measuredWeight !== null ? rtrim(rtrim(number_format((float) $measuredWeight, 3, ',', '.'), '0'), ',').' g' : '—' }}</td>
                            <td>
                                @if ($item->inspection?->result_status === 'approved')
                                    <span class="qc-status is-passed">Lolos</span>
                                @elseif ($item->inspection?->result_status === 'rejected')
                                    <span class="qc-status is-failed">Ditolak</span>
                                @else
                                    <span class="qc-status is-pending">Belum diperiksa</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="qc-empty-state">
                                Tidak ada barang yang cocok dengan pencarian atau filter.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
            </div>
        </section>

        @if ($itemTypeTotals->isNotEmpty())
            <section class="buyback-completion-card buyback-completion-totals">
                <h3>Jumlah total per jenis emas</h3>
                <div class="buyback-completion-table-wrap">
                    <table class="buyback-completion-table">
                        <thead>
                            <tr>
                                <th>Jenis emas</th>
                                <th>Jumlah</th>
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
                                <th>{{ $this->items->count() }}</th>
                                <th>{{ rtrim(rtrim(number_format($allTypesTotalWeight, 3, ',', '.'), '0'), ',') }} g</th>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>
        @endif

        <div class="buyback-completion-actions">
            <x-filament::button
                tag="a"
                color="gray"
                icon="heroicon-o-arrow-left"
                href="{{ \App\Filament\Resources\BuybackTransactionResource::getUrl() }}"
            >
                Kembali ke transaksi buyback
            </x-filament::button>
            @if ($this->transaction->transaction_status !== 'completed')
                <x-filament::button
                    color="primary"
                    icon="heroicon-o-check-circle"
                    wire:click="completeTransaction"
                >
                    Selesaikan transaksi
                </x-filament::button>
            @endif
        </div>
    </div>
</x-filament-panels::page>
