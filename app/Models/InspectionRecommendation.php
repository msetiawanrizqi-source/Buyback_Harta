<?php

namespace App\Models;

use App\Models\Concerns\PreventsPrimaryKeyChanges;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Validation\ValidationException;

class InspectionRecommendation extends Model
{
    use PreventsPrimaryKeyChanges;

    protected $primaryKey = 'recommendation_id';

    protected $fillable = [
        'minimum_score',
        'maximum_score',
        'recommendation_label',
        'recommendation_text',
        'color',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'minimum_score' => 'decimal:2',
            'maximum_score' => 'decimal:2',
            'is_active' => 'boolean',
        ];
    }

    public function inspections(): HasMany
    {
        return $this->hasMany(Inspection::class, 'recommendation_id', 'recommendation_id');
    }

    public function canBeDeleted(): bool
    {
        return ! $this->inspections()->exists()
            && ! BuybackTransaction::query()
                ->whereNotNull('inspection_recommendations_snapshot')
                ->whereJsonContains('inspection_recommendations_snapshot', [
                    'recommendation_id' => (int) $this->getKey(),
                ])
                ->exists();
    }

    public function labelForHistory(): string
    {
        return $this->recommendation_label ?: $this->recommendation_text;
    }

    protected static function booted(): void
    {
        static::deleting(function (self $recommendation): void {
            if (! $recommendation->canBeDeleted()) {
                throw ValidationException::withMessages([
                    'record' => 'Rekomendasi QC sudah digunakan pada hasil pemeriksaan sehingga tidak dapat dihapus.',
                ]);
            }
        });
    }
}
