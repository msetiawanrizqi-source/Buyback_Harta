<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Inspection extends Model
{
    protected $primaryKey = 'inspection_id';

    protected $fillable = [
        'item_id',
        'inspected_by',
        'result_status',
        'recommendation_score',
        'recommendation_id',
        'recommendation_text_snapshot',
        'recommendation_snapshot',
        'qc_notes',
        'inspector_name_snapshot',
        'inspector_department_name_snapshot',
        'rejection_reason',
        'inspected_at',
        'evidence_files',
    ];

    protected function casts(): array
    {
        return [
            'inspected_at' => 'datetime',
            'evidence_files' => 'array',
            'recommendation_score' => 'decimal:2',
            'recommendation_snapshot' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $inspection): void {
            if ($inspection->recommendation_text_snapshot !== null) {
                return;
            }

            $inspection->recommendation_text_snapshot = $inspection->recommendation_id === null
                ? ''
                : (InspectionRecommendation::query()
                    ->whereKey($inspection->recommendation_id)
                    ->value('recommendation_text') ?? '');
        });

        static::saving(function (self $inspection): void {
            if (
                ! $inspection->isDirty(['inspected_by', 'inspected_at'])
                && $inspection->inspector_name_snapshot !== null
                && $inspection->inspector_department_name_snapshot !== null
            ) {
                return;
            }

            $inspector = User::query()
                ->with('department')
                ->find($inspection->inspected_by);

            if ($inspector === null) {
                return;
            }

            $inspection->inspector_name_snapshot = $inspector->full_name;
            $inspection->inspector_department_name_snapshot = $inspector->department?->department_name;
        });
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(BuybackItem::class, 'item_id', 'item_id');
    }

    public function inspector(): BelongsTo
    {
        return $this->belongsTo(User::class, 'inspected_by', 'user_id');
    }

    public function inspectorNameForHistory(): ?string
    {
        return $this->inspector_name_snapshot ?? $this->inspector?->full_name;
    }

    public function inspectorDepartmentNameForHistory(): ?string
    {
        return $this->inspector_department_name_snapshot
            ?? $this->inspector?->department?->department_name;
    }

    public function recommendation(): BelongsTo
    {
        return $this->belongsTo(InspectionRecommendation::class, 'recommendation_id', 'recommendation_id');
    }

    public function recommendationLabelForHistory(): ?string
    {
        $snapshotLabel = $this->recommendation_snapshot['recommendation_label'] ?? null;

        if (filled($snapshotLabel)) {
            return $snapshotLabel;
        }

        if (filled($this->recommendation_text_snapshot)) {
            return $this->recommendation_text_snapshot;
        }

        return $this->recommendation?->labelForHistory();
    }

    public function recommendationNoteForHistory(): ?string
    {
        $snapshotText = $this->recommendation_snapshot['recommendation_text'] ?? null;

        if (filled($snapshotText)) {
            return $snapshotText;
        }

        if (filled($this->recommendation_text_snapshot)) {
            return $this->recommendation_text_snapshot;
        }

        return $this->recommendation?->recommendation_text;
    }

    public function recommendationColorForHistory(): string
    {
        return $this->recommendation_snapshot['color'] ?? $this->recommendation?->color ?? 'gray';
    }

    public function details(): HasMany
    {
        return $this->hasMany(InspectionDetail::class, 'inspection_id', 'inspection_id');
    }
}
