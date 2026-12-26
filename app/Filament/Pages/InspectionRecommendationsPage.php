<?php

namespace App\Filament\Pages;

use App\Models\InspectionRecommendation;
use Filament\Pages\Page;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

class InspectionRecommendationsPage extends Page
{
    protected static ?string $title = 'Rekomendasi QC';

    protected static ?string $slug = 'rekomendasi-qc';

    protected static ?string $navigationIcon = 'heroicon-o-chat-bubble-left-right';

    protected static ?string $navigationLabel = 'Rekomendasi QC';

    protected static ?string $navigationGroup = 'Data Master';

    protected static ?int $navigationSort = 5;

    protected static string $view = 'filament.pages.inspection-recommendations';

    public bool $formOpen = false;

    /**
     * @var list<array{
     *     recommendation_id: int|null,
     *     minimum_score: string,
     *     maximum_score: string,
     *     recommendation_label: string,
     *     recommendation_text: string,
     *     color: string,
     *     is_active: bool
     * }>
     */
    public array $recommendationRules = [];

    /**
     * @var list<int>
     */
    public array $pendingDeletedRecommendationIds = [];

    public static function canAccess(): bool
    {
        return auth()->user()?->canManageInspectionRecommendations() ?? false;
    }

    /**
     * @return Collection<int, InspectionRecommendation>
     */
    public function recommendations(): Collection
    {
        return InspectionRecommendation::query()
            ->withCount('inspections')
            ->orderBy('minimum_score')
            ->orderBy('recommendation_id')
            ->get();
    }

    /**
     * @return array<string, string>
     */
    public function colorOptions(): array
    {
        return [
            'success' => 'Hijau',
            'warning' => 'Kuning',
            'danger' => 'Merah',
            'primary' => 'Biru',
        ];
    }

    public function startCreating(): void
    {
        $this->authorizeManagement();
        $this->loadRecommendationRules();
        $this->formOpen = true;
    }

    public function editRecommendation(int $recommendationId): void
    {
        $this->authorizeManagement();
        InspectionRecommendation::query()->findOrFail($recommendationId);
        $this->loadRecommendationRules();
        $this->formOpen = true;
    }

    public function addRecommendationRule(): void
    {
        $this->authorizeManagement();

        if (! $this->formOpen) {
            $this->startCreating();
        }

        $lastRule = end($this->recommendationRules);
        $minimumScore = $lastRule === false
            ? '0'
            : number_format(min(100, (float) $lastRule['maximum_score'] + 0.01), 2, '.', '');

        $this->recommendationRules[] = [
            'recommendation_id' => null,
            'minimum_score' => $minimumScore,
            'maximum_score' => '100',
            'recommendation_label' => '',
            'recommendation_text' => '',
            'color' => 'warning',
            'is_active' => false,
        ];
    }

    public function removeRecommendationRule(int $index): void
    {
        $this->authorizeManagement();
        abort_unless(array_key_exists($index, $this->recommendationRules), 404);

        $recommendationId = $this->recommendationRules[$index]['recommendation_id'];

        if ($recommendationId !== null) {
            $recommendation = InspectionRecommendation::query()->findOrFail($recommendationId);
            abort_unless($recommendation->canBeDeleted(), 422);
            $this->pendingDeletedRecommendationIds[] = (int) $recommendation->getKey();
        }

        unset($this->recommendationRules[$index]);
        $this->recommendationRules = array_values($this->recommendationRules);
    }

    public function saveRecommendation(): void
    {
        $this->authorizeManagement();
        $this->resetValidation();

        $validated = $this->validate([
            'recommendationRules' => ['required', 'array', 'min:1'],
            'recommendationRules.*.recommendation_id' => ['nullable', 'integer', 'distinct'],
            'recommendationRules.*.minimum_score' => ['required', 'numeric', 'min:0', 'max:100', 'decimal:0,2'],
            'recommendationRules.*.maximum_score' => ['required', 'numeric', 'max:100', 'decimal:0,2'],
            'recommendationRules.*.recommendation_label' => ['required', 'string', 'max:100', 'distinct:ignore_case'],
            'recommendationRules.*.recommendation_text' => ['required', 'string', 'max:1000'],
            'recommendationRules.*.color' => ['required', 'in:success,warning,danger,primary'],
            'recommendationRules.*.is_active' => ['required', 'boolean'],
        ], [
            'recommendationRules.*.minimum_score.required' => 'Skor minimum wajib diisi.',
            'recommendationRules.*.maximum_score.required' => 'Skor maksimum wajib diisi.',
            'recommendationRules.*.maximum_score.gte' => 'Skor maksimum harus sama atau lebih besar dari skor minimum.',
            'recommendationRules.*.recommendation_label.required' => 'Label rekomendasi wajib diisi.',
            'recommendationRules.*.recommendation_text.required' => 'Catatan rekomendasi wajib diisi.',
        ]);

        if (! $this->activeRangesAreComplete($validated['recommendationRules'])) {
            $this->addError(
                'recommendationRules',
                'Rentang aktif harus menutup skor 0–100 tanpa tumpang-tindih atau celah.',
            );

            return;
        }

        $existingIds = InspectionRecommendation::query()
            ->pluck('recommendation_id')
            ->map(fn (mixed $id): int => (int) $id);
        $submittedIds = collect($validated['recommendationRules'])
            ->pluck('recommendation_id')
            ->filter()
            ->map(fn (mixed $id): int => (int) $id);
        $pendingDeletedIds = collect($this->pendingDeletedRecommendationIds)
            ->map(fn (mixed $id): int => (int) $id)
            ->unique()
            ->values();

        if ($existingIds->diff($submittedIds)->diff($pendingDeletedIds)->isNotEmpty()) {
            $this->addError('recommendationRules', 'Muat ulang aturan sebelum menyimpan perubahan.');

            return;
        }

        DB::transaction(function () use ($validated, $pendingDeletedIds): void {
            foreach ($validated['recommendationRules'] as $rule) {
                $recommendation = $rule['recommendation_id'] === null
                    ? new InspectionRecommendation
                    : InspectionRecommendation::query()->findOrFail($rule['recommendation_id']);

                $recommendation->fill([
                    'minimum_score' => number_format((float) $rule['minimum_score'], 2, '.', ''),
                    'maximum_score' => number_format((float) $rule['maximum_score'], 2, '.', ''),
                    'recommendation_label' => trim($rule['recommendation_label']),
                    'recommendation_text' => trim($rule['recommendation_text']),
                    'color' => $rule['color'],
                    'is_active' => (bool) $rule['is_active'],
                ])->save();
            }

            foreach ($pendingDeletedIds as $recommendationId) {
                $recommendation = InspectionRecommendation::query()->findOrFail($recommendationId);
                abort_unless($recommendation->canBeDeleted(), 422);
                $recommendation->delete();
            }
        });

        $this->dispatch(
            'sweet-alert',
            icon: 'success',
            title: 'Rekomendasi QC disimpan',
            text: 'Label, rentang, warna, dan catatan berlaku untuk transaksi baru.',
        );

        $this->resetForm();
    }

    public function deleteRecommendation(int $recommendationId): void
    {
        $this->authorizeManagement();
        InspectionRecommendation::query()->findOrFail($recommendationId)->delete();

        $this->dispatch(
            'sweet-alert',
            icon: 'success',
            title: 'Rekomendasi dihapus',
            text: 'Aturan QC yang belum digunakan sudah dihapus.',
        );
    }

    public function cancelForm(): void
    {
        $this->resetForm();
    }

    /**
     * @param  list<array<string, mixed>>  $rules
     */
    private function activeRangesAreComplete(array $rules): bool
    {
        foreach ($rules as $rule) {
            if ((float) $rule['maximum_score'] < (float) $rule['minimum_score']) {
                return false;
            }
        }

        $activeRules = collect($rules)
            ->filter(fn (array $rule): bool => (bool) ($rule['is_active'] ?? false))
            ->sortBy(fn (array $rule): float => (float) $rule['minimum_score'])
            ->values();

        if ($activeRules->isEmpty()) {
            return false;
        }

        $expectedMinimum = 0;

        foreach ($activeRules as $rule) {
            $minimum = (int) round((float) $rule['minimum_score'] * 100);
            $maximum = (int) round((float) $rule['maximum_score'] * 100);

            if ($minimum !== $expectedMinimum || $maximum < $minimum) {
                return false;
            }

            $expectedMinimum = $maximum + 1;
        }

        return $expectedMinimum === 10001;
    }

    private function authorizeManagement(): void
    {
        abort_unless(self::canAccess(), 403);
    }

    private function loadRecommendationRules(): void
    {
        $this->resetValidation();
        $this->pendingDeletedRecommendationIds = [];
        $this->recommendationRules = $this->recommendations()
            ->map(fn (InspectionRecommendation $recommendation): array => [
                'recommendation_id' => (int) $recommendation->getKey(),
                'minimum_score' => number_format((float) $recommendation->minimum_score, 2, '.', ''),
                'maximum_score' => number_format((float) $recommendation->maximum_score, 2, '.', ''),
                'recommendation_label' => $recommendation->recommendation_label ?: $recommendation->recommendation_text,
                'recommendation_text' => $recommendation->recommendation_text,
                'color' => $recommendation->color && $recommendation->color !== 'gray'
                    ? $recommendation->color
                    : 'warning',
                'is_active' => (bool) $recommendation->is_active,
            ])
            ->all();

        if ($this->recommendationRules === []) {
            $this->recommendationRules = [[
                'recommendation_id' => null,
                'minimum_score' => '0',
                'maximum_score' => '100',
                'recommendation_label' => '',
                'recommendation_text' => '',
                'color' => 'warning',
                'is_active' => true,
            ]];
        }
    }

    private function resetForm(): void
    {
        $this->resetValidation();
        $this->recommendationRules = [];
        $this->pendingDeletedRecommendationIds = [];
        $this->formOpen = false;
    }
}
