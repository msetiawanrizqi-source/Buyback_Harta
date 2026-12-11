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
        'recommendation_text',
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
        return ! $this->inspections()->exists();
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
