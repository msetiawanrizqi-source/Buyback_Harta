@php
    $qcScore = $this->displayedRecommendationScore();
    $qcRecommendation = $this->displayedRecommendation();
    $qcRecommendationLabel = $qcRecommendation?->labelForHistory();
    $recommendationRules = $this->transaction->inspectionRecommendationsForHistory() ?? collect();
    $detailsChecklist = $this->scaleDetailsChecklist();
    $detailsWeight = $detailsChecklist ? $this->itemWeightPercentage($detailsChecklist) : null;
    $recommendationColor = in_array($qcRecommendation?->color, [null, 'gray'], true)
        ? 'warning'
        : $qcRecommendation->color;
    $scoreRingClass = match ($recommendationColor) {
        'success' => 'text-success-500 dark:text-success-400',
        'warning' => 'qc-score-ring-warning',
        'danger' => 'text-danger-500 dark:text-danger-400',
        'gray' => 'text-gray-500 dark:text-gray-400',
        default => 'text-primary-500 dark:text-primary-400',
    };
    $recommendationIcon = match ($recommendationColor) {
        'success' => 'heroicon-o-check-circle',
        'warning' => 'heroicon-o-exclamation-triangle',
        'danger' => 'heroicon-o-x-circle',
        default => 'heroicon-o-information-circle',
    };
    $recommendationIconClass = $recommendationColor === 'warning'
        ? 'qc-recommendation-icon-warning'
        : '';
    $recommendationStatusClass = match ($recommendationColor) {
        'success' => 'bg-success-50 text-success-700 dark:bg-success-950 dark:text-success-300',
        'warning' => 'qc-recommendation-current-label-warning',
        'danger' => 'bg-danger-50 text-danger-700 dark:bg-danger-950 dark:text-danger-300',
        'primary', 'info' => 'bg-primary-50 text-primary-700 dark:bg-primary-950 dark:text-primary-300',
        default => 'bg-gray-100 text-gray-700 dark:bg-gray-800 dark:text-gray-200',
    };
    $recommendationRows = $recommendationRules
        ->where('is_active', true)
        ->sortByDesc('minimum_score')
        ->map(function ($rule): array {
            $color = $rule->color && $rule->color !== 'gray' ? $rule->color : 'warning';

            return [
                'rule' => $rule,
                'icon' => match ($color) {
                    'success' => 'heroicon-o-check-circle',
                    'warning' => 'heroicon-o-exclamation-triangle',
                    'danger' => 'heroicon-o-x-circle',
                    default => 'heroicon-o-information-circle',
                },
                'icon_class' => match ($color) {
                    'success' => 'text-success-600 dark:text-success-400',
                    'warning' => 'qc-recommendation-icon-warning',
                    'danger' => 'text-danger-600 dark:text-danger-400',
                    default => 'text-gray-500 dark:text-gray-400',
                },
            ];
        });
@endphp

<div class="qc-custom-layout">
    <main class="qc-custom-layout-main">
        @if ($this->itemIsKilobar)
            <section class="qc-ema-panel">
                <label class="manual-checklist-field qc-ema-field">
                    <span class="manual-checklist-field-label">Kode EMA @unless ($this->emaCodeMismatch)<strong>*</strong>@endunless</span>
                    <div class="qc-ema-input-row">
                        <span class="qc-ema-prefix" aria-hidden="true">EMA-</span>
                        <x-filament::input.wrapper class="qc-ema-input-wrapper">
                            <input
                                class="fi-input block w-full border-none bg-white/0 px-3 py-1.5 text-sm text-gray-950 outline-none transition placeholder:text-gray-400 focus:ring-0 dark:text-white"
                                type="text"
                                wire:model.live="manualEmaCode"
                                inputmode="numeric"
                                pattern="[0-9]*"
                                maxlength="100"
                                placeholder="Masukkan angka EMA"
                                @unless ($this->emaCodeMismatch) required @endunless
                                @disabled($this->transaction->transaction_status === 'completed' || $this->emaCodeMismatch)
                            >
                        </x-filament::input.wrapper>
                    </div>
                    @error('manualEmaCode')
                        <span class="manual-checklist-field-error">{{ $message }}</span>
                    @enderror
                </label>
                <label class="qc-ema-mismatch">
                    <x-filament::input.checkbox
                        wire:change="setEmaCodeMismatch($event.target.checked)"
                        :checked="$this->emaCodeMismatch"
                        :disabled="$this->transaction->transaction_status === 'completed'"
                    />
                    <span class="qc-ema-mismatch-label">Kode EMA tidak sesuai</span>
                </label>
                @if ($this->emaCodeMismatch)
                    <label class="manual-checklist-field sm:col-span-2">
                        <span class="manual-checklist-field-label">Alasan ketidaksesuaian <strong>*</strong></span>
                        <x-filament::input.wrapper>
                            <x-filament::input
                                type="text"
                                wire:model.live="emaCodeMismatchReason"
                                maxlength="1000"
                                required
                                placeholder="Tuliskan alasan"
                            />
                        </x-filament::input.wrapper>
                        @error('emaCodeMismatchReason')
                            <span class="manual-checklist-field-error">{{ $message }}</span>
                        @enderror
                    </label>
                @endif
            </section>
        @endif

        <section class="rounded-xl border border-gray-200 p-3 dark:border-gray-700">
            <div class="mb-3 flex items-center justify-between gap-3">
                <h3 class="font-semibold text-gray-950 dark:text-white">Penilaian Pemeriksaan</h3>
            </div>

            @error('checklistValues')
                <p class="mb-3 text-sm text-danger-600 dark:text-danger-400">{{ $message }}</p>
            @enderror

            <div class="overflow-x-auto">
                <table class="qc-assessment-table w-full min-w-[660px] table-fixed border-collapse text-left text-sm">
                    <thead>
                        <tr class="bg-gray-50 text-xs font-medium text-gray-600 dark:bg-gray-800 dark:text-gray-300">
                            <th class="w-[140px] rounded-l-lg px-2 py-1.5">Item Pemeriksaan</th>
                            <th class="w-[56px] px-1.5 py-1.5 text-center">Bobot</th>
                            <th class="min-w-[270px] px-1.5 py-1.5">
                                <span class="inline-flex items-center gap-1" title="Pilih tombol angka atau kondisi. Keduanya memperbarui nilai dan skor secara otomatis.">
                                    Skala &amp; Kondisi Penilaian
                                    <x-filament::icon icon="heroicon-o-information-circle" class="h-3.5 w-3.5 text-gray-400" aria-hidden="true" />
                                </span>
                            </th>
                            <th class="w-[76px] px-1.5 py-1.5 text-center">Persentase Nilai</th>
                            <th class="w-[88px] rounded-r-lg px-1.5 py-1.5 text-center">
                                Skor
                                <span class="block text-[10px] font-normal">(Bobot × Persentase Nilai / 100)</span>
                            </th>
                        </tr>
                    </thead>
                    <tbody class="qc-assessment-rows">
                        @foreach ($this->checklists as $checklist)
                            @php
                                $checklistId = (int) $checklist->getKey();
                                $scaleOptions = $this->scaleOptionsForChecklist($checklist);
                                $selectedScale = $this->selectedScaleOption($checklist);
                                $itemScore = $this->scoreForChecklist($checklist);
                                $itemWeight = $this->itemWeightPercentage($checklist);
                                $scaleLabel = $scaleOptions === []
                                    ? 'Skala'
                                    : 'Skala '.collect($scaleOptions)->min('value').'–'.collect($scaleOptions)->max('value');
                                $isWeightChecklist = $checklist->isGoldWeightChecklist();
                                $hasWeightToleranceMaster = $checklist->hasWeightToleranceOptions();
                                $standardWeight = $hasWeightToleranceMaster
                                    ? $this->standardWeightForChecklist($checklist)
                                    : null;
                                $systemStandardWeight = $hasWeightToleranceMaster
                                    ? $this->systemStandardWeightForChecklist($checklist)
                                    : null;
                                $isWeightToleranceChecklist = $hasWeightToleranceMaster
                                    && $this->usesWeightToleranceMeasurement($checklist);
                                $actualWeight = $checklistValues[$checklistId] ?? null;
                                $actualWeightExceedsStandard = $standardWeight !== null
                                    && is_numeric($actualWeight)
                                    && (float) $actualWeight > $standardWeight;
                                $weightDifference = $isWeightToleranceChecklist
                                    ? $this->weightDifferenceForChecklist($checklist)
                                    : null;
                            @endphp
                            <tr wire:key="qc-custom-item-{{ $this->itemId }}-{{ $checklistId }}" class="align-middle">
                                <td class="px-2 py-1.5">
                                    <div class="font-semibold text-gray-950 dark:text-white">
                                        {{ $checklist->checklist_name }}
                                        @if ($checklist->is_required)
                                            <span class="text-danger-600" aria-hidden="true">*</span>
                                        @endif
                                    </div>
                                    @if ($checklist->description)
                                        <p class="mt-0.5 text-xs leading-4 text-gray-500">{{ $checklist->description }}</p>
                                    @endif
                                    @if ($checklist->input_type === 'number' && ! $isWeightChecklist)
                                        <label class="mt-1 flex items-center gap-1 text-[11px] text-gray-500">
                                            <span>{{ $isWeightChecklist ? 'Berat Emas (g)' : 'Hasil ukur' }}</span>
                                            <input
                                                class="h-7 w-20 rounded-md border border-gray-300 bg-white px-2 text-xs text-gray-950 dark:border-gray-600 dark:bg-gray-900 dark:text-white"
                                                type="number"
                                                wire:model.live="checklistValues.{{ $checklistId }}"
                                                min="0.001"
                                                max="999999999.999"
                                                step="0.001"
                                                inputmode="decimal"
                                                placeholder="0.000"
                                                @required($checklist->is_required || $isWeightChecklist)
                                                @disabled($this->transaction->transaction_status === 'completed')
                                            >
                                        </label>
                                        @error("checklistValues.{$checklistId}")
                                            <span class="manual-checklist-field-error">{{ $message }}</span>
                                        @enderror
                                    @endif
                                </td>
                                <td class="px-1.5 py-1.5 text-center">
                                    @if ($itemWeight !== null)
                                        <span class="inline-flex min-w-12 justify-center rounded-md bg-primary-50 px-2 py-1 font-semibold text-primary-700 dark:bg-primary-950 dark:text-primary-300">
                                            {{ rtrim(rtrim(number_format($itemWeight, 2, ',', '.'), '0'), ',') }}%
                                        </span>
                                    @else
                                        <span class="text-gray-400">—</span>
                                    @endif
                                </td>
                                <td class="px-1.5 py-1.5">
                                    @if ($isWeightToleranceChecklist)
                                        <div class="space-y-1">
                                            <div class="qc-weight-tolerance-fields grid w-full min-w-0 grid-cols-2 items-start gap-2">
                                                <label class="qc-weight-tolerance-field flex min-w-0 flex-col text-[10px] font-medium text-gray-600 dark:text-gray-300">
                                                    <span class="block whitespace-nowrap leading-4">
                                                        Berat Standar
                                                        @if ($systemStandardWeight === null)
                                                            <strong>*</strong> (gram)
                                                        @else
                                                            (gram)
                                                        @endif
                                                    </span>
                                                    @if ($systemStandardWeight !== null)
                                                        <input
                                                            class="mt-0 mb-0 h-8 w-full min-w-0 rounded-md border border-gray-300 bg-gray-100 px-2 text-xs text-gray-800 dark:border-gray-600 dark:bg-gray-800 dark:text-gray-200"
                                                            type="text"
                                                            value="{{ \App\Filament\Widgets\WeightDiscrepancies::formatWeight($systemStandardWeight) }} g"
                                                            readonly
                                                            aria-readonly="true"
                                                        >
                                                        <span class="mt-0 block min-h-8 font-normal leading-4 text-gray-500">
                                                            Sumber sistem (QR/API)
                                                        </span>
                                                    @else
                                                        <input
                                                            class="mt-0 mb-0 h-8 w-full min-w-0 rounded-md border border-gray-300 bg-white px-2 text-xs text-gray-950 dark:border-gray-600 dark:bg-gray-900 dark:text-white"
                                                            type="number"
                                                            wire:model.live.debounce.300ms="standardWeightValues.{{ $checklistId }}"
                                                            min="0.001"
                                                            max="999999999.999"
                                                            step="0.001"
                                                            inputmode="decimal"
                                                            placeholder="0.000"
                                                            required
                                                            @disabled($this->transaction->transaction_status === 'completed')
                                                        >
                                                        <span class="mt-0 block min-h-8 font-normal leading-4 text-gray-500">
                                                            Input oleh QC (berat acuan produk)
                                                        </span>
                                                        @error("standardWeightValues.{$checklistId}")
                                                            <span class="mt-0.5 block text-danger-600 dark:text-danger-400">{{ $message }}</span>
                                                        @enderror
                                                    @endif
                                                </label>
                                                <label class="qc-weight-tolerance-field flex min-w-0 flex-col text-[10px] font-medium text-gray-600 dark:text-gray-300">
                                                    @if ($systemStandardWeight === null)
                                                        <span class="block whitespace-nowrap leading-4">Berat Aktual <strong>*</strong> (gram)</span>
                                                    @else
                                                        <span class="block whitespace-nowrap leading-4">Berat Aktual (g)</span>
                                                    @endif
                                                    <input
                                                        class="mt-0 mb-0 h-8 w-full min-w-0 rounded-md border border-gray-300 bg-white px-2 text-xs text-gray-950 dark:border-gray-600 dark:bg-gray-900 dark:text-white"
                                                        type="number"
                                                        wire:model.live.debounce.300ms="checklistValues.{{ $checklistId }}"
                                                        min="0.001"
                                                        max="999999999.999"
                                                        step="0.001"
                                                        inputmode="decimal"
                                                        placeholder="0.000"
                                                        required
                                                        @disabled($this->transaction->transaction_status === 'completed')
                                                    >
                                                    <span class="mt-0 block min-h-8 font-normal leading-4 text-gray-500">
                                                        Input oleh QC (hasil timbangan)
                                                    </span>
                                                    @error("checklistValues.{$checklistId}")
                                                        <span class="mt-0.5 block text-danger-600 dark:text-danger-400">{{ $message }}</span>
                                                    @enderror
                                                </label>
                                            </div>
                                            <div class="qc-weight-tolerance-summary rounded-md border border-gray-200 bg-gray-50 px-2.5 py-2 text-xs dark:border-gray-700 dark:bg-gray-800">
                                                @if ($actualWeightExceedsStandard)
                                                    <p class="qc-weight-actual-warning" role="status">
                                                        Berat aktual melebihi berat standar sebesar {{ \App\Filament\Widgets\WeightDiscrepancies::formatWeight((float) $actualWeight - $standardWeight) }} g.
                                                    </p>
                                                @endif
                                                @if (! $actualWeightExceedsStandard)
                                                    <div class="qc-weight-tolerance-difference">
                                                        <span class="font-medium text-gray-600 dark:text-gray-300">Selisih berat:</span>
                                                        <strong class="text-gray-950 dark:text-white">
                                                            {{ $weightDifference !== null ? \App\Filament\Widgets\WeightDiscrepancies::formatWeight($weightDifference).' g' : '—' }}
                                                        </strong>
                                                    </div>
                                                    <div class="qc-weight-tolerance-result">
                                                        @if ($standardWeight === null)
                                                            <p class="text-gray-500 dark:text-gray-400">Masukkan Berat Standar dan Berat Aktual untuk mencocokkan toleransi secara otomatis.</p>
                                                        @elseif ($selectedScale)
                                                            <span @class([
                                                                'inline-flex rounded-full px-2 py-0.5 font-semibold',
                                                                'bg-success-100 text-success-800 dark:bg-success-900 dark:text-success-200' => $selectedScale['result'] === 'pass',
                                                                'bg-danger-100 text-danger-800 dark:bg-danger-900 dark:text-danger-200' => $selectedScale['result'] === 'fail',
                                                            ])>
                                                                {{ $selectedScale['description'] }}
                                                            </span>
                                                            @if (isset($selectedScale['minimum_difference'], $selectedScale['maximum_difference']))
                                                                <span class="qc-weight-tolerance-range text-gray-500 dark:text-gray-400">
                                                                    Toleransi
                                                                    {{ \App\Filament\Widgets\WeightDiscrepancies::formatWeight((float) $selectedScale['minimum_difference']) }}
                                                                    – {{ \App\Filament\Widgets\WeightDiscrepancies::formatWeight((float) $selectedScale['maximum_difference']) }} g
                                                                </span>
                                                            @else
                                                                <span class="qc-weight-tolerance-range text-gray-500 dark:text-gray-400">
                                                                    Di luar rentang toleransi master
                                                                </span>
                                                            @endif
                                                        @elseif (filled($checklistValues[$checklistId] ?? null))
                                                            <p class="text-danger-700 dark:text-danger-300">Selisih tidak termasuk rentang toleransi master.</p>
                                                        @else
                                                            <p class="text-gray-500 dark:text-gray-400">Masukkan berat aktual untuk mencocokkan toleransi secara otomatis.</p>
                                                        @endif
                                                    </div>
                                                @endif
                                            </div>
                                        </div>
                                    @else
                                        @if ($hasWeightToleranceMaster)
                                            <p class="mb-1 text-[10px] text-warning-700 dark:text-warning-300">
                                                Berat standar QR/API tidak tersimpan pada item ini. Toleransi otomatis belum bisa dihitung; skala manual tetap tersedia.
                                            </p>
                                        @endif
                                        <div class="mb-1 text-[10px] font-medium text-gray-500">{{ $scaleLabel }}</div>
                                        <div class="flex min-w-0 items-center gap-2">
                                            <div role="group" aria-label="Skala {{ $checklist->checklist_name }}" class="flex shrink-0 gap-1">
                                                @foreach ($scaleOptions as $scale)
                                                    <button
                                                        type="button"
                                                        wire:click="setScaleValue({{ $checklistId }}, '{{ $scale['value'] }}')"
                                                        aria-label="Skala {{ $scale['value'] }}: {{ $scale['description'] }} ({{ number_format((float) $scale['percentage'], 2, ',', '.') }}%)"
                                                        aria-pressed="{{ (string) ($scaleValues[$checklistId] ?? '') === (string) $scale['value'] ? 'true' : 'false' }}"
                                                        @class([
                                                            'flex h-7 w-7 shrink-0 items-center justify-center rounded-md border text-xs font-semibold transition',
                                                            'border-primary-600 bg-primary-600 text-white' => (string) ($scaleValues[$checklistId] ?? '') === (string) $scale['value'],
                                                            'border-gray-300 bg-white text-gray-700 hover:border-primary-500 dark:border-gray-600 dark:bg-gray-800 dark:text-gray-200' => (string) ($scaleValues[$checklistId] ?? '') !== (string) $scale['value'],
                                                        ])
                                                        @disabled($this->transaction->transaction_status === 'completed')
                                                    >
                                                        {{ $scale['value'] }}
                                                    </button>
                                                @endforeach
                                            </div>
                                            <div
                                                class="qc-custom-scale-description-box"
                                                role="status"
                                                aria-live="polite"
                                                aria-label="Deskripsi skala {{ $checklist->checklist_name }}"
                                            >
                                                @if ($selectedScale)
                                                    <span class="qc-custom-scale-description-value">{{ $selectedScale['description'] }}</span>
                                                @else
                                                    <span class="qc-custom-scale-description-placeholder">-</span>
                                                @endif
                                            </div>
                                        </div>
                                    @endif
                                    @if ($isWeightToleranceChecklist)
                                        @error("checklistValues.{$checklistId}")
                                            <span class="text-xs text-danger-600 dark:text-danger-400">{{ $message }}</span>
                                        @enderror
                                    @endif
                                    @error("scaleValues.{$checklistId}")
                                        <span class="text-xs text-danger-600 dark:text-danger-400">{{ $message }}</span>
                                    @enderror
                                </td>
                                <td class="px-1.5 py-1.5 text-center">
                                    @if ($selectedScale)
                                        <span class="inline-flex min-w-14 justify-center rounded-md bg-gray-100 px-2 py-1 font-semibold text-gray-700 dark:bg-gray-800 dark:text-gray-200">
                                            {{ rtrim(rtrim(number_format((float) $selectedScale['percentage'], 2, ',', '.'), '0'), ',') }}%
                                        </span>
                                    @else
                                        <span class="text-gray-400">—</span>
                                    @endif
                                </td>
                                <td class="qc-assessment-item-score px-1.5 py-1.5 text-center font-semibold text-gray-950 dark:text-white">
                                    {{ $itemScore === null ? '—' : rtrim(rtrim(number_format($itemScore, 2, ',', '.'), '0'), ',') }}
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>

            <section class="rounded-xl border border-gray-200 p-4 dark:border-gray-700">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <h3 class="font-semibold text-gray-950 dark:text-white">Keterangan Skala Penilaian (per Item)</h3>
                    <button
                        type="button"
                        wire:click="toggleScaleDetails"
                        aria-expanded="{{ $showScaleDetails ? 'true' : 'false' }}"
                        class="inline-flex items-center gap-1 text-sm font-medium text-gray-600 hover:text-primary-700 dark:text-gray-300 dark:hover:text-primary-300"
                    >
                        {{ $showScaleDetails ? 'Sembunyikan detail' : 'Tampilkan detail' }}
                        <x-filament::icon
                            :icon="$showScaleDetails ? 'heroicon-o-chevron-up' : 'heroicon-o-chevron-down'"
                            class="h-4 w-4"
                            aria-hidden="true"
                        />
                    </button>
                </div>

                @if ($showScaleDetails && $detailsChecklist)
                    <div role="tablist" aria-label="Pilih item pemeriksaan" class="mt-3 flex overflow-x-auto border-b border-gray-200 dark:border-gray-700">
                        @foreach ($this->checklists as $checklist)
                            @php
                                $isActiveScaleTab = $detailsChecklist->getKey() === $checklist->getKey();
                            @endphp
                            <button
                                type="button"
                                wire:click="selectScaleDetailsChecklist({{ $checklist->getKey() }})"
                                @class([
                                    'shrink-0 border-b-2 px-4 py-2 text-sm transition',
                                    'border-primary-500 bg-primary-50 font-semibold text-primary-800 dark:bg-primary-950 dark:text-primary-200' => $isActiveScaleTab,
                                    'border-transparent text-gray-600 hover:bg-gray-50 dark:text-gray-300 dark:hover:bg-gray-800' => ! $isActiveScaleTab,
                                ])
                                role="tab"
                                aria-selected="{{ $isActiveScaleTab ? 'true' : 'false' }}"
                            >
                                {{ $checklist->checklist_name }}
                            </button>
                        @endforeach
                    </div>

                    @php
                        $detailsScales = $this->scaleOptionsForChecklist($detailsChecklist);
                        $detailsWeightTolerance = $detailsChecklist->hasWeightToleranceOptions()
                            && $this->standardWeightForChecklist($detailsChecklist) !== null;
                        $detailsScaleLabel = $detailsScales === []
                            ? 'Skala'
                            : 'Skala '.collect($detailsScales)->min('value').'–'.collect($detailsScales)->max('value');
                    @endphp

                    <div class="qc-custom-scale-details-grid">
                        <div class="min-w-0">
                            <p class="mb-2 text-xs font-semibold text-gray-700 dark:text-gray-200">
                                <span class="rounded-full bg-primary-50 px-2 py-1 text-primary-800 dark:bg-primary-950 dark:text-primary-200">{{ $detailsScaleLabel }}</span>
                                <span class="mx-1 text-gray-400">|</span>
                                {{ $detailsChecklist->checklist_name }}
                                @if ($detailsWeight !== null)
                                    (Bobot {{ rtrim(rtrim(number_format($detailsWeight, 2, ',', '.'), '0'), ',') }}%)
                                @endif
                            </p>
                            <div class="overflow-x-auto rounded-lg border border-gray-200 dark:border-gray-700">
                                <table @class([
                                    'w-full text-left text-xs',
                                    'min-w-[540px]' => $detailsWeightTolerance,
                                    'min-w-[360px]' => ! $detailsWeightTolerance,
                                ])>
                                    <thead class="bg-gray-50 text-gray-600 dark:bg-gray-800 dark:text-gray-300">
                                        <tr>
                                            <th class="px-2 py-1.5">Skala</th>
                                            @if ($detailsWeightTolerance)
                                                <th class="px-2 py-1.5">Selisih minimum (g)</th>
                                                <th class="px-2 py-1.5">Selisih maksimum (g)</th>
                                            @endif
                                            <th class="px-2 py-1.5">Persentase</th>
                                            <th class="px-2 py-1.5">Kondisi / Deskripsi</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                                        @foreach ($detailsScales as $scale)
                                            <tr>
                                                <td class="px-2 py-1">
                                                    <span class="inline-flex min-w-7 justify-center rounded-full bg-warning-50 px-2 py-1 font-semibold text-warning-800 dark:bg-warning-950 dark:text-warning-200">
                                                        {{ $scale['value'] }}
                                                    </span>
                                                </td>
                                                @if ($detailsWeightTolerance)
                                                    <td class="px-2 py-1 text-gray-700 dark:text-gray-200">
                                                        {{ \App\Filament\Widgets\WeightDiscrepancies::formatWeight((float) $scale['minimum_difference']) }}
                                                    </td>
                                                    <td class="px-2 py-1 text-gray-700 dark:text-gray-200">
                                                        {{ \App\Filament\Widgets\WeightDiscrepancies::formatWeight((float) $scale['maximum_difference']) }}
                                                    </td>
                                                @endif
                                                <td class="px-2 py-1">
                                                    <span class="rounded-full bg-gray-100 px-2 py-1 font-semibold text-gray-700 dark:bg-gray-800 dark:text-gray-200">
                                                        {{ rtrim(rtrim(number_format((float) $scale['percentage'], 2, ',', '.'), '0'), ',') }}%
                                                    </span>
                                                </td>
                                                <td class="px-2 py-1 text-gray-700 dark:text-gray-200">{{ $scale['description'] }}</td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        </div>
                        <aside class="rounded-lg bg-warning-50 p-3 text-xs leading-5 text-warning-900 dark:bg-warning-950 dark:text-warning-100">
                            <h4 class="mb-1 flex items-center gap-1 font-semibold">
                                <x-filament::icon icon="heroicon-o-information-circle" class="h-4 w-4" aria-hidden="true" />
                                Catatan:
                            </h4>
                            <ul class="list-disc space-y-0.5 pl-4">
                                <li>Setiap item memiliki skala penilaian dan deskripsi kondisi yang berbeda.</li>
                                <li>Persentase nilai mengikuti konversi skala pada master item.</li>
                                <li>Skor per item = (Bobot × Persentase Nilai) / 100.</li>
                                <li>Skor akhir = total skor seluruh item (maksimal 100).</li>
                            </ul>
                        </aside>
                    </div>
                @endif
            </section>

            <section class="rounded-xl border border-gray-200 p-4 dark:border-gray-700">
                <label class="manual-checklist-field block">
                    <span class="manual-checklist-field-label">Catatan QC (Opsional)</span>
                    <x-filament::input.wrapper>
                        <textarea
                            wire:model.live="qcNotes"
                            rows="2"
                            maxlength="500"
                            class="fi-input block w-full border-none bg-white/0 px-3 py-1.5 text-base text-gray-950 outline-none transition duration-75 placeholder:text-gray-400 focus:ring-0 dark:text-white sm:text-sm"
                            placeholder="Tambahkan catatan hasil pemeriksaan..."
                        ></textarea>
                    </x-filament::input.wrapper>
                </label>
                <p class="mt-1 text-right text-xs text-gray-500">{{ mb_strlen($qcNotes) }} / 500</p>
                @error('qcNotes')
                    <span class="manual-checklist-field-error">{{ $message }}</span>
                @enderror
            </section>
        </main>

        <aside class="qc-custom-layout-result">
            <section class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm dark:border-gray-700 dark:bg-gray-900">
                <h3 class="font-semibold text-gray-950 dark:text-white">Hasil Pemeriksaan</h3>
                <div class="mt-4 flex flex-col items-center">
                    @php
                        $scoreProgress = $qcScore === null ? 0 : max(0, min(100, $qcScore));
                        $formattedQcScore = $qcScore === null
                            ? null
                            : rtrim(rtrim(number_format($qcScore, 2, ',', '.'), '0'), ',');
                    @endphp
                    <div
                        class="relative h-48 w-48"
                        role="img"
                        aria-label="Skor akhir {{ $formattedQcScore ?? 'belum dihitung' }} dari 100"
                    >
                        <svg viewBox="0 0 100 100" class="h-full w-full -rotate-90" aria-hidden="true">
                            <circle
                                cx="50"
                                cy="50"
                                r="40"
                                fill="none"
                                stroke="currentColor"
                                stroke-width="8"
                                class="text-gray-200 dark:text-gray-700"
                            />
                            <circle
                                cx="50"
                                cy="50"
                                r="40"
                                fill="none"
                                stroke="currentColor"
                                stroke-width="8"
                                stroke-linecap="round"
                                stroke-dasharray="251.33"
                                stroke-dashoffset="{{ 251.33 * (1 - $scoreProgress / 100) }}"
                                class="{{ $scoreRingClass }}"
                            />
                        </svg>
                        <div class="absolute inset-0 flex flex-col items-center justify-center text-center">
                            <span class="text-xs text-gray-500">Skor Akhir</span>
                            <strong class="text-3xl text-gray-950 dark:text-white">
                                {{ $formattedQcScore ?? '—' }}
                            </strong>
                            <span class="text-xs text-gray-500">/ 100</span>
                        </div>
                    </div>
                    @if ($qcRecommendation)
                        <div class="qc-recommendation-current-label {{ $recommendationStatusClass }}">
                            <x-filament::icon :icon="$recommendationIcon" class="h-3.5 w-3.5 shrink-0 {{ $recommendationIconClass }}" aria-hidden="true" />
                            {{ $qcRecommendationLabel }}
                        </div>
                        @if (
                            filled($qcRecommendation->recommendation_text)
                            && mb_strtolower(trim($qcRecommendation->recommendation_text)) !== mb_strtolower(trim($qcRecommendationLabel))
                        )
                            <p class="qc-recommendation-current-note" title="{{ $qcRecommendation->recommendation_text }}">
                                {{ $qcRecommendation->recommendation_text }}
                            </p>
                        @endif
                    @elseif ($qcScore === null)
                        <p class="mt-3 text-sm text-gray-500">Pilih skala untuk menghitung rekomendasi.</p>
                    @else
                        <p class="mt-3 text-center text-sm text-warning-700 dark:text-warning-300">
                            Tidak ada aturan rekomendasi untuk skor ini.
                        </p>
                    @endif
                </div>

                <div class="qc-recommendation-thresholds">
                    <h4 class="qc-recommendation-threshold-heading">Ambang Penilaian Rekomendasi:</h4>
                    <ul class="qc-recommendation-threshold-list">
                        @foreach ($recommendationRows as $recommendationRow)
                            <li class="qc-recommendation-threshold-row">
                                <x-filament::icon :icon="$recommendationRow['icon']" class="h-3.5 w-3.5 shrink-0 {{ $recommendationRow['icon_class'] }}" aria-hidden="true" />
                                <span class="qc-recommendation-threshold-range">
                                    {{ number_format((float) $recommendationRow['rule']->minimum_score, 2, ',', '.') }}–{{ number_format((float) $recommendationRow['rule']->maximum_score, 2, ',', '.') }}%
                                </span>
                                <span
                                    class="qc-recommendation-threshold-label"
                                    title="{{ $recommendationRow['rule']->labelForHistory() }}"
                                >
                                    {{ $recommendationRow['rule']->labelForHistory() }}
                                </span>
                            </li>
                        @endforeach
                        @if ($recommendationRows->isEmpty())
                            <li class="qc-recommendation-threshold-empty">Aturan rekomendasi belum tersedia pada snapshot transaksi ini.</li>
                        @endif
                    </ul>
                </div>

                @if (! $this->hasCompleteWeightConfiguration())
                    <p class="mt-3 rounded-lg bg-warning-50 p-3 text-sm text-warning-700 dark:bg-warning-950 dark:text-warning-300">
                        Total bobot item aktif harus 100% sebelum QC dapat disimpan.
                    </p>
                @endif

                <div class="qc-inspection-actions">
                    <x-filament::button
                        type="button"
                        color="gray"
                        outlined
                        x-on:click="$dispatch('close-modal', { id: 'qc-inspection-modal' })"
                    >
                        Batal
                    </x-filament::button>
                    <x-filament::button
                        type="submit"
                        color="primary"
                        icon="heroicon-o-check-circle"
                        :disabled="! $this->canSaveQc()"
                    >
                        Simpan Hasil QC
                    </x-filament::button>
                </div>
            </section>
        </aside>
    </div>
