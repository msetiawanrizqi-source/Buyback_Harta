<?php

namespace App\Filament\Pages;

use App\Models\BuybackItem;
use App\Models\BuybackTransaction;
use App\Models\GoldType;
use App\Models\Inspection;
use App\Models\InspectionChecklist;
use App\Models\InspectionDetail;
use App\Models\InspectionRecommendation;
use Filament\Pages\Page;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;

class InspectBuyback extends Page
{
    protected static ?string $title = 'Pemeriksaan Emas';

    protected static ?string $slug = 'pemeriksaan-emas';

    protected static bool $shouldRegisterNavigation = false;

    protected static string $view = 'filament.pages.inspect-buyback';

    #[Locked]
    public int $transactionId;

    #[Locked]
    public int $itemId;

    #[Locked]
    public bool $creatingKilobarItem = false;

    #[Locked]
    public ?int $kilobarTypeId = null;

    public string $mintedSearch = '';

    public string $kilobarSearch = '';

    public string $mintedStatusFilter = 'all';

    public string $kilobarStatusFilter = 'all';

    /**
     * @var array<int, bool|string|null>
     */
    public array $checklistValues = [];

    /**
     * @var array<int, string|null>
     */
    public array $standardWeightValues = [];

    /**
     * @var array<int, string|null>
     */
    public array $weightConditions = [];

    /**
     * @var array<int, string|null>
     */
    public array $checklistNotes = [];

    /**
     * @var array<int, int|string|null>
     */
    public array $scaleValues = [];

    public string $qcNotes = '';

    public bool $showScaleDetails = true;

    public ?int $activeScaleChecklistId = null;

    public string $manualEmaCode = '';

    public bool $emaCodeMismatch = false;

    public string $emaCodeMismatchReason = '';

    public function mount(): void
    {
        abort_unless(auth()->user()?->can('buyback.inspect'), 403);

        $this->transactionId = request()->integer('transaction');
        $this->itemId = request()->integer('item');

        abort_unless($this->transactionId > 0, 404);

        if ($this->itemId === 0) {
            $targets = $this->transaction->itemTypeTargets()
                ->with('goldType')
                ->get();
            $kilobarTarget = $targets->first(
                fn ($target): bool => mb_strtolower(trim($target->goldTypeNameForHistory() ?? '')) === 'kilobar',
            );
            $nonKilobarTargetExists = $targets->contains(
                fn ($target): bool => mb_strtolower(trim($target->goldTypeNameForHistory() ?? '')) !== 'kilobar',
            );

            abort_unless($kilobarTarget !== null && ! $nonKilobarTargetExists, 404);
            abort_unless($this->transaction->transaction_status !== 'completed', 404);

            $this->creatingKilobarItem = true;
            $this->kilobarTypeId = (int) $kilobarTarget->gold_type_id;
            $this->loadEmptyInspection();

            return;
        }

        abort_unless(
            $this->transaction->items()->whereKey($this->itemId)->exists(),
            404,
        );

        $this->loadExistingInspection();
    }

    public function hydrate(): void
    {
        $this->normalizeMintedStatusFilter();
    }

    public function updatedMintedStatusFilter(): void
    {
        $this->normalizeMintedStatusFilter();
    }

    public function updatedChecklistValues(mixed $value, mixed $key = null): void
    {
        if (! $this->usesCustomScales() || $key === null) {
            return;
        }

        $checklist = $this->checklists->firstWhere('checklist_id', (int) $key);
        if ($checklist === null) {
            return;
        }

        if ($this->usesWeightToleranceMeasurement($checklist)) {
            $option = $this->weightToleranceOptionForActual($checklist, $value);
            $this->scaleValues[$checklist->getKey()] = $option['value'] ?? '';
            $this->resetValidation("checklistValues.{$checklist->getKey()}");
            $this->resetValidation("scaleValues.{$checklist->getKey()}");

            return;
        }

        if ($checklist->input_type === 'number') {
            return;
        }

        $options = collect($this->scaleOptionsForChecklist($checklist));
        $option = $checklist->input_type === 'select'
            ? $options->first(fn (array $scale): bool => $scale['description'] === (string) $value)
            : $this->scaleOptionForChecklistValue($checklist, $value, $options->all());

        $this->scaleValues[$checklist->getKey()] = $option['value'] ?? '';
    }

    public function updatedStandardWeightValues(mixed $value, mixed $key = null): void
    {
        if (! $this->usesCustomScales() || $key === null) {
            return;
        }

        $checklist = $this->checklists->firstWhere('checklist_id', (int) $key);
        if ($checklist === null || ! $checklist->hasWeightToleranceOptions()) {
            return;
        }

        $option = $this->weightToleranceOptionForActual(
            $checklist,
            $this->checklistValues[$checklist->getKey()] ?? null,
        );
        $this->scaleValues[$checklist->getKey()] = $option['value'] ?? '';
        $this->resetValidation("standardWeightValues.{$checklist->getKey()}");
        $this->resetValidation("checklistValues.{$checklist->getKey()}");
        $this->resetValidation("scaleValues.{$checklist->getKey()}");
    }

    public function updatedWeightConditions(mixed $value, mixed $key = null): void
    {
        if (! $this->usesCustomScales() || $key === null) {
            return;
        }

        $checklist = $this->checklists->firstWhere('checklist_id', (int) $key);
        if (
            $checklist === null
            || ! $checklist->isGoldWeightChecklist()
            || $this->usesWeightToleranceMeasurement($checklist)
        ) {
            return;
        }

        $result = $value === 'not_matching' ? 'fail' : 'pass';
        $option = collect($this->scaleOptionsForChecklist($checklist))
            ->first(fn (array $scale): bool => $scale['result'] === $result);

        $this->scaleValues[$checklist->getKey()] = $option['value'] ?? '';
    }

    private function normalizeMintedStatusFilter(): void
    {
        if (! in_array($this->mintedStatusFilter, ['all', 'approved', 'rejected', 'pending'], true)) {
            $this->mintedStatusFilter = 'all';
        }
    }

    #[Computed]
    public function transaction(): BuybackTransaction
    {
        return BuybackTransaction::query()
            ->with('channel')
            ->findOrFail($this->transactionId);
    }

    /**
     * @return Collection<int, BuybackItem>
     */
    #[Computed]
    public function transactionItems(): Collection
    {
        return $this->transaction
            ->items()
            ->with([
                'goldType',
                'inspection.inspector.department',
                'inspection.details.checklist',
            ])
            ->orderBy('item_id')
            ->get();
    }

    #[Computed]
    public function item(): BuybackItem
    {
        return $this->transaction
            ->items()
            ->with(['goldType', 'goldProduct'])
            ->findOrFail($this->itemId);
    }

    #[Computed]
    public function itemIsKilobar(): bool
    {
        return $this->creatingKilobarItem
            || mb_strtolower(trim($this->item->goldTypeNameForHistory() ?? '')) === 'kilobar';
    }

    /**
     * @return Collection<int, InspectionChecklist>
     */
    #[Computed]
    public function checklists(): Collection
    {
        $goldTypeId = $this->creatingKilobarItem
            ? $this->kilobarTypeId
            : $this->item->gold_type_id;

        return $this->checklistsForGoldType($goldTypeId)
            ->reject(fn (InspectionChecklist $checklist): bool => $this->itemIsKilobar
                && mb_strtolower(trim($checklist->checklist_name)) === 'kode ema')
            ->values();
    }

    #[Computed]
    public function inspection(): ?Inspection
    {
        return $this->item->inspection()
            ->with(['details.checklist', 'inspector.department'])
            ->first();
    }

    #[Computed]
    public function nextUninspectedItem(): ?BuybackItem
    {
        return $this->transaction
            ->items()
            ->whereDoesntHave('inspection')
            ->where('item_id', '!=', $this->itemId)
            ->orderBy('item_id')
            ->first();
    }

    public function hasReachedItemTarget(): bool
    {
        return $this->transaction->hasReachedItemTarget();
    }

    public function canCompleteTransaction(): bool
    {
        if ($this->transaction->transaction_status === 'completed') {
            return true;
        }

        return $this->transaction->canProceedToCompletion();
    }

    public function inspectedItemCount(): int
    {
        return $this->transactionItems
            ->filter(fn (BuybackItem $item): bool => $item->inspection !== null)
            ->count();
    }

    /**
     * @param  array<int, string|null>  $values
     */
    public function matchesSearch(string $search, array $values): bool
    {
        $search = trim($search);

        if ($search === '') {
            return true;
        }

        foreach ($values as $value) {
            if ($value !== null && mb_stripos($value, $search) !== false) {
                return true;
            }
        }

        return false;
    }

    public function matchesStatusFilter(string $filter, ?string $status): bool
    {
        return match ($filter) {
            'all' => true,
            'approved' => $status === 'approved',
            'rejected' => $status === 'rejected',
            'pending' => in_array($status, [null, '', 'pending'], true),
            default => false,
        };
    }

    /**
     * @return array{missing: int, failed: int}
     */
    public function checklistReadiness(): array
    {
        $missing = 0;
        $failed = 0;

        foreach ($this->checklists as $checklist) {
            $value = $this->checklistValues[$checklist->getKey()] ?? null;
            $isWeightChecklist = $checklist->input_type === 'number'
                && mb_strtolower(trim($checklist->checklist_name)) === 'berat emas';

            if ($this->usesCustomScales()) {
                if (
                    $this->usesWeightToleranceMeasurement($checklist)
                    && ($this->standardWeightForChecklist($checklist) === null
                        || ! is_numeric($value)
                        || (float) $value <= 0
                        || $this->actualWeightExceedsStandardForChecklist($checklist, $value))
                ) {
                    $missing++;

                    continue;
                }

                $selectedScale = $this->selectedScaleOption($checklist);

                if (
                    ($checklist->is_required || filled($value) || $this->usesWeightToleranceMeasurement($checklist))
                    && $selectedScale === null
                ) {
                    $missing++;
                } elseif ($selectedScale !== null && $selectedScale['result'] === 'fail') {
                    $failed++;
                }

                continue;
            }

            if ($isWeightChecklist) {
                $condition = $this->weightCondition((int) $checklist->getKey());

                if ($condition === '') {
                    $missing++;
                } elseif (! is_numeric($value) || (float) $value <= 0) {
                    $missing++;
                } elseif ($condition === 'not_matching' && blank($this->checklistNotes[$checklist->getKey()] ?? null)) {
                    $missing++;
                } elseif ($condition === 'not_matching') {
                    $failed++;
                }

                continue;
            }

            if ($checklist->input_type === 'number') {
                if ($checklist->is_required && (! is_numeric($value) || (float) $value <= 0)) {
                    $missing++;
                }

                continue;
            }

            if ($checklist->input_type === 'select') {
                $option = $this->selectedResponseOption($checklist);

                if ($checklist->is_required && $option === null) {
                    $missing++;
                } elseif (
                    $option !== null
                    && $option['result'] === 'fail'
                    && ($option['requires_note'] ?? false)
                ) {
                    if (blank($this->checklistNotes[$checklist->getKey()] ?? null)) {
                        $missing++;
                    } else {
                        $failed++;
                    }
                } elseif ($option !== null && $option['result'] === 'fail') {
                    $failed++;
                }

                continue;
            }

            if ($this->isBullionProtectChecklist($checklist)) {
                if ($checklist->is_required) {
                    if ($value === '') {
                        $missing++;
                    } elseif ($value !== 'present') {
                        $failed++;
                    }
                }

                continue;
            }

            if ($checklist->is_required && ! in_array($value, [true, 1, '1'], true)) {
                $failed++;
            }
        }

        return ['missing' => $missing, 'failed' => $failed];
    }

    public function hasCompleteWeightConfiguration(): bool
    {
        $weights = $this->scoringWeightsByChecklist();

        return $weights !== []
            && array_sum(array_map(
                fn (float $weight): int => (int) round($weight * 100),
                $weights,
            )) === 10000;
    }

    public function canSaveQc(): bool
    {
        if (
            $this->transaction->transaction_status === 'completed'
            || $this->checklists->isEmpty()
        ) {
            return false;
        }

        if ($this->usesCustomScales()) {
            if (! $this->hasCompleteWeightConfiguration()) {
                return false;
            }

            if ($this->itemIsKilobar && ! $this->emaCodeMismatch && blank($this->manualEmaCode)) {
                return false;
            }

            if ($this->itemIsKilobar && $this->emaCodeMismatch && blank($this->emaCodeMismatchReason)) {
                return false;
            }

            return $this->checklistReadiness()['missing'] === 0;
        }

        return true;
    }

    public function recommendationScore(): ?float
    {
        if ($this->usesCustomScales()) {
            $score = 0.0;
            $hasCalculatedWeight = false;

            foreach ($this->checklists as $checklist) {
                $weight = $this->weightPercentageFor($checklist);
                $option = $this->selectedScaleOption($checklist);

                if ($weight === null || $weight <= 0 || $option === null) {
                    continue;
                }

                $hasCalculatedWeight = true;
                $score += $weight * (float) $option['percentage'] / 100;
            }

            if ($this->itemIsKilobar && is_numeric($this->emaCodeWeightPercentage())) {
                $emaWeight = (float) $this->emaCodeWeightPercentage();

                if ($this->emaCodeMismatch || filled($this->manualEmaCode)) {
                    $hasCalculatedWeight = true;
                    if (! $this->emaCodeMismatch) {
                        $score += $emaWeight;
                    }
                }
            }

            return $hasCalculatedWeight ? round($score, 2) : null;
        }

        $scoreHundredths = 0;
        $maximumScoreHundredths = 0;
        $hasCalculatedWeight = false;

        foreach ($this->checklists as $checklist) {
            if (
                $checklist->input_type === 'number'
                && $checklist->weight_percentage === null
                && ! $checklist->isGoldWeightChecklist()
            ) {
                continue;
            }

            $key = (int) $checklist->getKey();
            $value = $this->checklistValues[$key] ?? null;
            $selectedOption = $checklist->input_type === 'select'
                ? $this->selectedResponseOption($checklist)
                : null;
            $isWeightChecklist = $checklist->isGoldWeightChecklist();
            $contributesWeight = match (true) {
                $checklist->input_type === 'select' => $selectedOption !== null,
                $isWeightChecklist => $this->weightCondition($key) === 'matching',
                $this->isBullionProtectChecklist($checklist) => $value === 'present',
                $checklist->input_type === 'checkbox' => (bool) $value,
                $checklist->input_type === 'number' => is_numeric($value) && (float) $value > 0,
                default => false,
            };
            $weightPercentage = $this->weightPercentageFor($checklist, $selectedOption);
            $maximumWeightPercentage = $weightPercentage;

            if ($checklist->input_type === 'select') {
                $optionWeights = [];

                foreach ($checklist->response_options ?? [] as $option) {
                    $optionWeight = $this->weightPercentageFor($checklist, $option);

                    if ($optionWeight !== null) {
                        $optionWeights[] = $optionWeight;
                    }
                }

                $maximumWeightPercentage = $optionWeights === [] ? null : max($optionWeights);
            }

            $hasValue = $selectedOption !== null
                || ($value !== null && $value !== '')
                || ($isWeightChecklist && $this->weightCondition($key) === 'not_matching');

            if ($weightPercentage !== null && $hasValue) {
                $hasCalculatedWeight = true;

                if ($maximumWeightPercentage !== null) {
                    $maximumScoreHundredths += (int) round($maximumWeightPercentage * 100);
                }
            }

            if ($contributesWeight && $weightPercentage !== null) {
                $scoreHundredths += (int) round($weightPercentage * 100);
            }
        }

        if ($this->itemIsKilobar && $this->emaCodeMismatch) {
            $emaCodeWeight = $this->emaCodeWeightPercentage();

            if ($emaCodeWeight !== null) {
                $hasCalculatedWeight = true;
                $maximumScoreHundredths += (int) round($emaCodeWeight * 100);
            }
        }

        return $hasCalculatedWeight && $maximumScoreHundredths > 0
            ? round($scoreHundredths / $maximumScoreHundredths * 100, 2)
            : ($hasCalculatedWeight ? 0 : null);
    }

    public function displayedRecommendationScore(): ?float
    {
        return $this->recommendationScore();
    }

    public function displayedRecommendation(): ?InspectionRecommendation
    {
        return $this->recommendationForScore($this->displayedRecommendationScore());
    }

    public function passedCheckboxCount(): int
    {
        return $this->checklists
            ->filter(fn (InspectionChecklist $checklist): bool => $checklist->input_type === 'checkbox'
                && ($this->isBullionProtectChecklist($checklist)
                    ? ($this->checklistValues[$checklist->getKey()] ?? '') === 'present'
                    : (bool) ($this->checklistValues[$checklist->getKey()] ?? false)))
            ->count();
    }

    public function weightCondition(int $checklistId): string
    {
        return (string) ($this->weightConditions[$checklistId] ?? '');
    }

    public function setWeightCondition(int $checklistId, string $value): void
    {
        abort_unless(auth()->user()?->can('buyback.inspect'), 403);
        abort_unless($this->transaction->transaction_status !== 'completed', 403);
        abort_unless(in_array($value, ['', 'matching', 'not_matching'], true), 422);

        $checklist = $this->checklists->firstWhere('checklist_id', $checklistId);
        abort_unless(
            $checklist !== null
                && $checklist->isGoldWeightChecklist()
                && ! $this->usesWeightToleranceMeasurement($checklist),
            404,
        );

        $this->weightConditions[$checklistId] = $value;

        if ($this->usesCustomScales()) {
            $result = $value === 'not_matching' ? 'fail' : 'pass';
            $scale = collect($this->scaleOptionsForChecklist($checklist))
                ->first(fn (array $option): bool => $option['result'] === $result);
            $this->scaleValues[$checklistId] = $scale['value'] ?? '';
        }

        if ($value !== 'not_matching') {
            $this->checklistNotes[$checklistId] = '';
        }
    }

    public function setScaleValue(int $checklistId, string $value): void
    {
        abort_unless(auth()->user()?->can('buyback.inspect'), 403);
        abort_unless($this->transaction->transaction_status !== 'completed', 403);

        $checklist = $this->checklists->firstWhere('checklist_id', $checklistId);
        abort_unless($checklist !== null, 404);
        abort_unless(! $this->usesWeightToleranceMeasurement($checklist), 422);
        abort_unless(
            $value === ''
                || collect($this->scaleOptionsForChecklist($checklist))
                    ->contains(fn (array $option): bool => (string) $option['value'] === $value),
            422,
        );

        $this->scaleValues[$checklistId] = $value === '' ? '' : (int) $value;
        $option = $value === ''
            ? null
            : collect($this->scaleOptionsForChecklist($checklist))->first(
                fn (array $scale): bool => (string) $scale['value'] === $value,
            );

        if ($checklist->isGoldWeightChecklist()) {
            $this->weightConditions[$checklistId] = match ($option['result'] ?? null) {
                'pass' => 'matching',
                'fail' => 'not_matching',
                default => '',
            };
            if ($checklist->input_type === 'select') {
                $this->checklistValues[$checklistId] = $option['description'] ?? '';
            }
        } elseif ($checklist->input_type === 'select') {
            $this->checklistValues[$checklistId] = $option['description'] ?? '';
        } elseif ($checklist->input_type === 'checkbox') {
            $this->checklistValues[$checklistId] = match ($option['result'] ?? null) {
                'pass' => $this->isBullionProtectChecklist($checklist) ? 'present' : true,
                'fail' => $this->isBullionProtectChecklist($checklist) ? 'missing' : false,
                default => '',
            };
        }

        if (
            $option === null
            || $option['result'] !== 'fail'
            || ! ($option['requires_note'] ?? false)
        ) {
            $this->checklistNotes[$checklistId] = '';
        }

        $this->resetValidation("scaleValues.{$checklistId}");
        $this->resetValidation("checklistValues.{$checklistId}");
    }

    /**
     * @return array{value: int, percentage: float, description: string, result: string, requires_note: bool, note_label: ?string}|null
     */
    public function selectedScaleOption(InspectionChecklist $checklist): ?array
    {
        $selectedValue = $this->scaleValues[$checklist->getKey()] ?? null;

        if ($selectedValue === null || $selectedValue === '') {
            return null;
        }

        if ($this->usesWeightToleranceMeasurement($checklist) && (string) $selectedValue === '0') {
            return $this->weightToleranceOptionForActual(
                $checklist,
                $this->checklistValues[$checklist->getKey()] ?? null,
            );
        }

        return collect($this->scaleOptionsForChecklist($checklist))
            ->first(fn (array $option): bool => (string) $option['value'] === (string) $selectedValue);
    }

    public function standardWeightForChecklist(InspectionChecklist $checklist): ?float
    {
        if (! $checklist->hasWeightToleranceOptions()) {
            return null;
        }

        $systemStandardWeight = $this->systemStandardWeightForChecklist($checklist);
        if ($systemStandardWeight !== null) {
            return $systemStandardWeight;
        }

        if (! $this->itemIsKilobar) {
            return null;
        }

        $manualStandardWeight = $this->standardWeightValues[$checklist->getKey()] ?? null;

        return is_numeric($manualStandardWeight) && (float) $manualStandardWeight > 0
            ? (float) $manualStandardWeight
            : null;
    }

    public function systemStandardWeightForChecklist(InspectionChecklist $checklist): ?float
    {
        if (! $checklist->hasWeightToleranceOptions() || $this->creatingKilobarItem) {
            return null;
        }

        $standardWeight = $this->item->weight_snapshot;

        return is_numeric($standardWeight) && (float) $standardWeight > 0
            ? (float) $standardWeight
            : null;
    }

    public function scaleOptionsForChecklist(InspectionChecklist $checklist): array
    {
        return $checklist->hasWeightToleranceOptions()
            && ! $this->usesWeightToleranceMeasurement($checklist)
            ? $checklist->legacyScaleOptionsForScoring()
            : $checklist->scaleOptionsForScoring();
    }

    private function usesWeightToleranceMeasurement(InspectionChecklist $checklist): bool
    {
        return $checklist->hasWeightToleranceOptions()
            && ($this->systemStandardWeightForChecklist($checklist) !== null || $this->itemIsKilobar);
    }

    public function weightDifferenceForChecklist(InspectionChecklist $checklist, mixed $actualWeight = null): ?float
    {
        $standardWeight = $this->standardWeightForChecklist($checklist);
        $actualWeight ??= $this->checklistValues[$checklist->getKey()] ?? null;

        if ($standardWeight === null || ! is_numeric($actualWeight) || (float) $actualWeight <= 0) {
            return null;
        }

        return abs(
            (int) round($standardWeight * 1000)
            - (int) round((float) $actualWeight * 1000),
        ) / 1000;
    }

    public function actualWeightExceedsStandardForChecklist(
        InspectionChecklist $checklist,
        mixed $actualWeight = null,
    ): bool {
        $standardWeight = $this->standardWeightForChecklist($checklist);
        $actualWeight ??= $this->checklistValues[$checklist->getKey()] ?? null;

        return $standardWeight !== null
            && is_numeric($actualWeight)
            && (float) $actualWeight > $standardWeight;
    }

    /**
     * @return array{value: int|string, percentage: float|string, description: string, result: string, requires_note: bool, note_label: ?string, minimum_difference?: string, maximum_difference?: string}|null
     */
    private function weightToleranceOptionForActual(InspectionChecklist $checklist, mixed $actualWeight): ?array
    {
        $difference = $this->weightDifferenceForChecklist($checklist, $actualWeight);
        if ($difference === null) {
            return null;
        }

        $differenceInThousandths = (int) round($difference * 1000);

        $matchedOption = collect($checklist->scaleOptionsForScoring())->first(
            fn (array $option): bool => is_numeric($option['minimum_difference'] ?? null)
                && is_numeric($option['maximum_difference'] ?? null)
                && $differenceInThousandths >= (int) round((float) $option['minimum_difference'] * 1000)
                && $differenceInThousandths <= (int) round((float) $option['maximum_difference'] * 1000),
        );

        return $matchedOption ?? [
            'value' => 0,
            'percentage' => '0.00',
            'description' => 'Di luar toleransi',
            'result' => 'fail',
            'requires_note' => false,
            'note_label' => null,
        ];
    }

    public function scoreForChecklist(InspectionChecklist $checklist): ?float
    {
        $option = $this->selectedScaleOption($checklist);
        $weight = $this->weightPercentageFor($checklist);

        return $option === null || $weight === null
            ? null
            : round($weight * (float) $option['percentage'] / 100, 4);
    }

    public function itemWeightPercentage(InspectionChecklist $checklist): ?float
    {
        return $this->weightPercentageFor($checklist);
    }

    public function scaleDetailsChecklist(): ?InspectionChecklist
    {
        return $this->checklists->firstWhere('checklist_id', $this->activeScaleChecklistId)
            ?? $this->checklists->first();
    }

    public function selectScaleDetailsChecklist(int $checklistId): void
    {
        abort_unless($this->checklists->contains('checklist_id', $checklistId), 404);
        $this->activeScaleChecklistId = $checklistId;
    }

    public function toggleScaleDetails(): void
    {
        $this->showScaleDetails = ! $this->showScaleDetails;
    }

    public function setWeightMismatch(int $checklistId, bool $isMismatch): void
    {
        $this->setWeightCondition($checklistId, $isMismatch ? 'not_matching' : 'matching');
    }

    public function setEmaCodeMismatch(bool $isMismatch): void
    {
        abort_unless(auth()->user()?->can('buyback.inspect'), 403);
        abort_unless($this->transaction->transaction_status !== 'completed', 403);
        abort_unless($this->itemIsKilobar, 404);

        $this->emaCodeMismatch = $isMismatch;
        if ($isMismatch) {
            $this->manualEmaCode = '';
        }
        $this->resetValidation('manualEmaCode');
        $this->resetValidation('emaCodeMismatchReason');

        if (! $isMismatch) {
            $this->emaCodeMismatchReason = '';
        }
    }

    public function hasUnsavedInspectionChanges(): bool
    {
        $inspection = $this->inspection;

        if ($inspection === null) {
            return true;
        }

        $detailsById = $inspection->details->keyBy('checklist_id');

        foreach ($this->checklists as $checklist) {
            $value = $this->checklistValues[$checklist->getKey()] ?? null;
            $detail = $detailsById->get($checklist->getKey());

            if ($detail === null) {
                return true;
            }

            $selectedOption = $checklist->input_type === 'select'
                ? $this->selectedResponseOption($checklist)
                : null;
            $currentWeightPercentage = $this->weightPercentageFor($checklist, $selectedOption);
            $currentWeight = $currentWeightPercentage === null
                ? null
                : (int) round($currentWeightPercentage * 100);
            $savedWeight = is_numeric($detail->weight_percentage_snapshot)
                ? (int) round((float) $detail->weight_percentage_snapshot * 100)
                : null;

            if ($currentWeight !== $savedWeight) {
                return true;
            }

            if (
                $checklist->isGoldWeightChecklist()
                && $this->usesCustomScales()
                && (string) ($this->scaleValues[$checklist->getKey()] ?? '') !== (string) ($detail->scale_value_snapshot ?? '')
            ) {
                return true;
            }

            if (trim((string) ($this->checklistNotes[$checklist->getKey()] ?? '')) !== trim((string) ($detail->notes ?? ''))) {
                return true;
            }

            if ($checklist->input_type === 'select') {
                if (
                    (string) $value !== (string) ($detail->response_value ?? '')
                    && ! $this->usesCustomScales()
                ) {
                    return true;
                }

                $selectedScale = $this->selectedScaleOption($checklist);
                $expectedResult = $selectedScale['result'] ?? $selectedOption['result'] ?? 'skipped';

                if ($detail->result !== $expectedResult) {
                    return true;
                }

                continue;
            }

            if ($this->usesCustomScales()) {
                if ((string) ($this->scaleValues[$checklist->getKey()] ?? '') !== (string) ($detail->scale_value_snapshot ?? '')) {
                    return true;
                }
            }

            if ($checklist->input_type === 'checkbox') {
                if ($this->isBullionProtectChecklist($checklist)) {
                    $expectedResult = match ($detail->result) {
                        'pass' => 'present',
                        'fail' => 'missing',
                        'damaged' => 'damaged',
                        default => '',
                    };

                    if ($value !== $expectedResult) {
                        return true;
                    }

                    continue;
                }

                $expectedResult = (bool) $value
                    ? 'pass'
                    : ($checklist->is_required ? 'fail' : 'skipped');

                if ($detail->result !== $expectedResult) {
                    return true;
                }

                continue;
            }

            $currentValue = is_numeric($value) ? number_format((float) $value, 3, '.', '') : '';
            if (! in_array($detail->result, ['pass', 'measured', 'fail', 'skipped'], true)) {
                return true;
            }

            $savedValue = is_numeric($detail->manual_value)
                ? number_format((float) $detail->manual_value, 3, '.', '')
                : '';

            if ($currentValue !== $savedValue) {
                return true;
            }
        }

        if (trim($this->qcNotes) !== trim((string) ($inspection->qc_notes ?? ''))) {
            return true;
        }

        if (! $this->itemIsKilobar) {
            return false;
        }

        $manualEmaCode = trim($this->manualEmaCode);
        $expectedEmaCode = preg_match('/^\d+$/', $manualEmaCode) === 1
            ? 'EMA-'.$manualEmaCode
            : '';

        return $expectedEmaCode !== trim((string) ($this->item->ema_code_snapshot ?? ''))
            || $this->emaCodeMismatch !== (bool) $this->item->ema_code_mismatch
            || trim($this->emaCodeMismatchReason) !== trim((string) ($this->item->ema_code_mismatch_reason ?? ''));
    }

    public function selectedItemNumber(): int
    {
        return $this->transactionItems
            ->values()
            ->search(fn (BuybackItem $item): bool => $item->getKey() === $this->itemId) + 1;
    }

    public function selectItem(int $itemId): void
    {
        abort_unless(auth()->user()?->can('buyback.inspect'), 403);

        abort_unless($this->transaction->items()->whereKey($itemId)->exists(), 404);

        $this->itemId = $itemId;
        $this->creatingKilobarItem = false;
        $this->kilobarTypeId = null;
        $this->resetValidation();
        unset($this->item, $this->checklists, $this->inspection);
        $this->loadExistingInspection();
    }

    public function setChecklistValue(int $checklistId, string $value): void
    {
        abort_unless(auth()->user()?->can('buyback.inspect'), 403);
        abort_unless($this->transaction->transaction_status !== 'completed', 403);
        abort_unless(in_array($value, ['', 'present', 'missing', 'damaged'], true), 422);
        $checklist = $this->checklists->firstWhere('checklist_id', $checklistId);
        abort_unless($checklist !== null && $this->isBullionProtectChecklist($checklist), 404);

        $this->checklistValues[$checklistId] = $value;
        $this->updatedChecklistValues($value, $checklistId);

        if (! in_array($value, ['missing', 'damaged'], true)) {
            $this->checklistNotes[$checklistId] = '';
        }
    }

    public function setCheckboxChecklistValue(int $checklistId, string $value): void
    {
        abort_unless(auth()->user()?->can('buyback.inspect'), 403);
        abort_unless($this->transaction->transaction_status !== 'completed', 403);
        abort_unless(in_array($value, ['', '0', '1'], true), 422);

        $checklist = $this->checklists->firstWhere('checklist_id', $checklistId);
        abort_unless(
            $checklist !== null
                && $checklist->input_type === 'checkbox'
                && ! $this->isBullionProtectChecklist($checklist),
            404,
        );

        $this->checklistValues[$checklistId] = $value === '' ? '' : $value === '1';
        $this->updatedChecklistValues($this->checklistValues[$checklistId], $checklistId);
    }

    public function setSelectChecklistValue(int $checklistId, string $value): void
    {
        abort_unless(auth()->user()?->can('buyback.inspect'), 403);
        abort_unless($this->transaction->transaction_status !== 'completed', 403);

        $checklist = $this->checklists->firstWhere('checklist_id', $checklistId);
        abort_unless($checklist !== null && $checklist->input_type === 'select', 404);
        abort_unless(
            $value === ''
                || collect($checklist->response_options ?? [])->contains('label', $value),
            422,
        );

        $selectionChanged = ($this->checklistValues[$checklistId] ?? '') !== $value;
        $this->checklistValues[$checklistId] = $value;
        $option = $this->selectedResponseOption($checklist);

        if ($this->usesCustomScales()) {
            $scaleOption = collect($this->scaleOptionsForChecklist($checklist))
                ->first(fn (array $scale): bool => $scale['description'] === $value);
            $this->scaleValues[$checklistId] = $scaleOption['value'] ?? '';
        }

        if ($selectionChanged
            || $option === null
            || $option['result'] !== 'fail'
            || ! ($option['requires_note'] ?? false)
        ) {
            $this->checklistNotes[$checklistId] = '';
        }
    }

    public function openInspection(int $itemId): void
    {
        abort_unless(auth()->user()?->can('buyback.inspect'), 403);
        abort_unless($this->transaction->items()->whereKey($itemId)->exists(), 404);

        $this->selectItem($itemId);
        $this->dispatch('open-modal', id: 'qc-inspection-modal');
    }

    public function openKilobarInspection(int $rowIndex): void
    {
        abort_unless(auth()->user()?->can('buyback.inspect'), 403);
        abort_unless($this->transaction->transaction_status !== 'completed', 403);

        $kilobarItems = $this->transactionItems->filter(
            fn (BuybackItem $item): bool => mb_strtolower(trim($item->goldTypeNameForHistory() ?? '')) === 'kilobar',
        )->values();
        $existingItem = $kilobarItems->get($rowIndex);

        if ($existingItem !== null) {
            $this->openInspection((int) $existingItem->getKey());

            return;
        }

        $kilobarTarget = $this->transaction->itemTypeTargets()
            ->with('goldType')
            ->get()
            ->first(fn ($target): bool => mb_strtolower(trim($target->goldTypeNameForHistory() ?? '')) === 'kilobar');

        abort_unless($kilobarTarget !== null && $rowIndex >= 0 && $rowIndex < $kilobarTarget->quantity, 404);

        $this->creatingKilobarItem = true;
        $this->kilobarTypeId = (int) $kilobarTarget->gold_type_id;
        $this->resetValidation();
        unset($this->item, $this->checklists, $this->inspection);
        $this->loadEmptyInspection();
        $this->dispatch('open-modal', id: 'qc-inspection-modal');
    }

    public function saveInspection(?string $decision = null, ?float $confirmedScore = null): ?array
    {
        abort_unless(auth()->user()?->can('buyback.inspect'), 403);
        abort_unless($this->transaction->transaction_status !== 'completed', 403);
        abort_unless(
            $decision === null || in_array($decision, ['approved', 'rejected'], true),
            422,
        );

        $checklists = $this->checklists;
        if ($this->usesCustomScales()) {
            foreach ($checklists as $checklist) {
                $this->synchronizeChecklistFromScale($checklist);
            }
        }

        $rules = [
            'checklistValues' => ['required', 'array', 'min:1'],
            'standardWeightValues' => ['nullable', 'array'],
            'checklistNotes' => ['nullable', 'array'],
            'qcNotes' => ['nullable', 'string', 'max:500'],
            'manualEmaCode' => ['nullable', 'string', 'max:100', 'regex:/^\d+$/'],
        ];
        $messages = [
            'manualEmaCode.required' => 'Kode EMA wajib diisi untuk jenis emas Goldbar.',
            'manualEmaCode.regex' => 'Kode EMA hanya boleh berisi angka.',
        ];

        if ($this->itemIsKilobar) {
            $rules['manualEmaCode'] = $this->emaCodeMismatch
                ? ['nullable', 'string', 'max:100', 'regex:/^\d+$/']
                : ['required', 'string', 'max:100', 'regex:/^\d+$/'];
            $rules['emaCodeMismatch'] = ['required', 'boolean'];
            $rules['emaCodeMismatchReason'] = $this->emaCodeMismatch
                ? ['required', 'string', 'max:1000']
                : ['nullable', 'string', 'max:1000'];
            $messages['emaCodeMismatchReason.required'] = 'Alasan ketidaksesuaian kode EMA wajib diisi.';
        }

        foreach ($checklists as $checklist) {
            $key = (int) $checklist->getKey();
            $field = "checklistValues.{$key}";
            $noteField = "checklistNotes.{$key}";
            $isBullionProtect = $this->isBullionProtectChecklist($checklist);
            $isWeightChecklist = $checklist->isGoldWeightChecklist()
                && ! $this->usesCustomScales();
            $isWeightToleranceChecklist = $this->usesWeightToleranceMeasurement($checklist);
            $requiresManualStandardWeight = $isWeightToleranceChecklist
                && $this->systemStandardWeightForChecklist($checklist) === null;
            $selectedOption = $checklist->input_type === 'select'
                ? $this->selectedResponseOption($checklist)
                : null;
            $selectedScaleOption = $this->usesCustomScales()
                ? $this->selectedScaleOption($checklist)
                : null;
            if ($this->usesCustomScales()) {
                $scaleValues = collect($this->scaleOptionsForChecklist($checklist))
                    ->pluck('value')
                    ->map(fn (mixed $value): string => (string) $value)
                    ->all();
                if ($isWeightToleranceChecklist) {
                    $scaleValues[] = '0';
                }
                $requiresScale = $checklist->is_required || $isWeightToleranceChecklist;
                $rules["scaleValues.{$key}"] = $requiresScale
                    ? ['required', 'integer', Rule::in($scaleValues)]
                    : ['nullable', 'integer', Rule::in($scaleValues)];
                $messages["scaleValues.{$key}.required"] = $isWeightToleranceChecklist
                    ? ($this->standardWeightForChecklist($checklist) === null
                        ? 'Berat standar wajib diisi.'
                        : (blank($this->checklistValues[$key] ?? null)
                            ? 'Berat aktual wajib diisi.'
                            : 'Selisih berat tidak termasuk rentang toleransi master.'))
                    : "{$checklist->checklist_name} wajib dipilih.";
                $messages["scaleValues.{$key}.in"] = "Skala {$checklist->checklist_name} tidak valid.";
            }
            $rules[$noteField] = ['nullable', 'string', 'max:1000'];

            if ($isWeightToleranceChecklist) {
                $standardField = "standardWeightValues.{$key}";
                $rules[$standardField] = $requiresManualStandardWeight
                    ? ['required', 'numeric', 'gt:0', 'max:999999999.999', 'decimal:0,3']
                    : ['nullable', 'numeric', 'gt:0', 'max:999999999.999', 'decimal:0,3'];
                $messages["{$standardField}.required"] = 'Berat standar wajib diisi.';
                $messages["{$standardField}.numeric"] = 'Berat standar harus berupa angka.';
                $messages["{$standardField}.gt"] = 'Berat standar harus lebih besar dari nol.';
                $messages["{$standardField}.decimal"] = 'Berat standar maksimal menggunakan tiga angka desimal.';

                if (($this->checklistValues[$key] ?? null) === '') {
                    $this->checklistValues[$key] = null;
                }

                $rules[$field] = ['required', 'numeric', 'gt:0', 'max:999999999.999', 'decimal:0,3'];
                $messages["{$field}.required"] = 'Berat aktual wajib diisi.';
                $messages["{$field}.numeric"] = 'Berat aktual harus berupa angka.';
                $messages["{$field}.gt"] = 'Berat aktual harus lebih besar dari nol.';
                $messages["{$field}.decimal"] = 'Berat aktual maksimal menggunakan tiga angka desimal.';

                continue;
            }

            if ($isWeightChecklist) {
                if (($this->checklistValues[$key] ?? null) === '') {
                    $this->checklistValues[$key] = null;
                }

                $conditionField = "weightConditions.{$key}";
                $rules[$conditionField] = ['required', 'in:matching,not_matching'];
                $messages["{$conditionField}.required"] = 'Pilih kondisi berat emas.';
                $messages["{$conditionField}.in"] = 'Kondisi berat emas tidak valid.';
                $rules[$field] = ['required', 'numeric', 'gt:0', 'max:999999999.999', 'decimal:0,3'];
                $messages["{$field}.required"] = 'Berat QC wajib diisi untuk membandingkan dengan berat QR.';
                $messages["{$field}.numeric"] = 'Berat emas harus berupa angka.';
                $messages["{$field}.gt"] = 'Berat emas harus lebih besar dari nol.';
                $messages["{$field}.decimal"] = 'Berat emas maksimal menggunakan tiga angka desimal.';

                continue;
            }

            if ($checklist->isGoldWeightChecklist() && $this->usesCustomScales()) {
                continue;
            }

            if ($checklist->input_type === 'number') {
                if (($this->checklistValues[$key] ?? null) === '') {
                    $this->checklistValues[$key] = null;
                }

                $rules[$field] = $checklist->is_required
                    ? ['required', 'numeric', 'gt:0', 'max:999999999.999', 'decimal:0,3']
                    : ['nullable', 'numeric', 'gt:0', 'max:999999999.999', 'decimal:0,3'];
                $messages["{$field}.required"] = "{$checklist->checklist_name} wajib diisi.";
                $messages["{$field}.numeric"] = "{$checklist->checklist_name} harus berupa angka.";
                $messages["{$field}.gt"] = "{$checklist->checklist_name} harus lebih besar dari nol.";
                $messages["{$field}.decimal"] = "{$checklist->checklist_name} maksimal menggunakan tiga angka desimal.";

                continue;
            }

            if ($checklist->input_type === 'select') {
                if ($this->usesCustomScales()) {
                    continue;
                }

                $allowedOptions = collect($checklist->response_options ?? [])
                    ->pluck('label')
                    ->all();
                $rules[$field] = $checklist->is_required
                    ? ['required', 'string', Rule::in($allowedOptions)]
                    : ['nullable', 'string', Rule::in($allowedOptions)];
                $messages["{$field}.required"] = "{$checklist->checklist_name} wajib dipilih.";
                $messages["{$field}.in"] = "Pilihan {$checklist->checklist_name} tidak valid.";

                continue;
            }

            $rules[$field] = $isBullionProtect
                ? ['required', 'in:present,missing,damaged']
                : ($checklist->is_required ? ['required', 'boolean'] : ['nullable', 'boolean']);
        }

        try {
            $validated = $this->validate($rules, $messages);
        } catch (ValidationException $exception) {
            if ($decision !== null) {
                throw $exception;
            }

            foreach ($exception->errors() as $field => $messages) {
                foreach ($messages as $message) {
                    $this->addError($field, $message);
                }
            }

            return null;
        }

        $weightErrors = [];
        foreach ($checklists as $checklist) {
            if (
                $this->usesWeightToleranceMeasurement($checklist)
                && $this->actualWeightExceedsStandardForChecklist(
                    $checklist,
                    $this->checklistValues[$checklist->getKey()] ?? null,
                )
            ) {
                $weightErrors["checklistValues.{$checklist->getKey()}"] =
                    'Berat aktual tidak boleh melebihi berat standar.';
            }
        }

        if ($weightErrors !== []) {
            if ($decision !== null) {
                throw ValidationException::withMessages($weightErrors);
            }

            foreach ($weightErrors as $field => $message) {
                $this->addError($field, $message);
            }

            return null;
        }

        $checklistValues = $validated['checklistValues'];
        $recommendationScore = $this->recommendationScore();
        if ($this->usesCustomScales() && ! $this->hasCompleteWeightConfiguration()) {
            $message = 'Bobot item QC aktif harus berjumlah tepat 100% sebelum hasil dapat disimpan.';

            if ($decision !== null) {
                throw ValidationException::withMessages(['checklistValues' => $message]);
            }

            $this->addError('checklistValues', $message);

            return null;
        }

        if ($decision === null) {
            $recommendation = $this->recommendationForScore($recommendationScore);

            return [
                'recommendationScore' => $recommendationScore,
                'recommendationLabel' => $recommendation?->labelForHistory(),
                'recommendationText' => $recommendation?->recommendation_text,
            ];
        }

        abort_unless(
            ($confirmedScore === null && $recommendationScore === null)
                || ($confirmedScore !== null
                    && $recommendationScore !== null
                    && (int) round($confirmedScore * 100) === (int) round($recommendationScore * 100)),
            409,
        );

        $recommendation = $this->recommendationForScore($recommendationScore);
        $isRejected = DB::transaction(function () use (
            $validated,
            $checklists,
            $checklistValues,
            $recommendationScore,
            $recommendation,
            $decision,
        ): bool {
            $transaction = BuybackTransaction::query()
                ->whereKey($this->transactionId)
                ->lockForUpdate()
                ->firstOrFail();

            abort_unless($transaction->transaction_status !== 'completed', 403);

            if ($this->creatingKilobarItem) {
                $target = $transaction->itemTypeTargets()
                    ->where('gold_type_id', $this->kilobarTypeId)
                    ->lockForUpdate()
                    ->firstOrFail();
                $kilobarCount = $transaction->items()
                    ->where('gold_type_id', $target->gold_type_id)
                    ->count();
                abort_unless($kilobarCount < $target->quantity, 409);

                if ($kilobarCount === 0) {
                    $target->inspection_checklists_snapshot = $checklists
                        ->map(fn (InspectionChecklist $checklist): array => $checklist->only([
                            'checklist_id',
                            'gold_type_id',
                            'checklist_name',
                            'description',
                            'input_type',
                            'response_options',
                            'scale_options',
                            'weight_tolerance_options',
                            'is_required',
                            'weight_percentage',
                            'display_order',
                            'status',
                        ]))
                        ->all();
                    $target->save();
                }

                $item = $transaction->items()->create([
                    'gold_type_id' => $target->gold_type_id,
                    'identification_method' => 'manual',
                    'identification_code' => 'KILOBAR-'.$transaction->getKey().'-'.Str::uuid(),
                    'item_status' => 'pending',
                ]);
                $this->itemId = (int) $item->getKey();
            } else {
                $item = $transaction->items()
                    ->whereKey($this->itemId)
                    ->with('goldType')
                    ->lockForUpdate()
                    ->firstOrFail();
            }

            $item->loadMissing('goldType');

            $inspection = Inspection::query()->updateOrCreate(
                ['item_id' => $item->getKey()],
                [
                    'inspected_by' => auth()->id(),
                    'result_status' => 'approved',
                    'recommendation_score' => $recommendationScore,
                    'recommendation_id' => $recommendation?->getKey(),
                    'recommendation_text_snapshot' => $recommendation?->recommendation_text ?? '',
                    'recommendation_snapshot' => $recommendation === null ? null : [
                        'recommendation_id' => (int) $recommendation->getKey(),
                        'minimum_score' => (string) $recommendation->minimum_score,
                        'maximum_score' => (string) $recommendation->maximum_score,
                        'recommendation_label' => $recommendation->recommendation_label
                            ?: $recommendation->recommendation_text,
                        'recommendation_text' => $recommendation->recommendation_text,
                        'color' => $recommendation->color ?: 'gray',
                    ],
                    'qc_notes' => filled($validated['qcNotes'] ?? null)
                        ? trim($validated['qcNotes'])
                        : null,
                    'rejection_reason' => null,
                    'inspected_at' => now(),
                ],
            );

            foreach ($checklists as $checklist) {
                $value = $checklistValues[$checklist->getKey()] ?? null;
                $isCheckbox = $checklist->input_type === 'checkbox';
                $isWeightChecklist = $checklist->isGoldWeightChecklist();
                $isWeightToleranceChecklist = $this->usesWeightToleranceMeasurement($checklist);
                $selectedOption = $checklist->input_type === 'select'
                    ? $this->selectedResponseOption($checklist)
                    : null;
                $selectedScaleOption = $this->usesCustomScales()
                    ? $this->selectedScaleOption($checklist)
                    : null;
                $weightPercentage = $this->weightPercentageFor($checklist, $selectedOption);
                $itemScore = $selectedScaleOption === null || $weightPercentage === null
                    ? null
                    : $weightPercentage * (float) $selectedScaleOption['percentage'] / 100;
                $standardWeight = $isWeightToleranceChecklist
                    ? $this->standardWeightForChecklist($checklist)
                    : null;
                $weightDifference = $isWeightToleranceChecklist
                    ? $this->weightDifferenceForChecklist($checklist, $value)
                    : null;

                $inspection->details()->updateOrCreate(
                    ['checklist_id' => $checklist->getKey()],
                    [
                        'checklist_name_snapshot' => $checklist->checklist_name,
                        'weight_percentage_snapshot' => $weightPercentage,
                        'standard_weight_snapshot' => $standardWeight === null
                            ? null
                            : number_format($standardWeight, 3, '.', ''),
                        'weight_difference_snapshot' => $weightDifference === null
                            ? null
                            : number_format($weightDifference, 3, '.', ''),
                        'tolerance_minimum_snapshot' => $selectedScaleOption['minimum_difference'] ?? null,
                        'tolerance_maximum_snapshot' => $selectedScaleOption['maximum_difference'] ?? null,
                        'scale_options_snapshot' => $this->scaleOptionsForChecklist($checklist),
                        'scale_value_snapshot' => $selectedScaleOption['value'] ?? null,
                        'scale_percentage_snapshot' => $selectedScaleOption['percentage'] ?? null,
                        'score_snapshot' => $itemScore === null ? null : number_format($itemScore, 4, '.', ''),
                        'condition_description_snapshot' => $selectedScaleOption['description'] ?? null,
                        'result' => $selectedScaleOption !== null
                            ? $selectedScaleOption['result']
                            : ($checklist->input_type === 'select'
                            ? ($selectedOption['result'] ?? 'skipped')
                            : ($isCheckbox
                            ? ($this->isBullionProtectChecklist($checklist)
                                ? match ($value) {
                                    'present' => 'pass',
                                    'damaged' => 'damaged',
                                    default => 'fail',
                                }
                                : ((bool) $value ? 'pass' : ($checklist->is_required ? 'fail' : 'skipped')))
                            : ($isWeightChecklist
                                ? ($this->weightCondition((int) $checklist->getKey()) === 'not_matching'
                                    ? 'fail'
                                    : ($item->weight_snapshot === null ? 'measured' : 'pass'))
                                : ($value === null
                                ? 'skipped'
                                : 'measured')))),
                        'manual_value' => $isWeightToleranceChecklist
                            ? $value
                            : ($isCheckbox
                            || $checklist->input_type === 'select'
                            || ($isWeightChecklist && $selectedScaleOption !== null)
                            ? null
                            : $value),
                        'response_value' => $selectedScaleOption !== null
                            ? $selectedScaleOption['description']
                            : ($checklist->input_type === 'select' ? $value : null),
                        'notes' => $selectedScaleOption !== null
                            ? (filled($validated['checklistNotes'][$checklist->getKey()] ?? null)
                                ? trim($validated['checklistNotes'][$checklist->getKey()])
                                : null)
                            : ($checklist->input_type === 'select'
                            ? ($selectedOption !== null
                                && $selectedOption['result'] === 'fail'
                                && ($selectedOption['requires_note'] ?? false)
                                && filled($validated['checklistNotes'][$checklist->getKey()] ?? null)
                                    ? trim($validated['checklistNotes'][$checklist->getKey()])
                                    : null)
                            : ($this->isBullionProtectChecklist($checklist)
                            ? (in_array($value, ['missing', 'damaged'], true)
                                ? trim($validated['checklistNotes'][$checklist->getKey()])
                                : null)
                            : ($isWeightChecklist
                                ? ($this->weightCondition((int) $checklist->getKey()) === 'not_matching'
                                    ? trim($validated['checklistNotes'][$checklist->getKey()])
                                    : null)
                                : ($checklist->input_type !== 'number' && $isCheckbox && (bool) $value
                                    ? null
                                    : (filled($validated['checklistNotes'][$checklist->getKey()] ?? null)
                                        ? trim($validated['checklistNotes'][$checklist->getKey()])
                                        : null))))),
                    ],
                );
            }

            $failedDetails = $inspection->details()
                ->whereIn('checklist_id', $checklists->modelKeys())
                ->whereIn('result', ['fail', 'damaged'])
                ->get(['checklist_name_snapshot', 'notes']);
            $rejectionReason = $failedDetails
                ->map(fn (InspectionDetail $detail): string => filled($detail->notes)
                    ? "{$detail->checklist_name_snapshot}: {$detail->notes}"
                    : $detail->checklist_name_snapshot)
                ->implode('; ');
            $isRejected = $decision === 'rejected';

            $inspection->update([
                'result_status' => $decision,
                'rejection_reason' => $isRejected && $rejectionReason !== '' ? $rejectionReason : null,
            ]);
            $item->update(['item_status' => $decision]);

            if (mb_strtolower(trim($item->goldTypeNameForHistory() ?? '')) === 'kilobar') {
                $manualEmaCode = trim((string) ($validated['manualEmaCode'] ?? ''));
                $item->update([
                    'ema_code_snapshot' => $manualEmaCode !== '' ? 'EMA-'.$manualEmaCode : null,
                    'ema_code_mismatch' => $validated['emaCodeMismatch'],
                    'ema_code_mismatch_reason' => $validated['emaCodeMismatch']
                        ? trim($validated['emaCodeMismatchReason'])
                        : null,
                ]);
            }

            return $isRejected;
        });

        unset($this->inspection, $this->item, $this->transaction, $this->transactionItems);
        $this->creatingKilobarItem = false;
        $this->kilobarTypeId = null;
        $this->dispatch('close-modal', id: 'qc-inspection-modal');

        $this->dispatch(
            'sweet-alert',
            icon: $isRejected ? 'warning' : 'success',
            title: 'Keputusan petugas tersimpan',
            text: $isRejected
            ? 'Rekomendasi QC tersimpan. Barang ditandai ditolak sesuai keputusan petugas.'
            : 'Rekomendasi QC tersimpan. Barang ditandai lolos sesuai keputusan petugas.',
        );

        return null;
    }

    private function loadExistingInspection(): void
    {
        $this->checklistValues = $this->checklists
            ->mapWithKeys(fn (InspectionChecklist $checklist): array => [
                $checklist->getKey() => '',
            ])
            ->all();
        $this->standardWeightValues = $this->checklists
            ->mapWithKeys(fn (InspectionChecklist $checklist): array => [
                $checklist->getKey() => '',
            ])
            ->all();
        $this->scaleValues = $this->checklists
            ->mapWithKeys(fn (InspectionChecklist $checklist): array => [
                $checklist->getKey() => '',
            ])
            ->all();
        $this->checklistNotes = $this->checklists
            ->mapWithKeys(fn (InspectionChecklist $checklist): array => [
                $checklist->getKey() => '',
            ])
            ->all();
        $this->weightConditions = $this->checklists
            ->filter(fn (InspectionChecklist $checklist): bool => $checklist->isGoldWeightChecklist())
            ->mapWithKeys(fn (InspectionChecklist $checklist): array => [
                $checklist->getKey() => 'matching',
            ])
            ->all();
        $emaCodeSnapshot = (string) ($this->item->ema_code_snapshot ?? '');
        $this->manualEmaCode = $this->itemIsKilobar
            && preg_match('/^EMA-(\d+)$/', $emaCodeSnapshot, $matches) === 1
            ? $matches[1]
            : '';
        $this->emaCodeMismatch = $this->itemIsKilobar && (bool) $this->item->ema_code_mismatch;
        $this->emaCodeMismatchReason = $this->emaCodeMismatch
            ? (string) ($this->item->ema_code_mismatch_reason ?? '')
            : '';

        $inspection = $this->inspection;

        if (! $inspection) {
            $this->qcNotes = '';

            return;
        }

        $this->qcNotes = (string) ($inspection->qc_notes ?? '');
        $detailsById = $inspection->details->keyBy('checklist_id');

        foreach ($this->checklists as $checklist) {
            $detail = $detailsById->get($checklist->getKey());
            $isWeightChecklist = $checklist->isGoldWeightChecklist();

            if (
                $checklist->hasWeightToleranceOptions()
                && $this->systemStandardWeightForChecklist($checklist) === null
                && is_numeric($detail?->standard_weight_snapshot)
            ) {
                $this->standardWeightValues[$checklist->getKey()] = rtrim(
                    rtrim(number_format((float) $detail->standard_weight_snapshot, 3, '.', ''), '0'),
                    '.',
                );
            }

            $scaleOptions = $this->scaleOptionsForChecklist($checklist);
            $savedScaleValue = $detail?->scale_value_snapshot;
            if ($savedScaleValue === null && filled($detail?->response_value)) {
                $savedScaleValue = collect($scaleOptions)
                    ->first(fn (array $option): bool => $option['description'] === $detail->response_value)['value'] ?? null;
            }

            if ($this->usesWeightToleranceMeasurement($checklist)) {
                $manualValue = $detail?->manual_value;
                $this->checklistValues[$checklist->getKey()] = is_numeric($manualValue)
                    ? rtrim(rtrim(number_format((float) $manualValue, 3, '.', ''), '0'), '.')
                    : '';
                $matchedOption = $this->weightToleranceOptionForActual(
                    $checklist,
                    $this->checklistValues[$checklist->getKey()],
                );
                $this->scaleValues[$checklist->getKey()] = $matchedOption['value'] ?? '';
            } elseif ($checklist->input_type === 'select') {
                $this->scaleValues[$checklist->getKey()] = $savedScaleValue ?? '';
                $this->checklistValues[$checklist->getKey()] = (string) ($detail?->response_value ?? '');
            } elseif ($checklist->input_type === 'checkbox') {
                $this->scaleValues[$checklist->getKey()] = $savedScaleValue ?? '';
                $this->checklistValues[$checklist->getKey()] = $this->isBullionProtectChecklist($checklist)
                    ? match ($detail?->result) {
                        'pass' => 'present',
                        'fail' => 'missing',
                        'damaged' => 'damaged',
                        default => '',
                    }
                : ($detail === null ? '' : $detail->result === 'pass');
            } else {
                $this->scaleValues[$checklist->getKey()] = $savedScaleValue ?? '';
                $manualValue = $detail?->manual_value;
                $this->checklistValues[$checklist->getKey()] = $isWeightChecklist && is_numeric($manualValue)
                    ? rtrim(rtrim(number_format((float) $manualValue, 3, '.', ''), '0'), '.')
                    : (string) ($manualValue ?? '');

            }

            if ($isWeightChecklist) {
                $this->weightConditions[$checklist->getKey()] = match ($detail?->result) {
                    'pass', 'measured' => 'matching',
                    'fail' => 'not_matching',
                    default => '',
                };
            }

            $this->checklistNotes[$checklist->getKey()] = (
                $this->isBullionProtectChecklist($checklist)
                && ! in_array($this->checklistValues[$checklist->getKey()], ['missing', 'damaged'], true)
            ) || (
                $isWeightChecklist
                && $this->weightCondition((int) $checklist->getKey()) !== 'not_matching'
            )
                ? ''
                : (string) ($detail?->notes ?? '');
        }
    }

    private function loadEmptyInspection(): void
    {
        $this->checklistValues = $this->checklists
            ->mapWithKeys(fn (InspectionChecklist $checklist): array => [
                $checklist->getKey() => '',
            ])
            ->all();
        $this->standardWeightValues = $this->checklists
            ->mapWithKeys(fn (InspectionChecklist $checklist): array => [
                $checklist->getKey() => '',
            ])
            ->all();
        $this->scaleValues = $this->checklists
            ->mapWithKeys(fn (InspectionChecklist $checklist): array => [
                $checklist->getKey() => '',
            ])
            ->all();
        $this->checklistNotes = $this->checklists
            ->mapWithKeys(fn (InspectionChecklist $checklist): array => [
                $checklist->getKey() => '',
            ])
            ->all();
        $this->weightConditions = $this->checklists
            ->filter(fn (InspectionChecklist $checklist): bool => $checklist->isGoldWeightChecklist())
            ->mapWithKeys(fn (InspectionChecklist $checklist): array => [
                $checklist->getKey() => 'matching',
            ])
            ->all();
        $this->manualEmaCode = '';
        $this->emaCodeMismatch = false;
        $this->emaCodeMismatchReason = '';
        $this->qcNotes = '';
        $this->showScaleDetails = true;
        $this->activeScaleChecklistId = $this->checklists->first()?->getKey();
    }

    private function isBullionProtectChecklist(InspectionChecklist $checklist): bool
    {
        return $checklist->input_type === 'checkbox'
            && mb_strtolower(trim($checklist->checklist_name)) === 'bullionprotect';
    }

    private function weightPercentageFor(InspectionChecklist $checklist, ?array $option = null): ?float
    {
        return $this->scoringWeightsByChecklist()[$checklist->getKey()] ?? null;
    }

    private function usesCustomScales(): bool
    {
        return $this->checklists->isNotEmpty();
    }

    public function usesCustomScalesForUi(): bool
    {
        return $this->usesCustomScales();
    }

    private function synchronizeChecklistFromScale(InspectionChecklist $checklist): void
    {
        $key = (int) $checklist->getKey();

        if ($this->usesWeightToleranceMeasurement($checklist)) {
            $option = $this->weightToleranceOptionForActual(
                $checklist,
                $this->checklistValues[$key] ?? null,
            );
            $this->scaleValues[$key] = $option['value'] ?? '';

            return;
        }

        $option = $this->selectedScaleOption($checklist);

        if ($checklist->input_type === 'select') {
            $this->checklistValues[$key] = $option['description'] ?? '';
        } elseif (
            $checklist->input_type === 'number'
            && mb_strtolower(trim($checklist->checklist_name)) === 'berat emas'
        ) {
            $this->weightConditions[$key] = match ($option['result'] ?? null) {
                'pass' => 'matching',
                'fail' => 'not_matching',
                default => '',
            };
        } elseif ($checklist->input_type === 'checkbox') {
            $this->checklistValues[$key] = match ($option['result'] ?? null) {
                'pass' => $this->isBullionProtectChecklist($checklist) ? 'present' : true,
                'fail' => $this->isBullionProtectChecklist($checklist) ? 'missing' : false,
                default => '',
            };
        }
    }

    private function recommendationForScore(?float $score): ?InspectionRecommendation
    {
        if ($score === null) {
            return null;
        }

        $recommendations = $this->transaction->inspectionRecommendationsForHistory();

        if ($recommendations !== null) {
            return $recommendations
                ->first(fn (InspectionRecommendation $recommendation): bool => (float) $recommendation->minimum_score <= $score
                    && (float) $recommendation->maximum_score >= $score);
        }

        return InspectionRecommendation::query()
            ->where('is_active', true)
            ->where('minimum_score', '<=', $score)
            ->where('maximum_score', '>=', $score)
            ->orderBy('recommendation_id')
            ->first();
    }

    private function emaCodeWeightPercentage(): ?float
    {
        $goldTypeId = $this->creatingKilobarItem
            ? $this->kilobarTypeId
            : $this->item->gold_type_id;

        if ($goldTypeId === null) {
            return null;
        }

        $checklist = $this->checklistsForGoldType($goldTypeId)
            ->first(fn (InspectionChecklist $checklist): bool => mb_strtolower(trim($checklist->checklist_name)) === 'kode ema');

        return $checklist === null
            ? null
            : ($this->scoringWeightsByChecklist()[$checklist->getKey()] ?? null);
    }

    /**
     * @return array<int, float>
     */
    private function scoringWeightsByChecklist(): array
    {
        $goldTypeId = $this->creatingKilobarItem
            ? $this->kilobarTypeId
            : $this->item->gold_type_id;
        $checklists = $this->checklistsForGoldType($goldTypeId);
        $weights = [];
        $legacyWeights = [];
        $configuredHundredths = 0;

        foreach ($checklists as $checklist) {
            if (is_numeric($checklist->weight_percentage)) {
                $weight = max(0, (float) $checklist->weight_percentage);
                $weights[$checklist->getKey()] = $weight;
                $configuredHundredths += (int) round($weight * 100);

                continue;
            }

            if (
                $checklist->hasWeightToleranceOptions()
                || (is_array($checklist->scale_options) && $checklist->scale_options !== [])
            ) {
                $legacyWeight = $checklist->hasWeightToleranceOptions()
                    ? $this->legacyScoringWeight($checklist)
                    : 1.0;
                $legacyWeights[$checklist->getKey()] = $legacyWeight > 0 ? $legacyWeight : 1.0;

                continue;
            }

            $legacyWeights[$checklist->getKey()] = $this->legacyScoringWeight($checklist);
        }

        if ($configuredHundredths > 10000) {
            return [];
        }

        $legacyTotal = array_sum($legacyWeights);
        $remainingHundredths = 10000 - $configuredHundredths;

        if ($legacyTotal <= 0 && $configuredHundredths === 0) {
            $legacyWeights = array_fill_keys(array_keys($legacyWeights), 1.0);
            $legacyTotal = array_sum($legacyWeights);
        }

        if ($legacyTotal <= 0 || $remainingHundredths <= 0) {
            return array_filter($weights, fn (float $weight): bool => $weight > 0);
        }

        $allocatedHundredths = 0;
        $legacyEntries = array_filter($legacyWeights, fn (float $weight): bool => $weight > 0);
        $lastChecklistId = array_key_last($legacyEntries);

        foreach ($legacyEntries as $checklistId => $legacyWeight) {
            $allocated = $checklistId === $lastChecklistId
                ? $remainingHundredths - $allocatedHundredths
                : (int) round($remainingHundredths * $legacyWeight / $legacyTotal);
            $weights[$checklistId] = $allocated / 100;
            $allocatedHundredths += $allocated;
        }

        return array_filter($weights, fn (float $weight): bool => $weight > 0);
    }

    private function legacyScoringWeight(InspectionChecklist $checklist): float
    {
        $responseOptions = $checklist->response_options ?? [];

        if ($checklist->input_type === 'select' && $responseOptions !== []) {
            $passingWeights = collect($responseOptions)
                ->filter(fn (array $option): bool => ($option['result'] ?? null) === 'pass')
                ->pluck('weight_percentage')
                ->filter(fn (mixed $weight): bool => is_numeric($weight));
            $optionWeights = $passingWeights->isNotEmpty()
                ? $passingWeights
                : collect($responseOptions)
                    ->pluck('weight_percentage')
                    ->filter(fn (mixed $weight): bool => is_numeric($weight));

            return max(0, (float) ($optionWeights->max() ?? 0));
        }

        return is_numeric($checklist->weight_percentage)
            ? max(0, (float) $checklist->weight_percentage)
            : 0.0;
    }

    /**
     * @param  list<array{value: int, percentage: float, description: string, result: string, requires_note: bool, note_label: ?string}>  $options
     * @return array{value: int, percentage: float, description: string, result: string, requires_note: bool, note_label: ?string}|null
     */
    private function scaleOptionForChecklistValue(InspectionChecklist $checklist, mixed $value, array $options): ?array
    {
        if ($this->isBullionProtectChecklist($checklist)) {
            $needle = match ($value) {
                'present' => 'baik',
                'damaged' => 'rusak',
                'missing' => 'tidak ada',
                default => null,
            };

            return $needle === null
                ? null
                : collect($options)->first(fn (array $option): bool => str_contains(
                    mb_strtolower($option['description']),
                    $needle,
                ));
        }

        $result = in_array($value, [true, 1, '1'], true) ? 'pass' : 'fail';

        return collect($options)->first(fn (array $option): bool => $option['result'] === $result);
    }

    /**
     * @return Collection<int, InspectionChecklist>
     */
    private function checklistsForGoldType(?int $goldTypeId): Collection
    {
        if ($goldTypeId === null) {
            return new Collection;
        }

        if (
            $this->creatingKilobarItem
            && ! $this->transaction->items()->where('gold_type_id', $goldTypeId)->exists()
        ) {
            return GoldType::query()
                ->findOrFail($goldTypeId)
                ->inspectionChecklists()
                ->where('status', 'active')
                ->orderBy('sort_order')
                ->orderBy('display_order')
                ->orderBy('checklist_id')
                ->get([
                    'checklist_id',
                    'gold_type_id',
                    'checklist_name',
                    'description',
                    'input_type',
                    'response_options',
                    'scale_options',
                    'weight_tolerance_options',
                    'is_required',
                    'weight_percentage',
                    'display_order',
                    'sort_order',
                    'status',
                ]);
        }

        $target = $this->transaction->itemTypeTargets()
            ->where('gold_type_id', $goldTypeId)
            ->first();
        $snapshots = $target?->inspectionChecklistsForHistory();

        if ($snapshots !== null) {
            return $snapshots
                ->where('status', 'active')
                ->sortBy(fn (InspectionChecklist $checklist): int => (int) (
                    $checklist->sort_order ?? $checklist->display_order
                ))
                ->values();
        }

        return GoldType::query()
            ->findOrFail($goldTypeId)
            ->inspectionChecklists()
            ->where('status', 'active')
            ->orderBy('sort_order')
            ->orderBy('display_order')
            ->orderBy('checklist_id')
            ->get();
    }

    /**
     * @return array{label: string, result: string, weight_percentage?: string|float|int|null, requires_note?: bool, note_label?: string|null}|null
     */
    private function selectedResponseOption(InspectionChecklist $checklist): ?array
    {
        $selectedValue = $this->checklistValues[$checklist->getKey()] ?? null;

        foreach ($checklist->response_options ?? [] as $option) {
            if (($option['label'] ?? null) === $selectedValue) {
                return $option;
            }
        }

        return null;
    }
}
