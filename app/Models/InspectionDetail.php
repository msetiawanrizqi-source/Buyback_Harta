<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InspectionDetail extends Model
{
    protected $primaryKey = 'detail_id';

    protected $fillable = [
        'inspection_id',
        'checklist_id',
        'checklist_name_snapshot',
        'weight_percentage_snapshot',
        'standard_weight_snapshot',
        'weight_difference_snapshot',
        'tolerance_minimum_snapshot',
        'tolerance_maximum_snapshot',
        'scale_options_snapshot',
        'scale_value_snapshot',
        'scale_percentage_snapshot',
        'score_snapshot',
        'condition_description_snapshot',
        'result',
        'response_value',
        'manual_value',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'manual_value' => 'decimal:3',
            'weight_percentage_snapshot' => 'decimal:2',
            'standard_weight_snapshot' => 'decimal:3',
            'weight_difference_snapshot' => 'decimal:3',
            'tolerance_minimum_snapshot' => 'decimal:3',
            'tolerance_maximum_snapshot' => 'decimal:3',
            'scale_options_snapshot' => 'array',
            'scale_percentage_snapshot' => 'decimal:2',
            'score_snapshot' => 'decimal:4',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $detail): void {
            $checklist = InspectionChecklist::query()->find($detail->checklist_id);

            if ($checklist === null) {
                return;
            }

            $detail->checklist_name_snapshot ??= $checklist->checklist_name;
            $detail->weight_percentage_snapshot ??= $checklist->weight_percentage;
            $detail->scale_options_snapshot ??= $checklist->scaleOptionsForScoring();
        });
    }

    public function inspection(): BelongsTo
    {
        return $this->belongsTo(Inspection::class, 'inspection_id', 'inspection_id');
    }

    public function checklist(): BelongsTo
    {
        return $this->belongsTo(InspectionChecklist::class, 'checklist_id', 'checklist_id');
    }

    public function checklistNameForHistory(): ?string
    {
        return $this->checklist_name_snapshot ?? $this->checklist?->checklist_name;
    }

    public function weightPercentageForHistory(): ?string
    {
        return $this->weight_percentage_snapshot ?? $this->checklist?->weight_percentage;
    }

    public function conditionDescriptionForHistory(): ?string
    {
        return $this->condition_description_snapshot
            ?? $this->response_value
            ?? $this->checklist?->checklist_name;
    }
}
