<?php

namespace App\Filament\Pages;

use App\Models\InspectionRecommendation;
use Filament\Pages\Page;
use Illuminate\Database\Eloquent\Collection;

class InspectionRecommendationsPage extends Page
{
    protected static ?string $title = 'Rekomendasi QC';

    protected static ?string $slug = 'rekomendasi-qc';

    protected static ?string $navigationIcon = 'heroicon-o-chat-bubble-left-right';

    protected static ?string $navigationLabel = 'Rekomendasi QC';

    protected static ?string $navigationGroup = 'Data Master';

    protected static ?int $navigationSort = 5;

    protected static string $view = 'filament.pages.inspection-recommendations';

    public ?int $editingRecommendationId = null;

    public bool $formOpen = false;

    public string $minimumScore = '0';

    public string $maximumScore = '100';

    public string $recommendationText = '';

    public bool $isActive = true;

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
            ->orderBy('maximum_score')
            ->orderBy('recommendation_id')
            ->get();
    }

    public function startCreating(): void
    {
        $this->authorizeManagement();
        $this->resetForm();
        $this->formOpen = true;
    }

    public function editRecommendation(int $recommendationId): void
    {
        $this->authorizeManagement();

        $recommendation = InspectionRecommendation::query()->findOrFail($recommendationId);

        $this->resetValidation();
        $this->editingRecommendationId = (int) $recommendation->getKey();
        $this->minimumScore = rtrim(rtrim(number_format((float) $recommendation->minimum_score, 2, '.', ''), '0'), '.');
        $this->maximumScore = rtrim(rtrim(number_format((float) $recommendation->maximum_score, 2, '.', ''), '0'), '.');
        $this->recommendationText = $recommendation->recommendation_text;
        $this->isActive = $recommendation->is_active;
        $this->formOpen = true;
    }

    public function saveRecommendation(): void
    {
        $this->authorizeManagement();

        $validated = $this->validate([
            'minimumScore' => ['required', 'numeric', 'min:0', 'max:100', 'decimal:0,2'],
            'maximumScore' => ['required', 'numeric', 'gte:minimumScore', 'max:100', 'decimal:0,2'],
            'recommendationText' => ['required', 'string', 'max:1000'],
            'isActive' => ['required', 'boolean'],
        ], [
            'minimumScore.required' => 'Bobot minimum wajib diisi.',
            'minimumScore.numeric' => 'Bobot minimum harus berupa angka.',
            'minimumScore.min' => 'Bobot minimum tidak boleh kurang dari 0%.',
            'minimumScore.max' => 'Bobot minimum tidak boleh lebih dari 100%.',
            'minimumScore.decimal' => 'Bobot minimum maksimal menggunakan dua angka desimal.',
            'maximumScore.required' => 'Bobot maksimum wajib diisi.',
            'maximumScore.numeric' => 'Bobot maksimum harus berupa angka.',
            'maximumScore.gte' => 'Bobot minimum tidak boleh melebihi bobot maksimum.',
            'maximumScore.max' => 'Bobot maksimum tidak boleh lebih dari 100%.',
            'maximumScore.decimal' => 'Bobot maksimum maksimal menggunakan dua angka desimal.',
            'recommendationText.required' => 'Catatan rekomendasi wajib diisi.',
            'recommendationText.max' => 'Catatan rekomendasi maksimal 1000 karakter.',
        ]);

        $recommendation = $this->editingRecommendationId === null
            ? new InspectionRecommendation
            : InspectionRecommendation::query()->findOrFail($this->editingRecommendationId);

        $recommendation->fill([
            'minimum_score' => number_format((float) $validated['minimumScore'], 2, '.', ''),
            'maximum_score' => number_format((float) $validated['maximumScore'], 2, '.', ''),
            'recommendation_text' => trim($validated['recommendationText']),
            'is_active' => $validated['isActive'],
        ])->save();

        $this->dispatch(
            'sweet-alert',
            icon: 'success',
            title: $this->editingRecommendationId === null ? 'Rekomendasi ditambahkan' : 'Rekomendasi diperbarui',
            text: 'Aturan rekomendasi QC sudah disimpan.',
        );

        $this->resetForm();
    }

    public function deleteRecommendation(int $recommendationId): void
    {
        $this->authorizeManagement();
        InspectionRecommendation::query()->findOrFail($recommendationId)->delete();

        if ($this->editingRecommendationId === $recommendationId) {
            $this->resetForm();
        }

        $this->dispatch(
            'sweet-alert',
            icon: 'success',
            title: 'Rekomendasi dihapus',
            text: 'Aturan rekomendasi QC yang belum digunakan sudah dihapus.',
        );
    }

    public function cancelForm(): void
    {
        $this->resetForm();
    }

    private function authorizeManagement(): void
    {
        abort_unless(self::canAccess(), 403);
    }

    private function resetForm(): void
    {
        $this->resetValidation();
        $this->editingRecommendationId = null;
        $this->minimumScore = '0';
        $this->maximumScore = '100';
        $this->recommendationText = '';
        $this->isActive = true;
        $this->formOpen = false;
    }
}
