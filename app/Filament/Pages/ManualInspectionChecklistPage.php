<?php

namespace App\Filament\Pages;

use App\Models\GoldType;
use App\Models\InspectionChecklist;
use Filament\Pages\Page;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ManualInspectionChecklistPage extends Page
{
    protected static ?string $title = 'Checklist Pemeriksaan';

    protected static ?string $slug = 'checklist-pemeriksaan';

    protected static ?string $navigationIcon = 'heroicon-o-clipboard-document-check';

    protected static ?string $navigationLabel = 'Checklist Pemeriksaan';

    protected static ?string $navigationGroup = 'Data Master';

    protected static ?int $navigationSort = 4;

    protected static bool $shouldRegisterNavigation = true;

    protected static string $view = 'filament.pages.manual-inspection-checklist';

    public ?int $selectedGoldTypeId = null;

    public ?int $editingChecklistId = null;

    public bool $formOpen = false;

    public string $checklistName = '';

    public string $inputType = 'select';

    public string $description = '';

    public bool $isRequired = true;

    public bool $weightPercentageEnabled = false;

    public ?string $weightPercentage = null;

    /**
     * @var list<array{value: int|string, percentage: string|int|float, description: string, result: string, requires_note: bool, note_label: string|null, minimum_difference?: string|int|float, maximum_difference?: string|int|float}>
     */
    public array $scaleOptions = [];

    /**
     * @var list<array{value: int|string, percentage: string|int|float, description: string, result: string, requires_note: bool, note_label: string|null, minimum_difference?: string|int|float, maximum_difference?: string|int|float}>
     */
    public array $initialScaleOptions = [];

    /**
     * @var array<int, array{label: string, result: string, requires_note: bool, note_label: string, weight_percentage: string|int|float|null}>
     */
    public array $responseOptions = [];

    /**
     * @var array<int, array{label: string, result: string, requires_note: bool, note_label: string, weight_percentage: string|int|float|null}>
     */
    public array $initialResponseOptions = [];

    public static function canAccess(): bool
    {
        return self::canManageInspectionChecklists();
    }

    public function mount(): void
    {
        abort_unless(self::canManageInspectionChecklists(), 403);

        $this->selectedGoldTypeId = GoldType::query()
            ->orderByRaw("CASE WHEN status = 'active' THEN 0 ELSE 1 END")
            ->orderBy('type_name')
            ->value('gold_type_id');
    }

    protected static function canManageInspectionChecklists(): bool
    {
        $user = auth()->user();

        return $user !== null
            && ($user->can('inspection.checklists.manage') || $user->hasRole('Administrator'));
    }

    /**
     * @return Collection<int, GoldType>
     */
    public function goldTypes(): Collection
    {
        return GoldType::query()
            ->orderBy('type_name')
            ->get();
    }

    /**
     * @return Collection<int, InspectionChecklist>
     */
    public function checklists(): Collection
    {
        return InspectionChecklist::query()
            ->where('gold_type_id', $this->selectedGoldTypeId)
            ->where('status', 'active')
            ->withCount('inspectionDetails')
            ->orderBy('sort_order')
            ->orderBy('display_order')
            ->orderBy('checklist_id')
            ->get();
    }

    /**
     * @return Collection<int, InspectionChecklist>
     */
    public function inactiveChecklists(): Collection
    {
        return InspectionChecklist::query()
            ->where('gold_type_id', $this->selectedGoldTypeId)
            ->where('status', 'inactive')
            ->withCount('inspectionDetails')
            ->orderBy('sort_order')
            ->orderBy('display_order')
            ->orderBy('checklist_name')
            ->get();
    }

    /**
     * @param  list<int|string>  $checklistIds
     */
    public function saveChecklistOrder(array $checklistIds): void
    {
        abort_unless($this->canManageInspectionChecklists(), 403);

        $goldTypeId = $this->selectedGoldTypeId();
        $orderedIds = [];

        foreach ($checklistIds as $checklistId) {
            if (
                ! is_int($checklistId)
                && (! is_string($checklistId) || preg_match('/^\d+$/D', $checklistId) !== 1)
            ) {
                throw ValidationException::withMessages([
                    'checklistOrder' => 'Urutan pemeriksaan tidak valid.',
                ]);
            }

            $orderedIds[] = (int) $checklistId;
        }

        if (count($orderedIds) !== count(array_unique($orderedIds))) {
            throw ValidationException::withMessages([
                'checklistOrder' => 'Urutan pemeriksaan tidak valid.',
            ]);
        }

        DB::transaction(function () use ($goldTypeId, $orderedIds): void {
            $activeIds = InspectionChecklist::query()
                ->where('gold_type_id', $goldTypeId)
                ->where('status', 'active')
                ->orderBy('checklist_id')
                ->lockForUpdate()
                ->pluck('checklist_id')
                ->map(static fn ($checklistId): int => (int) $checklistId)
                ->all();

            if (
                count($orderedIds) !== count($activeIds)
                || array_diff($orderedIds, $activeIds) !== []
                || array_diff($activeIds, $orderedIds) !== []
            ) {
                throw ValidationException::withMessages([
                    'checklistOrder' => 'Daftar pemeriksaan aktif sudah berubah. Muat ulang halaman lalu coba lagi.',
                ]);
            }

            foreach ($orderedIds as $position => $checklistId) {
                InspectionChecklist::query()
                    ->where('gold_type_id', $goldTypeId)
                    ->where('status', 'active')
                    ->where('checklist_id', $checklistId)
                    ->update(['sort_order' => $position + 1]);
            }
        });
    }

    public function totalActiveWeightPercentage(): float
    {
        return (float) $this->checklists()->sum('weight_percentage');
    }

    public function updatedSelectedGoldTypeId(): void
    {
        $this->cancelForm();
    }

    public function updatedChecklistName(): void
    {
        $isWeightChecklist = mb_strtolower(trim($this->checklistName)) === 'berat emas';
        $hasWeightToleranceFields = array_key_exists(
            'minimum_difference',
            $this->scaleOptions[0] ?? [],
        );

        if ($isWeightChecklist && ! $hasWeightToleranceFields) {
            $this->scaleOptions = $this->scaleOptionsForForm(InspectionChecklist::defaultWeightToleranceOptions());
            $this->initialScaleOptions = $this->scaleOptions;
        } elseif (! $isWeightChecklist && $hasWeightToleranceFields) {
            $this->scaleOptions = InspectionChecklist::defaultScaleOptions();
            $this->initialScaleOptions = $this->scaleOptions;
        }
    }

    public function startCreating(): void
    {
        abort_unless($this->canManageInspectionChecklists(), 403);
        $this->activeGoldTypeId();

        $this->resetForm();
        $this->formOpen = true;
    }

    public function editChecklist(int $checklistId): void
    {
        abort_unless($this->canManageInspectionChecklists(), 403);

        $checklist = InspectionChecklist::query()
            ->where('gold_type_id', $this->selectedGoldTypeId)
            ->findOrFail($checklistId);

        $this->resetValidation();
        $this->editingChecklistId = $checklist->getKey();
        $this->checklistName = $checklist->checklist_name;
        $this->inputType = $checklist->isGoldWeightChecklist()
            ? 'select'
            : ($checklist->input_type === 'checkbox' ? 'select' : $checklist->input_type);
        $this->description = $checklist->description ?? '';
        $this->isRequired = (bool) $checklist->is_required;
        $weightPercentage = $checklist->weight_percentage
            ?? $this->maximumPassingResponseWeight($checklist->response_options ?? []);
        $this->weightPercentage = is_numeric($weightPercentage)
            ? $this->formatPercentageForForm($weightPercentage)
            : null;
        $this->weightPercentageEnabled = is_numeric($this->weightPercentage)
            && (float) $this->weightPercentage > 0;
        if ($this->inputType === 'number' && ! $this->weightPercentageEnabled) {
            $this->weightPercentage = null;
        }
        $this->responseOptions = $checklist->response_options ?? [];
        if ($this->inputType === 'select' && $this->responseOptions === []) {
            $this->responseOptions = array_map(
                fn (array $option): array => [
                    ...$option,
                    'weight_percentage' => $this->weightPercentage ?? '0',
                ],
                $this->defaultResponseOptions(),
            );
        } elseif ($this->inputType === 'select') {
            $this->responseOptions = array_map(
                fn (array $option): array => [
                    ...$option,
                    'weight_percentage' => $option['weight_percentage'] ?? $this->weightPercentage ?? '0',
                ],
                $this->responseOptions,
            );
        }
        $this->initialResponseOptions = $this->responseOptions;
        $scaleOptions = $checklist->isGoldWeightChecklist()
            ? ($checklist->hasWeightToleranceOptions()
                ? $checklist->weight_tolerance_options
                : InspectionChecklist::defaultWeightToleranceOptions())
            : $checklist->scaleOptionsForScoring();
        $this->scaleOptions = $this->scaleOptionsForForm($scaleOptions);
        $this->initialScaleOptions = $this->scaleOptions;
        $this->formOpen = true;
    }

    public function updatedInputType(): void
    {
        if ($this->inputType === 'select' && $this->responseOptions === []) {
            $this->responseOptions = $this->defaultResponseOptions();
            $this->initialResponseOptions = $this->responseOptions;
        }

        $this->weightPercentageEnabled = $this->inputType === 'number';

        if ($this->weightPercentageEnabled && blank($this->weightPercentage)) {
            $this->weightPercentage = '0';
        }
    }

    public function updatedWeightPercentageEnabled(): void
    {
        if (! $this->weightPercentageEnabled) {
            $this->weightPercentage = null;
        }

        $this->resetValidation('weightPercentage');
    }

    public function addResponseOption(): void
    {
        abort_unless($this->canManageInspectionChecklists(), 403);

        $this->responseOptions[] = [
            'label' => '',
            'result' => 'fail',
            'requires_note' => true,
            'note_label' => 'Alasan tidak sesuai',
            'weight_percentage' => '0',
        ];
    }

    public function removeResponseOption(int $index): void
    {
        abort_unless($this->canManageInspectionChecklists(), 403);
        abort_unless(array_key_exists($index, $this->responseOptions), 404);
        abort_unless(count($this->responseOptions) > 2, 422);

        unset($this->responseOptions[$index]);
        $this->responseOptions = array_values($this->responseOptions);
    }

    public function addScaleOption(): void
    {
        abort_unless($this->canManageInspectionChecklists(), 403);
        abort_if(count($this->scaleOptions) >= 10, 422);

        $lastValue = collect($this->scaleOptions)
            ->map(fn (array $option): int => (int) $option['value'])
            ->max() ?? 0;
        $lastScaleOption = collect($this->scaleOptions)->last() ?? [];
        $this->scaleOptions[] = [
            'value' => $lastValue + 1,
            'percentage' => '0',
            'description' => '',
            'result' => $lastScaleOption['result'] ?? 'pass',
            'requires_note' => (bool) ($lastScaleOption['requires_note'] ?? false),
            'note_label' => $lastScaleOption['note_label'] ?? null,
            'minimum_difference' => '',
            'maximum_difference' => '',
        ];
    }

    public function removeScaleOption(int $index): void
    {
        abort_unless($this->canManageInspectionChecklists(), 403);
        abort_unless(array_key_exists($index, $this->scaleOptions), 404);
        $minimumScaleOptions = $this->inputType === 'number' && ! $this->weightPercentageEnabled ? 1 : 2;
        abort_unless(count($this->scaleOptions) > $minimumScaleOptions, 422);

        unset($this->scaleOptions[$index]);
        $this->scaleOptions = array_values($this->scaleOptions);
    }

    public function cancelForm(): void
    {
        $this->resetForm();
    }

    public function saveChecklist(): void
    {
        abort_unless($this->canManageInspectionChecklists(), 403);
        $goldTypeId = $this->selectedGoldTypeId();

        if (
            $this->editingChecklistId === null
            && ! GoldType::query()->whereKey($goldTypeId)->where('status', 'active')->exists()
        ) {
            $this->addError('selectedGoldTypeId', 'Checklist baru hanya dapat dibuat untuk jenis emas aktif.');

            return;
        }
        $isWeightChecklist = mb_strtolower(trim($this->checklistName)) === 'berat emas';
        $minimumScaleOptions = $this->inputType === 'number' && ! $this->weightPercentageEnabled ? 1 : 2;
        $validationRules = [
            'checklistName' => ['required', 'string', 'max:150'],
            'inputType' => ['required', 'in:number,select'],
            'description' => ['nullable', 'string', 'max:255'],
            'isRequired' => ['boolean'],
            'weightPercentageEnabled' => ['boolean'],
            'weightPercentage' => [
                'exclude_if:weightPercentageEnabled,false',
                'required',
                'numeric',
                'min:0',
                'max:100',
                'decimal:0,2',
            ],
            'scaleOptions' => [
                'array',
                'min:'.$minimumScaleOptions,
                'max:10',
            ],
            'scaleOptions.*.value' => [
                'required',
                'integer',
                'min:1',
                'max:100',
                'distinct',
            ],
            'scaleOptions.*.percentage' => [
                'required',
                'numeric',
                'min:0',
                'max:100',
                'decimal:0,2',
            ],
            'scaleOptions.*.description' => [
                'required',
                'string',
                'max:255',
            ],
            'scaleOptions.*.result' => [
                'required',
                'in:pass,fail',
            ],
            'scaleOptions.*.requires_note' => ['boolean'],
            'scaleOptions.*.note_label' => [
                'nullable',
                'string',
                'max:100',
            ],
        ];
        if ($isWeightChecklist) {
            $validationRules['scaleOptions.*.minimum_difference'] = [
                'required',
                'numeric',
                'min:0',
                'max:999999999.999',
                'decimal:0,3',
            ];
            $validationRules['scaleOptions.*.maximum_difference'] = [
                'required',
                'numeric',
                'min:0',
                'max:999999999.999',
                'decimal:0,3',
            ];
        }

        $this->validate($validationRules, [
            'checklistName.required' => 'Nama pemeriksaan wajib diisi.',
            'checklistName.max' => 'Nama pemeriksaan maksimal 150 karakter.',
            'inputType.in' => 'Pilih jenis jawaban yang tersedia.',
            'weightPercentage.required' => 'Persentase wajib diisi.',
            'weightPercentage.numeric' => 'Bobot harus berupa angka.',
            'weightPercentage.min' => 'Bobot tidak boleh kurang dari 0%.',
            'weightPercentage.max' => 'Bobot maksimal 100%.',
            'weightPercentage.decimal' => 'Bobot maksimal menggunakan dua angka desimal.',
            'scaleOptions.min' => 'Skala penilaian harus memiliki minimal '.$minimumScaleOptions.' level.',
            'scaleOptions.max' => 'Skala penilaian maksimal sepuluh level.',
            'scaleOptions.*.percentage.required' => 'Persentase setiap level wajib diisi.',
            'scaleOptions.*.percentage.numeric' => 'Persentase level harus berupa angka.',
            'scaleOptions.*.percentage.min' => 'Persentase level tidak boleh kurang dari 0%.',
            'scaleOptions.*.percentage.max' => 'Persentase level maksimal 100%.',
            'scaleOptions.*.description.required' => 'Deskripsi kondisi setiap level wajib diisi.',
        ]);

        $usesLegacyResponseOptions = ! $isWeightChecklist
            && $this->inputType === 'select'
            && $this->responseOptions !== $this->initialResponseOptions
            && $this->scaleOptions === $this->initialScaleOptions;

        if ($usesLegacyResponseOptions) {
            $this->validate([
                'responseOptions' => ['required', 'array', 'min:2'],
                'responseOptions.*.label' => ['required', 'string', 'max:100', 'distinct:ignore_case'],
                'responseOptions.*.result' => ['required', 'in:pass,fail'],
                'responseOptions.*.requires_note' => ['boolean'],
                'responseOptions.*.note_label' => ['nullable', 'string', 'max:100'],
                'responseOptions.*.weight_percentage' => ['required', 'numeric', 'min:0', 'max:100', 'decimal:0,2'],
            ], [
                'responseOptions.*.weight_percentage.required' => 'Persentase setiap pilihan wajib diisi.',
                'responseOptions.*.weight_percentage.numeric' => 'Persentase harus berupa angka.',
                'responseOptions.*.weight_percentage.min' => 'Persentase tidak boleh kurang dari 0%.',
                'responseOptions.*.weight_percentage.max' => 'Persentase maksimal 100%.',
                'responseOptions.*.weight_percentage.decimal' => 'Persentase maksimal menggunakan dua angka desimal.',
                'responseOptions.min' => 'Pilihan jawaban minimal harus memiliki dua opsi.',
            ]);

            $temporaryChecklist = new InspectionChecklist;
            $temporaryChecklist->input_type = 'select';
            $temporaryChecklist->response_options = $this->responseOptions;
            $this->scaleOptions = $temporaryChecklist->scaleOptionsForScoring();
            $this->weightPercentage = $this->maximumPassingResponseWeight($this->responseOptions);
            $this->weightPercentageEnabled = is_numeric($this->weightPercentage)
                && (float) $this->weightPercentage > 0;
        }

        $this->validate([
            'weightPercentage' => [
                'exclude_if:weightPercentageEnabled,false',
                'required',
                'numeric',
                'min:0',
                'max:100',
                'decimal:0,2',
            ],
            'scaleOptions' => ['required', 'array', 'min:'.$minimumScaleOptions, 'max:10'],
            'scaleOptions.*.percentage' => ['required', 'numeric', 'min:0', 'max:100', 'decimal:0,2'],
        ]);

        $hasMissingReasonLabel = false;
        foreach ($this->scaleOptions as $index => $option) {
            if (
                ($option['result'] ?? null) === 'fail'
                && (bool) ($option['requires_note'] ?? false)
                && blank($option['note_label'] ?? null)
            ) {
                $this->addError("scaleOptions.{$index}.note_label", 'Label alasan wajib diisi untuk level ini.');
                $hasMissingReasonLabel = true;
            }
        }

        if ($hasMissingReasonLabel) {
            return;
        }

        if ($isWeightChecklist) {
            $orderedRanges = collect($this->scaleOptions)
                ->sortBy(fn (array $option): int => (int) round((float) $option['minimum_difference'] * 1000));
            $previousMaximum = null;
            $hasInvalidRanges = false;

            foreach ($orderedRanges as $index => $option) {
                $minimumDifference = (int) round((float) $option['minimum_difference'] * 1000);
                $maximumDifference = (int) round((float) $option['maximum_difference'] * 1000);

                if ($minimumDifference > $maximumDifference) {
                    $this->addError("scaleOptions.{$index}.maximum_difference", 'Selisih maksimum harus sama atau lebih besar dari minimum.');
                    $hasInvalidRanges = true;
                }

                if ($previousMaximum !== null && $minimumDifference <= $previousMaximum) {
                    $this->addError("scaleOptionsRangeOverlap.{$index}", 'Rentang selisih antar-level tidak boleh tumpang tindih.');
                    $hasInvalidRanges = true;
                }

                $previousMaximum = $maximumDifference;
            }

            if ($hasInvalidRanges) {
                return;
            }
        }

        $normalizedName = mb_strtolower(trim($this->checklistName));
        $duplicateExists = InspectionChecklist::query()
            ->where('gold_type_id', $goldTypeId)
            ->whereRaw('LOWER(checklist_name) = ?', [$normalizedName])
            ->when(
                $this->editingChecklistId !== null,
                fn ($query) => $query->where('checklist_id', '!=', $this->editingChecklistId),
            )
            ->exists();

        if ($duplicateExists) {
            $this->addError('checklistName', 'Nama pemeriksaan sudah pernah digunakan untuk jenis emas ini.');

            return;
        }

        $weightLimitExceeded = DB::transaction(function () use ($goldTypeId, $usesLegacyResponseOptions, $isWeightChecklist): bool {
            GoldType::query()
                ->whereKey($goldTypeId)
                ->lockForUpdate()
                ->firstOrFail();

            $checklist = $this->editingChecklistId === null
                ? new InspectionChecklist
                : InspectionChecklist::query()
                    ->where('gold_type_id', $goldTypeId)
                    ->lockForUpdate()
                    ->findOrFail($this->editingChecklistId);
            $status = $checklist->exists ? $checklist->status : 'active';
            $activeWeightsQuery = InspectionChecklist::query()
                ->where('gold_type_id', $goldTypeId)
                ->where('status', 'active')
                ->when(
                    $checklist->exists,
                    fn ($query) => $query->where('checklist_id', '!=', $checklist->getKey()),
                );
            $activeWeightHundredths = $activeWeightsQuery
                ->lockForUpdate()
                ->get(['weight_percentage'])
                ->sum(fn (InspectionChecklist $activeChecklist): int => (int) round(
                    (float) $activeChecklist->weight_percentage * 100,
                ));

            if ($status === 'active' && $this->weightPercentageEnabled) {
                $activeWeightHundredths += (int) round((float) $this->weightPercentage * 100);
            }

            if ($activeWeightHundredths > 10000) {
                return true;
            }

            $attributes = [
                'gold_type_id' => $goldTypeId,
                'checklist_name' => trim($this->checklistName),
                'description' => trim($this->description) !== '' ? trim($this->description) : null,
                'input_type' => $isWeightChecklist ? 'select' : $this->inputType,
                'weight_percentage' => $this->weightPercentageEnabled
                    && filled($this->weightPercentage)
                    ? number_format((float) $this->weightPercentage, 2, '.', '')
                    : null,
                'response_options' => $isWeightChecklist
                    ? $checklist->response_options
                    : ($this->inputType === 'select' && $usesLegacyResponseOptions
                    ? array_map(
                        fn (array $option): array => [
                            'label' => trim($option['label']),
                            'result' => $option['result'],
                            'requires_note' => $option['result'] === 'fail'
                                && (bool) ($option['requires_note'] ?? false),
                            'note_label' => $option['result'] === 'fail'
                                && (bool) ($option['requires_note'] ?? false)
                                    ? trim((string) ($option['note_label'] ?? ''))
                                    : null,
                            'weight_percentage' => number_format((float) $option['weight_percentage'], 2, '.', ''),
                        ],
                        $this->responseOptions,
                    )
                    : ($this->inputType === 'select'
                        ? $this->responseOptionsFromScaleOptions()
                        : null)),
                'is_required' => $this->isRequired,
                'display_order' => $checklist->exists
                    ? $checklist->display_order
                    : ((int) InspectionChecklist::query()
                        ->where('gold_type_id', $goldTypeId)
                        ->max('display_order')) + 1,
                'sort_order' => $checklist->exists
                    ? $checklist->sort_order
                    : ((int) InspectionChecklist::query()
                        ->where('gold_type_id', $goldTypeId)
                        ->max('sort_order')) + 1,
                'status' => $status,
            ];

            if ($isWeightChecklist) {
                $attributes['weight_tolerance_options'] = array_map(
                    function (array $option): array {
                        $percentage = (float) $option['percentage'];
                        $result = $percentage > 0 ? 'pass' : 'fail';

                        return [
                            'value' => (int) $option['value'],
                            'percentage' => number_format($percentage, 2, '.', ''),
                            'description' => trim($option['description']),
                            'minimum_difference' => number_format((float) $option['minimum_difference'], 3, '.', ''),
                            'maximum_difference' => number_format((float) $option['maximum_difference'], 3, '.', ''),
                            'result' => $result,
                            'requires_note' => false,
                            'note_label' => null,
                        ];
                    },
                    $this->scaleOptions,
                );
            } else {
                $attributes['scale_options'] = array_map(
                    fn (array $option): array => [
                        'value' => (int) $option['value'],
                        'percentage' => number_format((float) $option['percentage'], 2, '.', ''),
                        'description' => trim($option['description']),
                        'result' => $option['result'],
                        'requires_note' => $option['result'] === 'fail'
                            && (bool) ($option['requires_note'] ?? false),
                        'note_label' => $option['result'] === 'fail'
                            && (bool) ($option['requires_note'] ?? false)
                                ? trim((string) ($option['note_label'] ?? ''))
                                : null,
                    ],
                    $this->scaleOptions,
                );
                $attributes['weight_tolerance_options'] = null;
            }

            $checklist->fill($attributes);
            $checklist->save();

            return false;
        });

        if ($weightLimitExceeded) {
            $this->addError('weightPercentage', 'Total bobot item aktif tidak boleh melebihi 100%.');

            return;
        }

        $this->dispatch(
            'sweet-alert',
            icon: 'success',
            title: $this->editingChecklistId === null ? 'Pemeriksaan ditambahkan' : 'Pemeriksaan diperbarui',
            text: 'Checklist QC untuk jenis emas ini sudah diperbarui.',
        );

        $this->resetForm();
    }

    public function deleteChecklist(int $checklistId): void
    {
        abort_unless($this->canManageInspectionChecklists(), 403);

        $checklist = InspectionChecklist::query()
            ->where('gold_type_id', $this->selectedGoldTypeId())
            ->findOrFail($checklistId);

        if (! $checklist->canBeDeleted()) {
            $this->dispatch(
                'sweet-alert',
                icon: 'error',
                title: 'Pemeriksaan tidak dapat dihapus',
                text: 'Checklist ini sudah digunakan pada data pemeriksaan.',
            );

            return;
        }

        $checklist->delete();

        if ($this->editingChecklistId === $checklistId) {
            $this->resetForm();
        }

        $this->dispatch(
            'sweet-alert',
            icon: 'success',
            title: 'Pemeriksaan dihapus',
            text: 'Checklist yang belum digunakan berhasil dihapus.',
        );
    }

    public function deactivateChecklist(int $checklistId): void
    {
        abort_unless($this->canManageInspectionChecklists(), 403);

        $checklist = InspectionChecklist::query()
            ->where('gold_type_id', $this->selectedGoldTypeId())
            ->where('status', 'active')
            ->findOrFail($checklistId);

        $checklist->update(['status' => 'inactive']);

        if ($this->editingChecklistId === $checklistId) {
            $this->resetForm();
        }

        $this->dispatch(
            'sweet-alert',
            icon: 'success',
            title: 'Pemeriksaan dinonaktifkan',
            text: 'Riwayat QC sebelumnya tetap tersimpan.',
        );
    }

    public function reactivateChecklist(int $checklistId): void
    {
        abort_unless($this->canManageInspectionChecklists(), 403);

        $goldTypeId = $this->selectedGoldTypeId();
        $checklist = InspectionChecklist::query()
            ->where('gold_type_id', $goldTypeId)
            ->where('status', 'inactive')
            ->findOrFail($checklistId);

        $duplicateExists = InspectionChecklist::query()
            ->where('gold_type_id', $goldTypeId)
            ->where('status', 'active')
            ->whereRaw('LOWER(checklist_name) = ?', [mb_strtolower($checklist->checklist_name)])
            ->exists();

        if ($duplicateExists) {
            $this->addError('inactiveChecklists', 'Pemeriksaan dengan nama yang sama sudah aktif.');

            return;
        }

        $checklist->update([
            'status' => 'active',
            'display_order' => ((int) InspectionChecklist::query()
                ->where('gold_type_id', $goldTypeId)
                ->where('status', 'active')
                ->max('display_order')) + 1,
            'sort_order' => ((int) InspectionChecklist::query()
                ->where('gold_type_id', $goldTypeId)
                ->where('status', 'active')
                ->max('sort_order')) + 1,
        ]);

        $this->resetValidation();
        $this->dispatch(
            'sweet-alert',
            icon: 'success',
            title: 'Pemeriksaan diaktifkan kembali',
            text: 'Pemeriksaan akan muncul lagi di QC berikutnya.',
        );
    }

    protected function selectedGoldTypeId(): int
    {
        $this->validate([
            'selectedGoldTypeId' => ['required', 'integer', 'exists:gold_types,gold_type_id'],
        ]);

        return (int) $this->selectedGoldTypeId;
    }

    protected function activeGoldTypeId(): int
    {
        $goldType = GoldType::query()
            ->where('status', 'active')
            ->findOrFail($this->selectedGoldTypeId());

        return (int) $goldType->getKey();
    }

    protected function resetForm(): void
    {
        $this->resetValidation();
        $this->editingChecklistId = null;
        $this->checklistName = '';
        $this->inputType = 'select';
        $this->description = '';
        $this->isRequired = true;
        $this->weightPercentageEnabled = false;
        $this->weightPercentage = '0';
        $this->responseOptions = $this->defaultResponseOptions();
        $this->initialResponseOptions = $this->responseOptions;
        $this->scaleOptions = InspectionChecklist::defaultScaleOptions();
        $this->initialScaleOptions = $this->scaleOptions;
        $this->formOpen = false;
    }

    /**
     * @param  list<array<string, mixed>>  $options
     * @return list<array<string, mixed>>
     */
    private function scaleOptionsForForm(array $options): array
    {
        return array_map(
            fn (array $option): array => [
                ...$option,
                'percentage' => $this->formatPercentageForForm($option['percentage']),
                'minimum_difference' => is_numeric($option['minimum_difference'] ?? null)
                    ? rtrim(rtrim(number_format((float) $option['minimum_difference'], 3, '.', ''), '0'), '.')
                    : '',
                'maximum_difference' => is_numeric($option['maximum_difference'] ?? null)
                    ? rtrim(rtrim(number_format((float) $option['maximum_difference'], 3, '.', ''), '0'), '.')
                    : '',
            ],
            $options,
        );
    }

    private function formatPercentageForForm(string|int|float $percentage): string
    {
        return rtrim(rtrim(number_format((float) $percentage, 2, '.', ''), '0'), '.');
    }

    /**
     * @param  array<int, array<string, mixed>>  $options
     */
    private function maximumPassingResponseWeight(array $options): ?string
    {
        $weight = collect($options)
            ->filter(fn (array $option): bool => ($option['result'] ?? null) === 'pass')
            ->map(fn (array $option): float => (float) ($option['weight_percentage'] ?? 0))
            ->max();

        return is_numeric($weight) && $weight > 0
            ? number_format((float) $weight, 2, '.', '')
            : null;
    }

    /**
     * @return list<array{label: string, result: string, requires_note: bool, note_label: ?string, weight_percentage: string}>
     */
    private function responseOptionsFromScaleOptions(): array
    {
        $itemWeight = $this->weightPercentageEnabled ? (float) $this->weightPercentage : 0;

        return array_map(
            fn (array $option): array => [
                'label' => trim($option['description']),
                'result' => $option['result'],
                'requires_note' => $option['result'] === 'fail' && (bool) ($option['requires_note'] ?? false),
                'note_label' => $option['result'] === 'fail' && (bool) ($option['requires_note'] ?? false)
                    ? trim((string) ($option['note_label'] ?? ''))
                    : null,
                'weight_percentage' => number_format(
                    $itemWeight * (float) $option['percentage'] / 100,
                    2,
                    '.',
                    '',
                ),
            ],
            $this->scaleOptions,
        );
    }

    /**
     * @return array<int, array{label: string, result: string, requires_note: bool, note_label: string, weight_percentage: string}>
     */
    protected function defaultResponseOptions(): array
    {
        return [
            ['label' => 'Ada dan kondisi baik', 'result' => 'pass', 'requires_note' => false, 'note_label' => '', 'weight_percentage' => '0'],
            [
                'label' => 'Ada, tetapi rusak',
                'result' => 'fail',
                'requires_note' => true,
                'note_label' => 'Alasan kerusakan',
                'weight_percentage' => '0',
            ],
            [
                'label' => 'Tidak ada',
                'result' => 'fail',
                'requires_note' => true,
                'note_label' => 'Alasan tidak ada',
                'weight_percentage' => '0',
            ],
        ];
    }
}
