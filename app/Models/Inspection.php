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
        ];
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(BuybackItem::class, 'item_id', 'item_id');
    }

    public function inspector(): BelongsTo
    {
        return $this->belongsTo(User::class, 'inspected_by', 'user_id');
    }

    public function recommendation(): BelongsTo
    {
        return $this->belongsTo(InspectionRecommendation::class, 'recommendation_id', 'recommendation_id');
    }

    public function details(): HasMany
    {
        return $this->hasMany(InspectionDetail::class, 'inspection_id', 'inspection_id');
    }
}
