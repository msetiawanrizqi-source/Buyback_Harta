<x-filament-panels::page>
    @php
        $mintedItems = $this->transactionItems->filter(
            fn ($item): bool => in_array(
                \App\Models\BuybackTransaction::goldTypeLabel(
                    $item->goldType?->type_name,
                    is_numeric($item->weight_snapshot) ? (float) $item->weight_snapshot : null,
                ),
                ['Micro Goldbar', 'Small Goldbar'],
                true,
            ),
        )->filter(fn ($item): bool => $this->matchesSearch($this->mintedSearch, [
            $item->production_code_snapshot,
            $item->identification_code,
            match ($item->inspection?->result_status) {
                'approved' => 'Lolos',
                'rejected' => 'Ditolak',
                default => 'Belum diperiksa',
            },
            $item->inspection?->inspector?->full_name,
        ]) && $this->matchesStatusFilter(
            $this->mintedStatusFilter,
            $item->inspection?->result_status,
        ))->sortBy(fn ($item): array => [
            \App\Models\BuybackTransaction::goldTypeLabel(
                $item->goldType?->type_name,
                is_numeric($item->weight_snapshot) ? (float) $item->weight_snapshot : null,
            ) === 'Micro Goldbar' ? 0 : 1,
            is_numeric($item->weight_snapshot) ? (float) $item->weight_snapshot : PHP_FLOAT_MAX,
            $item->getKey(),
        ])->values();
        $mintedItemCount = $this->transactionItems->filter(
            fn ($item): bool => in_array(
                \App\Models\BuybackTransaction::goldTypeLabel(
                    $item->goldType?->type_name,
                    is_numeric($item->weight_snapshot) ? (float) $item->weight_snapshot : null,
                ),
                ['Micro Goldbar', 'Small Goldbar'],
                true,
            ),
        )->count();
        $kilobarItems = $this->transactionItems->filter(
            fn ($item): bool => \App\Models\BuybackTransaction::goldTypeLabel(
                $item->goldType?->type_name,
                is_numeric($item->weight_snapshot) ? (float) $item->weight_snapshot : null,
            ) === 'Goldbar',
        )->values();
        $kilobarItemCount = $kilobarItems->count();
        $kilobarItems = $kilobarItems->filter(function ($item) {
            $inspection = $item->inspection;
            $bullionProtect = $inspection?->details->firstWhere('checklist_name_snapshot', 'BullionProtect');
            $weight = $inspection?->details->firstWhere('checklist_name_snapshot', 'Berat Emas');

            return $this->matchesSearch($this->kilobarSearch, [
                $item->ema_code_snapshot,
                match ($bullionProtect?->result) {
                    'pass' => 'Ada dan kondisi baik',
                    'fail' => 'Tidak ada',
                    'damaged' => 'Ada, tetapi rusak',
                    default => 'Belum diperiksa',
                },
                $bullionProtect?->notes,
                match ($weight?->result) {
                    'pass', 'measured' => 'Sesuai',
                    'fail' => 'Tidak sesuai',
                    default => 'Belum diperiksa',
                },
                $weight?->manual_value,
                $weight?->notes,
                match ($inspection?->result_status) {
                    'approved' => 'Lolos',
                    'rejected' => 'Ditolak',
                    default => 'Belum diperiksa',
                },
                $inspection?->inspector?->full_name,
            ]) && $this->matchesStatusFilter(
                $this->kilobarStatusFilter,
                $inspection?->result_status,
            );
        });
        $kilobarTargetCount = $this->transaction->itemTypeTargets
            ->filter(fn ($target): bool => mb_strtolower(trim($target->goldType?->type_name ?? '')) === 'kilobar')
            ->sum('quantity');
        $hasKilobarFilter = trim($this->kilobarSearch) !== '' || $this->kilobarStatusFilter !== 'all';
        $pendingKilobarSlotCount = $this->kilobarStatusFilter === 'pending'
            && $this->matchesSearch($this->kilobarSearch, ['Belum diperiksa'])
                ? max(0, $kilobarTargetCount - $kilobarItemCount)
                : 0;
        $hasMintedFilter = trim($this->mintedSearch) !== '' || $this->mintedStatusFilter !== 'all';
        $kilobarRowCount = $hasKilobarFilter
            ? $kilobarItems->count() + $pendingKilobarSlotCount
            : max($kilobarItems->count(), $kilobarTargetCount);
    @endphp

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
        <li class="receipt-progress-step is-active">
            <span class="receipt-progress-number">3</span>
            <span class="receipt-progress-copy">
                <strong>Pemeriksaan Emas</strong>
                <small>{{ $this->inspectedItemCount() }} dari {{ $this->transaction->expected_item_count }} barang diperiksa</small>
            </span>
        </li>
        <li class="receipt-progress-step">
            <span class="receipt-progress-number">4</span>
            <span class="receipt-progress-copy">
                <strong>Penyelesaian</strong>
                <small>Menunggu</small>
            </span>
        </li>
    </ol>

    <div class="qc-page">
        <div class="qc-page-heading">
            <div>
                <p>{{ $this->transaction->transaction_number }} · {{ $this->transaction->channel?->channel_name ?? '—' }}</p>
            </div>
            <div class="qc-page-actions">
                <x-filament::button
                    tag="a"
                    color="gray"
                    icon="heroicon-o-arrow-left"
                    href="{{ $this->verifyBuybackUrl() }}"
                >
                    Kembali
                </x-filament::button>
            </div>
        </div>

        <section class="qc-card qc-items-card">
            <div class="qc-card-heading">
                <div>
                    <h3>Daftar barang Micro Goldbar/Small Goldbar</h3>
                    <p>Status barang yang sudah dipindai dalam transaksi ini.</p>
                </div>
                <span class="qc-count-badge">
                    {{ $this->inspectedItemCount() }} dari {{ $this->transaction->expected_item_count }} barang diperiksa
                </span>
            </div>

            @if ($this->hasReachedItemTarget() && ! $this->canCompleteTransaction())
                <div class="qc-info-notice" role="status">
                    Target barang sudah dipindai. Selesaikan pemeriksaan setiap barang agar dapat melanjutkan ke penyelesaian.
                </div>
            @endif

            <div class="qc-table-filters">
                <label class="qc-status-filter">
                    <span class="sr-only">Filter status Micro Goldbar/Small Goldbar</span>
                    <select wire:model.live="mintedStatusFilter" aria-label="Filter status Micro Goldbar/Small Goldbar">
                        <option value="all">Semua status</option>
                        <option value="approved">Lolos</option>
                        <option value="rejected">Ditolak</option>
                        <option value="pending">Belum diperiksa</option>
                    </select>
                </label>
                <label class="qc-search-field">
                    <span class="sr-only">Cari barang Micro Goldbar/Small Goldbar</span>
                    <input
                        type="search"
                        wire:model.live.debounce.250ms="mintedSearch"
                        placeholder="Cari kode produksi atau status..."
                        aria-label="Cari barang Micro Goldbar/Small Goldbar"
                    >
                </label>
            </div>

            <div class="qc-table-wrap">
                <table class="qc-items-table">
                    <thead>
                        <tr>
                            <th>No</th>
                            <th>Kode Produksi</th>
                            <th>Berat</th>
                            <th>Status</th>
                            <th>Pemeriksa</th>
                            <th>Waktu</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($mintedItems as $index => $transactionItem)
                            @php
                                $itemInspection = $transactionItem->inspection;
                            @endphp
                            <tr wire:key="qc-item-{{ $transactionItem->getKey() }}">
                                <td>{{ str_pad((string) ($index + 1), 2, '0', STR_PAD_LEFT) }}</td>
                                <td>{{ $transactionItem->production_code_snapshot ?: $transactionItem->identification_code }}</td>
                                <td>{{ $transactionItem->weight_snapshot !== null ? rtrim(rtrim(number_format((float) $transactionItem->weight_snapshot, 3, ',', '.'), '0'), ',').' g' : '—' }}</td>
                                <td>
                                    @if ($itemInspection?->result_status === 'approved')
                                        <span class="qc-status is-passed">Lolos</span>
                                    @elseif ($itemInspection?->result_status === 'rejected')
                                        <span class="qc-status is-failed">Ditolak</span>
                                    @else
                                        <span class="qc-status is-pending">Belum diperiksa</span>
                                    @endif
                                </td>
                                <td>{{ $itemInspection?->inspector?->full_name ?? '—' }}</td>
                                <td>{{ $itemInspection?->inspected_at?->timezone('Asia/Jakarta')->format('d M Y H.i') ?? '—' }}</td>
                                <td>
                                    <button
                                        type="button"
                                        class="qc-select-button"
                                        wire:click="openInspection({{ $transactionItem->getKey() }})"
                                        @disabled($this->transaction->transaction_status === 'completed')
                                    >
                                        {{ $itemInspection ? 'Ubah' : 'Periksa' }}
                                    </button>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="qc-empty-state">
                                    {{ $hasMintedFilter ? 'Tidak ada barang yang cocok dengan pencarian atau filter.' : 'Belum ada barang yang dipindai.' }}
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>

        <section class="qc-card qc-items-card">
            <div class="qc-card-heading">
                <div>
                    <h3>Daftar barang Goldbar</h3>
                    <p>Barang Goldbar yang menunggu pemeriksaan manual.</p>
                </div>
            </div>

            <div class="qc-table-filters">
                <label class="qc-status-filter">
                    <span class="sr-only">Filter status Goldbar</span>
                    <select wire:model.live="kilobarStatusFilter" aria-label="Filter status Goldbar">
                        <option value="all">Semua status</option>
                        <option value="approved">Lolos</option>
                        <option value="rejected">Ditolak</option>
                        <option value="pending">Belum diperiksa</option>
                    </select>
                </label>
                <label class="qc-search-field">
                    <span class="sr-only">Cari barang Goldbar</span>
                    <input
                        type="search"
                        wire:model.live.debounce.250ms="kilobarSearch"
                        placeholder="Cari Kode EMA, kondisi, status..."
                        aria-label="Cari barang Goldbar"
                    >
                </label>
            </div>

            <div class="qc-table-wrap">
                <table class="qc-items-table">
                    <thead>
                        <tr>
                            <th>No</th>
                            <th>Kode EMA</th>
                            <th>BullionProtect</th>
                            <th>Berat</th>
                            <th>Status</th>
                            <th>Pemeriksa</th>
                            <th>Waktu</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @if ($kilobarRowCount > 0)
                            @for ($index = 0; $index < $kilobarRowCount; $index++)
                                @php
                                    $rowIndex = $index < $kilobarItems->count()
                                        ? $kilobarItems->keys()->get($index)
                                        : $kilobarItemCount + $index - $kilobarItems->count();
                                    $transactionItem = $kilobarItems->get($rowIndex);
                                    $itemInspection = $transactionItem?->inspection;
                                    $bullionProtectDetail = $itemInspection?->details
                                        ->firstWhere('checklist_name_snapshot', 'BullionProtect');
                                    $bullionProtectResult = $bullionProtectDetail?->result;
                                    $weightDetail = $itemInspection?->details
                                        ->firstWhere('checklist_name_snapshot', 'Berat Emas');
                                @endphp
                                <tr wire:key="qc-kilobar-row-{{ $index }}">
                                    <td>{{ str_pad((string) ($mintedItemCount + $rowIndex + 1), 2, '0', STR_PAD_LEFT) }}</td>
                                    <td>{{ $transactionItem?->ema_code_snapshot ?: '—' }}</td>
                                    <td>
                                        @if ($bullionProtectResult === 'pass')
                                            Ada dan kondisi baik
                                        @elseif ($bullionProtectResult === 'fail')
                                            Tidak ada
                                            @if (filled($bullionProtectDetail?->notes))
                                                <small>{{ $bullionProtectDetail->notes }}</small>
                                            @endif
                                        @elseif ($bullionProtectResult === 'damaged')
                                            Ada, tetapi rusak
                                            @if (filled($bullionProtectDetail?->notes))
                                                <small>{{ $bullionProtectDetail->notes }}</small>
                                            @endif
                                        @else
                                            —
                                        @endif
                                    </td>
                                    <td>
                                        @if (is_numeric($weightDetail?->manual_value))
                                            {{ rtrim(rtrim(number_format((float) $weightDetail->manual_value, 3, ',', '.'), '0'), ',') }} gram
                                            @if ($weightDetail->result === 'fail')
                                                <small>Tidak sesuai</small>
                                                @if (filled($weightDetail->notes))
                                                    <small>{{ $weightDetail->notes }}</small>
                                                @endif
                                            @endif
                                        @else
                                            —
                                        @endif
                                    </td>
                                    <td>
                                        @if ($itemInspection?->result_status === 'approved')
                                            <span class="qc-status is-passed">Lolos</span>
                                        @elseif ($itemInspection?->result_status === 'rejected')
                                            <span class="qc-status is-failed">Ditolak</span>
                                        @else
                                            <span class="qc-status is-pending">Belum diperiksa</span>
                                        @endif
                                    </td>
                                    <td>{{ $itemInspection?->inspector?->full_name ?? '—' }}</td>
                                    <td>{{ $itemInspection?->inspected_at?->timezone('Asia/Jakarta')->format('d M Y H.i') ?? '—' }}</td>
                                    <td>
                                        <button
                                            type="button"
                                            class="qc-select-button"
                                            wire:click="openKilobarInspection({{ $rowIndex }})"
                                            @disabled($this->transaction->transaction_status === 'completed')
                                        >
                                            {{ $itemInspection ? 'Ubah' : 'Periksa' }}
                                        </button>
                                    </td>
                                </tr>
                            @endfor
                        @else
                            <tr>
                                <td colspan="8" class="qc-empty-state">
                                    {{ $hasKilobarFilter ? 'Tidak ada barang yang cocok dengan pencarian atau filter.' : 'Belum ada barang Goldbar.' }}
                                </td>
                            </tr>
                        @endif
                    </tbody>
                </table>
            </div>
        </section>

        <div class="qc-bottom-actions">
            @if ($this->canCompleteTransaction() && auth()->user()?->can('buyback.complete'))
                <x-filament::button
                    tag="a"
                    color="primary"
                    icon="heroicon-o-check-circle"
                    href="{{ \App\Filament\Pages\CompleteBuyback::getUrl(['transaction' => $transactionId]) }}"
                >
                    Lanjut ke penyelesaian
                </x-filament::button>
            @endif
        </div>
    </div>

    @php
        $modalItem = $this->creatingKilobarItem ? null : $this->item;
        $modalInspection = $this->creatingKilobarItem ? null : $this->inspection;
        $modalInspector = $modalInspection?->inspector ?? auth()->user();
    @endphp

    <x-filament::modal id="qc-inspection-modal" width="7xl" stickyFooter>
        <form x-on:submit.prevent="window.confirmQcInspectionSave($wire)" class="qc-modal-form">
            <header class="qc-modal-heading">
                <div>
                    <h2>
                        Pemeriksaan Emas (QC) —
                        {{ $this->creatingKilobarItem ? 'Barang Goldbar Baru' : ($modalItem->production_code_snapshot ?: $modalItem->identification_code) }}
                    </h2>
                    <p>
                        {{ $this->creatingKilobarItem ? 'Goldbar · Masukkan kode EMA dan hasil pemeriksaan.' : (\App\Models\BuybackTransaction::goldTypeLabel(
                            $modalItem?->goldType?->type_name,
                            is_numeric($modalItem?->weight_snapshot) ? (float) $modalItem->weight_snapshot : null,
                        ) ?? 'Emas') }}
                        @if ($modalItem?->weight_snapshot !== null)
                            · {{ rtrim(rtrim(number_format((float) $modalItem->weight_snapshot, 3, ',', '.'), '0'), ',') }} gram
                        @endif
                    </p>
                </div>
            </header>

            @if ($this->checklists->isEmpty())
                <div class="qc-info-notice" role="alert">
                    Checklist pemeriksaan untuk jenis emas ini belum tersedia. Hubungi administrator sebelum melanjutkan.
                </div>
            @else
                <div class="qc-modal-grid">
                    <div class="qc-modal-main">
                        <section class="qc-modal-panel">
                            <h3>Identitas barang</h3>
                            <div class="qc-modal-identity">
                                @if ($this->itemIsKilobar)
                                    <label class="qc-modal-field">
                                        <span>Kode EMA @unless ($this->emaCodeMismatch)<strong>*</strong>@endunless</span>
                                        <div class="flex items-center gap-2">
                                            <span aria-hidden="true">EMA-</span>
                                            <input
                                                type="text"
                                                wire:model="manualEmaCode"
                                                inputmode="numeric"
                                                pattern="[0-9]*"
                                                maxlength="100"
                                                placeholder="Masukkan angka EMA"
                                                @unless ($this->emaCodeMismatch)
                                                    required
                                                @endunless
                                            >
                                        </div>
                                        @error('manualEmaCode')
                                            <small class="qc-modal-error">{{ $message }}</small>
                                        @enderror
                                    </label>
                                    <label class="qc-weight-mismatch-toggle" for="qc-ema-code-mismatch">
                                        <input
                                            id="qc-ema-code-mismatch"
                                            type="checkbox"
                                            wire:change="setEmaCodeMismatch($event.target.checked)"
                                            @checked($this->emaCodeMismatch)
                                            @disabled($this->transaction->transaction_status === 'completed')
                                        >
                                        <span>Kode tidak sesuai</span>
                                    </label>
                                    @if ($this->emaCodeMismatch)
                                        <label class="qc-modal-field" for="qc-ema-code-mismatch-reason">
                                            <span>Alasan ketidaksesuaian <strong>*</strong></span>
                                            <input
                                                id="qc-ema-code-mismatch-reason"
                                                type="text"
                                                wire:model="emaCodeMismatchReason"
                                                maxlength="1000"
                                                placeholder="Masukkan alasan..."
                                                required
                                                @disabled($this->transaction->transaction_status === 'completed')
                                            >
                                            @error('emaCodeMismatchReason')
                                                <small class="qc-modal-error">{{ $message }}</small>
                                            @enderror
                                        </label>
                                    @endif
                                @else
                                    <div>
                                        <span>Kode Produksi</span>
                                        <strong>{{ $modalItem->production_code_snapshot ?: $modalItem->identification_code }}</strong>
                                    </div>
                                @endif
                                @unless ($this->creatingKilobarItem)
                                    @unless ($this->itemIsKilobar)
                                        <div>
                                            <span>Berat QR</span>
                                            <strong>{{ $modalItem->weight_snapshot !== null ? rtrim(rtrim(number_format((float) $modalItem->weight_snapshot, 3, ',', '.'), '0'), ',').' gram' : '—' }}</strong>
                                        </div>
                                        <div>
                                            <span>Jenis Produk</span>
                                            <strong>{{ \App\Models\BuybackTransaction::goldTypeLabel(
                                                $modalItem->goldType?->type_name,
                                                is_numeric($modalItem->weight_snapshot) ? (float) $modalItem->weight_snapshot : null,
                                            ) ?? '—' }}</strong>
                                        </div>
                                    @endunless
                                @endunless
                            </div>
                        </section>

                        <section class="qc-modal-panel">
                            <div class="qc-modal-section-heading">
                                <div>
                                    <h3>Checklist QC</h3>
                                    <p>Isi checklist sesuai jenis pemeriksaan. Hasil akan tersimpan untuk setiap barang.</p>
                                </div>
                            </div>

                            @php
                                $matrixColumns = [];
                                $matrixOptionsByChecklist = [];
                                $matrixChecklists = $this->checklists->reject(
                                    fn ($checklist): bool => $checklist->input_type === 'number'
                                        && mb_strtolower(trim($checklist->checklist_name)) === 'berat emas',
                                );
                                $weightChecklists = $this->checklists->filter(
                                    fn ($checklist): bool => $checklist->input_type === 'number'
                                        && mb_strtolower(trim($checklist->checklist_name)) === 'berat emas',
                                );
                                foreach ($matrixChecklists as $checklist) {
                                    $checklistId = $checklist->getKey();
                                    $matrixOptionsByChecklist[$checklistId] = $checklist->matrixOptions();

                                    foreach ($matrixOptionsByChecklist[$checklistId] as $option) {
                                        $hasMatrixColumn = collect($matrixColumns)->contains(
                                            fn (string $column): bool => mb_strtolower(trim($column))
                                                === mb_strtolower(trim($option['label'])),
                                        );

                                        if (! $hasMatrixColumn) {
                                            $matrixColumns[] = $option['label'];
                                        }
                                    }
                                }
                                $preferredMatrixColumnOrder = [
                                    'ada dan kondisi baik',
                                    'ada, tetapi rusak',
                                    'tidak ada',
                                ];
                                usort($matrixColumns, function (string $first, string $second) use ($preferredMatrixColumnOrder): int {
                                    $firstOrder = array_search(mb_strtolower(trim($first)), $preferredMatrixColumnOrder, true);
                                    $secondOrder = array_search(mb_strtolower(trim($second)), $preferredMatrixColumnOrder, true);

                                    return ($firstOrder === false ? PHP_INT_MAX : $firstOrder)
                                        <=> ($secondOrder === false ? PHP_INT_MAX : $secondOrder);
                                });
                            @endphp
                            <div class="qc-matrix-wrap">
                                <table class="qc-matrix-table">
                                    <thead>
                                        <tr>
                                            <th>Nama item</th>
                                            @foreach ($matrixColumns as $column)
                                                <th>{{ $column }}</th>
                                            @endforeach
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach ($matrixChecklists as $checklist)
                                            @php
                                                $checklistId = $checklist->getKey();
                                                $checklistValue = $this->checklistValues[$checklistId] ?? '';
                                                $isChecklistInvalid = $errors->has("checklistValues.{$checklistId}")
                                                    && blank($checklistValue);
                                                $isBullionProtect = $checklist->input_type === 'checkbox'
                                                    && mb_strtolower(trim($checklist->checklist_name)) === 'bullionprotect';
                                                $checklistOptions = $matrixOptionsByChecklist[$checklistId];
                                            @endphp
                                            <tr wire:key="qc-matrix-checklist-{{ $this->itemId }}-{{ $checklistId }}">
                                                <th scope="row">
                                                    <strong>{{ $checklist->checklist_name }}</strong>
                                                    @if ($checklist->is_required)
                                                        <span @class([
                                                            'qc-required-indicator mt-1 inline-flex items-center rounded-full px-2 py-0.5 text-xs font-medium',
                                                            'is-invalid text-danger-600 dark:text-danger-400 ring-1 ring-inset ring-danger-600' => $isChecklistInvalid,
                                                            'text-gray-500 dark:text-gray-400' => ! $isChecklistInvalid,
                                                        ])>Wajib diisi</span>
                                                    @endif
                                                    @if ($checklist->input_type !== 'select' && $checklist->weight_percentage !== null)
                                                        <small>
                                                            Bobot rekomendasi:
                                                            {{ number_format((float) $checklist->weight_percentage, 2, ',', '.') }}%
                                                        </small>
                                                    @endif
                                                </th>
                                                @foreach ($matrixColumns as $column)
                                                    @php
                                                        $option = collect($checklistOptions)->firstWhere('label', $column);
                                                        $checked = $option !== null && match (true) {
                                                            $checklist->input_type === 'select' => $checklistValue === $option['value'],
                                                            $isBullionProtect => $checklistValue === $option['value'],
                                                            $checklist->input_type === 'checkbox' => in_array(
                                                                $checklistValue,
                                                                [true, false, 1, 0, '1', '0'],
                                                                true,
                                                            ) && (string) (int) (bool) $checklistValue === $option['value'],
                                                            default => false,
                                                        };
                                                    @endphp
                                                    <td>
                                                        @if ($option)
                                                            <label class="qc-matrix-choice">
                                                                <input
                                                                    type="radio"
                                                                    name="qc-checklist-{{ $checklistId }}"
                                                                    value="{{ $option['value'] }}"
                                                                    aria-label="{{ $checklist->checklist_name }}: {{ $option['label'] }}"
                                                                    @checked($checked)
                                                                    @if ($checklist->input_type === 'select')
                                                                        wire:change="setSelectChecklistValue({{ $checklistId }}, $event.target.value)"
                                                                    @elseif ($isBullionProtect)
                                                                        wire:change="setChecklistValue({{ $checklistId }}, $event.target.value)"
                                                                    @else
                                                                        wire:change="setCheckboxChecklistValue({{ $checklistId }}, $event.target.value)"
                                                                    @endif
                                                                    @disabled($this->transaction->transaction_status === 'completed')
                                                                >
                                                                <small>
                                                                    {{ ($option['weight_percentage'] ?? null) !== null
                                                                        ? number_format((float) $option['weight_percentage'], 0, ',', '.').'%'
                                                                        : '—' }}
                                                                </small>
                                                            </label>
                                                        @else
                                                            <span class="qc-matrix-empty">—</span>
                                                        @endif
                                                    </td>
                                                @endforeach
                                            </tr>
                                            @if ($checklist->input_type === 'number')
                                                <tr class="qc-matrix-detail-row" wire:key="qc-matrix-value-{{ $checklistId }}">
                                                    <th scope="row">
                                                        {{ $checklist->checklist_name.' — hasil ukur' }}
                                                    </th>
                                                    <td colspan="{{ max(1, count($matrixColumns)) }}">
                                                        <label class="qc-matrix-measurement">
                                                            <span>Nilai hasil ukur <strong>*</strong></span>
                                                            <span class="qc-modal-input-with-unit">
                                                                <input
                                                                    id="qc-checklist-{{ $checklistId }}"
                                                                    type="number"
                                                                    min="0.001"
                                                                    max="999999999.999"
                                                                    step="0.001"
                                                                    inputmode="decimal"
                                                                    wire:model.live="checklistValues.{{ $checklistId }}"
                                                                    placeholder="0.000"
                                                                    @disabled($this->transaction->transaction_status === 'completed')
                                                                >
                                                            </span>
                                                            @error("checklistValues.{$checklistId}")
                                                                <small class="qc-modal-error">{{ $message }}</small>
                                                            @enderror
                                                        </label>
                                                    </td>
                                                </tr>
                                            @endif
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                            <div class="qc-matrix-notes">
                                @foreach ($matrixChecklists as $checklist)
                                    @php
                                        $checklistId = $checklist->getKey();
                                        $checklistValue = $this->checklistValues[$checklistId] ?? '';
                                        $isBullionProtect = $checklist->input_type === 'checkbox'
                                            && mb_strtolower(trim($checklist->checklist_name)) === 'bullionprotect';
                                        $selectedResponseOption = collect($checklist->response_options ?? [])
                                            ->firstWhere('label', $checklistValue);
                                        $needsChecklistNote = ($isBullionProtect
                                            && in_array($checklistValue, ['missing', 'damaged'], true))
                                            || ($selectedResponseOption
                                                && $selectedResponseOption['result'] === 'fail'
                                                && ($selectedResponseOption['requires_note'] ?? false));
                                    @endphp
                                    @if ($needsChecklistNote)
                                        <label class="qc-matrix-note-field" for="qc-checklist-note-{{ $checklistId }}" wire:key="qc-matrix-note-{{ $checklistId }}">
                                            <span>{{ $checklist->checklist_name }} — {{ $isBullionProtect
                                                ? ($checklistValue === 'missing' ? 'Alasan tidak ada' : 'Alasan kerusakan')
                                                : ($selectedResponseOption['note_label'] ?: 'Alasan tidak sesuai') }} <strong>*</strong></span>
                                            <input
                                                id="qc-checklist-note-{{ $checklistId }}"
                                                type="text"
                                                wire:model="checklistNotes.{{ $checklistId }}"
                                                maxlength="1000"
                                                placeholder="Tuliskan alasan"
                                                @disabled($this->transaction->transaction_status === 'completed')
                                            >
                                            @error("checklistNotes.{$checklistId}")
                                                <small class="qc-modal-error">{{ $message }}</small>
                                            @enderror
                                        </label>
                                    @endif
                                @endforeach
                            </div>
                            @foreach ($weightChecklists as $checklist)
                                @php
                                    $checklistId = $checklist->getKey();
                                    $weightCondition = $this->weightCondition((int) $checklistId);
                                @endphp
                                <section class="qc-weight-checklist" wire:key="qc-weight-input-{{ $checklistId }}">
                                    <header class="qc-weight-checklist-heading">
                                        <strong>Input Berat Emas</strong>
                                        @if ($checklist->weight_percentage !== null)
                                            <span>
                                                Bobot rekomendasi: {{ number_format((float) $checklist->weight_percentage, 2, ',', '.') }}%
                                            </span>
                                        @endif
                                    </header>
                                    <div class="qc-weight-checklist-fields">
                                        <label class="qc-modal-field qc-weight-checklist-value" for="qc-checklist-{{ $checklistId }}">
                                            <span>Berat Emas (g) <strong>*</strong></span>
                                            <input
                                                id="qc-checklist-{{ $checklistId }}"
                                                type="number"
                                                min="0.001"
                                                max="999999999.999"
                                                step="0.001"
                                                inputmode="decimal"
                                                wire:model.live="checklistValues.{{ $checklistId }}"
                                                placeholder="0.000"
                                                @disabled($this->transaction->transaction_status === 'completed')
                                            >
                                            @error("checklistValues.{$checklistId}")
                                                <small class="qc-modal-error">{{ $message }}</small>
                                            @enderror
                                        </label>
                                        <label class="qc-weight-mismatch-toggle" for="qc-weight-condition-{{ $checklistId }}">
                                            <input
                                                id="qc-weight-condition-{{ $checklistId }}"
                                                type="checkbox"
                                                wire:change="setWeightMismatch({{ $checklistId }}, $event.target.checked)"
                                                @checked($weightCondition === 'not_matching')
                                                @disabled($this->transaction->transaction_status === 'completed')
                                            >
                                            <span>Berat tidak sesuai</span>
                                        </label>
                                        @if ($weightCondition === 'not_matching')
                                            <label class="qc-modal-field qc-weight-checklist-note" for="qc-checklist-note-{{ $checklistId }}">
                                                <span>Alasan ketidaksesuaian <strong>*</strong></span>
                                                <input
                                                    id="qc-checklist-note-{{ $checklistId }}"
                                                    type="text"
                                                    wire:model="checklistNotes.{{ $checklistId }}"
                                                    maxlength="1000"
                                                    placeholder="Masukkan alasan..."
                                                    @disabled($this->transaction->transaction_status === 'completed')
                                                >
                                                @error("checklistNotes.{$checklistId}")
                                                    <small class="qc-modal-error">{{ $message }}</small>
                                                @enderror
                                            </label>
                                        @endif
                                    </div>
                                </section>
                            @endforeach
                        </section>
                    </div>

                    <aside class="qc-modal-sidebar">
                        <section class="qc-modal-panel qc-modal-result">
                            <h3>Ringkasan hasil</h3>

                            <h4>Ringkasan checklist QC</h4>
                            <dl class="qc-modal-result-list">
                                @foreach ($this->checklists as $checklist)
                                    @php
                                        $checklistValue = $this->checklistValues[$checklist->getKey()] ?? '';
                                        $isBullionProtect = $checklist->input_type === 'checkbox'
                                            && mb_strtolower(trim($checklist->checklist_name)) === 'bullionprotect';
                                        $isWeightChecklist = $checklist->input_type === 'number'
                                            && mb_strtolower(trim($checklist->checklist_name)) === 'berat emas';
                                        $selectedResponseOption = collect($checklist->response_options ?? [])
                                            ->firstWhere('label', $checklistValue);
                                        $weightCondition = $this->weightCondition((int) $checklist->getKey());
                                        $checklistHasResult = $isWeightChecklist
                                            ? (in_array($weightCondition, ['matching', 'not_matching'], true)
                                                && is_numeric($checklistValue) && (float) $checklistValue > 0)
                                            : ($checklist->input_type === 'select'
                                            ? $selectedResponseOption !== null
                                            : ($isBullionProtect
                                            ? in_array($checklistValue, ['present', 'missing', 'damaged'], true)
                                            : ($checklist->input_type === 'checkbox'
                                                ? in_array($checklistValue, [true, false, 1, 0, '1', '0'], true) && $checklistValue !== ''
                                                : is_numeric($checklistValue) && (float) $checklistValue > 0)));
                                    @endphp
                                    <div>
                                        <dt>{{ $checklist->checklist_name }}</dt>
                                        <dd>
                                            @if (! $checklistHasResult)
                                                Belum diisi
                                            @elseif ($checklist->input_type === 'select')
                                                {{ $selectedResponseOption['label'] }}
                                                @if (filled($this->checklistNotes[$checklist->getKey()] ?? null))
                                                    <small>{{ $this->checklistNotes[$checklist->getKey()] }}</small>
                                                @endif
                                            @elseif ($checklist->input_type === 'checkbox' && mb_strtolower(trim($checklist->checklist_name)) === 'bullionprotect')
                                                @if ($checklistValue === 'present')
                                                    Ada dan kondisi baik
                                                @elseif ($checklistValue === 'missing')
                                                    Tidak ada
                                                    @if (filled($this->checklistNotes[$checklist->getKey()] ?? null))
                                                        <small>{{ $this->checklistNotes[$checklist->getKey()] }}</small>
                                                    @endif
                                                @elseif ($checklistValue === 'damaged')
                                                    Ada, tetapi rusak
                                                    @if (filled($this->checklistNotes[$checklist->getKey()] ?? null))
                                                        <small>{{ $this->checklistNotes[$checklist->getKey()] }}</small>
                                                    @endif
                                                @else
                                                    Belum dipilih
                                                @endif
                                            @elseif ($checklist->input_type === 'checkbox')
                                                {{ (bool) $checklistValue ? 'Sesuai' : 'Tidak sesuai' }}
                                            @elseif ($isWeightChecklist)
                                                @if ($weightCondition === 'matching')
                                                    {{ rtrim(rtrim(number_format((float) $checklistValue, 3, ',', '.'), '0'), ',') }} gram
                                                    (Sesuai)
                                                @else
                                                    Berat emas tidak sesuai
                                                @endif
                                                @if ($weightCondition === 'not_matching' && filled($this->checklistNotes[$checklist->getKey()] ?? null))
                                                    <small>{{ $this->checklistNotes[$checklist->getKey()] }}</small>
                                                @endif
                                            @else
                                                {{ rtrim(rtrim(number_format((float) $checklistValue, 3, ',', '.'), '0'), ',') }} gram
                                            @endif
                                        </dd>
                                    </div>
                                @endforeach
                            </dl>
                        </section>

                        <section class="qc-modal-panel qc-modal-audit">
                            <h3>Pencatatan otomatis</h3>
                            <dl class="qc-modal-result-list">
                                <div>
                                    <dt>Nama pemeriksa</dt>
                                    <dd>{{ $modalInspector?->full_name ?? '—' }}</dd>
                                </div>
                                <div>
                                    <dt>Departemen</dt>
                                    <dd>{{ $modalInspector?->department?->department_name ?? '—' }}</dd>
                                </div>
                                <div>
                                    <dt>Tanggal dan waktu</dt>
                                    <dd>{{ ($modalInspection?->inspected_at?->timezone('Asia/Jakarta') ?? now('Asia/Jakarta'))->format('d M Y · H.i') }} WIB</dd>
                                </div>
                            </dl>
                        </section>
                    </aside>
                </div>
            @endif

            <footer class="qc-modal-footer">
                <div class="qc-modal-total-weight">
                    <span>Total bobot hasil QC</span>
                    <strong>
                        @if (($totalWeightScore = $this->displayedRecommendationScore()) !== null)
                            {{ number_format($totalWeightScore, 0, ',', '.') }}%
                        @else
                            Belum dihitung
                        @endif
                    </strong>
                </div>
                <x-filament::button
                    type="submit"
                    color="primary"
                    icon="heroicon-o-check-circle"
                    :disabled="$this->transaction->transaction_status === 'completed' || $this->checklists->isEmpty()"
                >
                    Simpan Hasil Pemeriksaan
                </x-filament::button>
                <x-filament::button
                    type="button"
                    color="gray"
                    x-on:click="$dispatch('close-modal', { id: 'qc-inspection-modal' })"
                >
                    Batal
                </x-filament::button>
            </footer>
        </form>
    </x-filament::modal>
</x-filament-panels::page>
