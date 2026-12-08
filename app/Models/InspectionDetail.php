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

    public function inspection(): BelongsTo
    {
        return $this->belongsTo(Inspection::class, 'inspection_id', 'inspection_id');
    }

    public function checklist(): BelongsTo
    {
        return $this->belongsTo(InspectionChecklist::class, 'checklist_id', 'checklist_id');
    }
}
