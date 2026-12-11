<?php

namespace App\Filament\Pages;

use App\Models\GoldType;
use App\Models\InspectionChecklist;
use Filament\Pages\Page;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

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
     * @var array<int, array{label: string, result: string, requires_note: bool, note_label: string, weight_percentage: string|int|float|null}>
     */
    public array $responseOptions = [];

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
            ->orderBy('checklist_name')
            ->get();
    }

    public function totalActiveWeightPercentage(): float
    {
        return (float) $this->checklists()->sum('weight_percentage');
    }

    public function updatedSelectedGoldTypeId(): void
    {
        $this->cancelForm();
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
        $this->inputType = $checklist->input_type === 'checkbox' ? 'select' : $checklist->input_type;
        $this->description = $checklist->description ?? '';
        $this->isRequired = (bool) $checklist->is_required;
        $this->weightPercentage = $checklist->weight_percentage;
        $this->weightPercentageEnabled = $this->inputType === 'number'
            && $checklist->weight_percentage !== null;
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
        $this->formOpen = true;
    }

    public function updatedInputType(): void
    {
        if ($this->inputType === 'select' && $this->responseOptions === []) {
            $this->responseOptions = $this->defaultResponseOptions();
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
        $this->validate([
            'checklistName' => ['required', 'string', 'max:150'],
            'inputType' => ['required', 'in:number,select'],
            'description' => ['nullable', 'string', 'max:255'],
            'isRequired' => ['boolean'],
            'weightPercentageEnabled' => ['boolean'],
            'weightPercentage' => [
                'exclude_unless:inputType,number',
                'exclude_if:weightPercentageEnabled,false',
                'required',
                'numeric',
                'min:0',
                'max:100',
                'decimal:0,2',
            ],
            'responseOptions' => [
                'exclude_unless:inputType,select',
                'required_if:inputType,select',
                'array',
                'min:2',
            ],
            'responseOptions.*.label' => [
                'exclude_unless:inputType,select',
                'required',
                'string',
                'max:100',
                'distinct:ignore_case',
            ],
            'responseOptions.*.result' => [
                'exclude_unless:inputType,select',
                'required',
                'in:pass,fail',
            ],
            'responseOptions.*.requires_note' => [
                'exclude_unless:inputType,select',
                'boolean',
            ],
            'responseOptions.*.note_label' => [
                'exclude_unless:inputType,select',
                'nullable',
                'string',
                'max:100',
            ],
            'responseOptions.*.weight_percentage' => [
                'exclude_unless:inputType,select',
                'required',
                'numeric',
                'min:0',
                'max:100',
                'decimal:0,2',
            ],
        ], [
            'checklistName.required' => 'Nama pemeriksaan wajib diisi.',
            'checklistName.max' => 'Nama pemeriksaan maksimal 150 karakter.',
            'inputType.in' => 'Pilih jenis jawaban yang tersedia.',
            'weightPercentage.required' => 'Persentase wajib diisi.',
            'weightPercentage.numeric' => 'Bobot harus berupa angka.',
            'weightPercentage.min' => 'Bobot tidak boleh kurang dari 0%.',
            'weightPercentage.max' => 'Bobot maksimal 100%.',
            'weightPercentage.decimal' => 'Bobot maksimal menggunakan dua angka desimal.',
            'responseOptions.*.weight_percentage.required' => 'Persentase setiap pilihan wajib diisi.',
            'responseOptions.*.weight_percentage.numeric' => 'Persentase harus berupa angka.',
            'responseOptions.*.weight_percentage.min' => 'Persentase tidak boleh kurang dari 0%.',
            'responseOptions.*.weight_percentage.max' => 'Persentase maksimal 100%.',
            'responseOptions.*.weight_percentage.decimal' => 'Persentase maksimal menggunakan dua angka desimal.',
            'responseOptions.min' => 'Pilihan jawaban minimal harus memiliki dua opsi.',
            'responseOptions.*.label.required' => 'Nama pilihan jawaban wajib diisi.',
            'responseOptions.*.label.max' => 'Nama pilihan jawaban maksimal 100 karakter.',
            'responseOptions.*.label.distinct' => 'Nama pilihan jawaban tidak boleh duplikat.',
            'responseOptions.*.result.in' => 'Tentukan hasil setiap pilihan.',
            'responseOptions.*.note_label.max' => 'Label alasan maksimal 100 karakter.',
        ]);

        $hasMissingReasonLabel = false;
        foreach ($this->responseOptions as $index => $option) {
            if (
                $this->inputType === 'select'
                && ($option['result'] ?? null) === 'fail'
                && (bool) ($option['requires_note'] ?? false)
                && blank($option['note_label'] ?? null)
            ) {
                $this->addError("responseOptions.{$index}.note_label", 'Label alasan wajib diisi untuk pilihan ini.');
                $hasMissingReasonLabel = true;
            }
        }

        if ($hasMissingReasonLabel) {
            return;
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

        DB::transaction(function () use ($goldTypeId): void {
            $checklist = $this->editingChecklistId === null
                ? new InspectionChecklist
                : InspectionChecklist::query()
                    ->where('gold_type_id', $goldTypeId)
                    ->findOrFail($this->editingChecklistId);
            $status = $checklist->exists ? $checklist->status : 'active';

            $checklist->fill([
                'gold_type_id' => $goldTypeId,
                'checklist_name' => trim($this->checklistName),
                'description' => trim($this->description) !== '' ? trim($this->description) : null,
                'input_type' => $this->inputType,
                'weight_percentage' => $this->inputType === 'number'
                    && $this->weightPercentageEnabled
                    && filled($this->weightPercentage)
                    ? number_format((float) $this->weightPercentage, 2, '.', '')
                    : null,
                'response_options' => $this->inputType === 'select'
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
                    : null,
                'is_required' => $this->isRequired,
                'display_order' => $checklist->exists
                    ? $checklist->display_order
                    : ((int) InspectionChecklist::query()
                        ->where('gold_type_id', $goldTypeId)
                        ->max('display_order')) + 1,
                'status' => $status,
            ]);
            $checklist->save();
        });

        $this->dispatch(
            'sweet-alert',
            icon: 'success',
            title: $this->editingChecklistId === null ? 'Pemeriksaan ditambahkan' : 'Pemeriksaan diperbarui',
            text: 'Checklist QC untuk jenis emas ini sudah diperbarui.',
        );

        $this->resetForm();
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
        ]);

        $this->resetValidation();
        $this->dispatch(
            'sweet-alert',
            icon: 'success',
            title: 'Pemeriksaan diaktifkan kembali',
            text: 'Pemeriksaan akan muncul lagi di QC berikutnya.',
        );
    }

    public function deleteChecklist(int $checklistId): void
    {
        abort_unless($this->canManageInspectionChecklists(), 403);

        $checklist = InspectionChecklist::query()
            ->where('gold_type_id', $this->selectedGoldTypeId())
            ->findOrFail($checklistId);
        $checklist->delete();

        if ($this->editingChecklistId === $checklistId) {
            $this->resetForm();
        }

        $this->dispatch(
            'sweet-alert',
            icon: 'success',
            title: 'Pemeriksaan dihapus',
            text: 'Checklist yang belum digunakan sudah dihapus.',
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
        $this->formOpen = false;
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
