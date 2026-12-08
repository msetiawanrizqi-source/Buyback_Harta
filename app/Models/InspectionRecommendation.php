<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class InspectionRecommendation extends Model
{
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
}
