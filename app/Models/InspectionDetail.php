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
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $detail): void {
            if (
                $detail->checklist_name_snapshot !== null
                && $detail->weight_percentage_snapshot !== null
            ) {
                return;
            }

            $checklist = InspectionChecklist::query()->find($detail->checklist_id);

            if ($checklist === null) {
                return;
            }

            $detail->checklist_name_snapshot ??= $checklist->checklist_name;
            $detail->weight_percentage_snapshot ??= $checklist->weight_percentage;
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
}
