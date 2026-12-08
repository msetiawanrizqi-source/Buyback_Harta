<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class GoldType extends Model
{
    protected $primaryKey = 'gold_type_id';

    protected $fillable = [
        'type_name',
        'description',
        'status',
        'minimum_weight',
        'maximum_weight',
    ];

    public function products(): HasMany
    {
        return $this->hasMany(GoldProduct::class, 'gold_type_id', 'gold_type_id');
    }

    public function buybackItems(): HasMany
    {
        return $this->hasMany(BuybackItem::class, 'gold_type_id', 'gold_type_id');
    }

    public function inspectionChecklists(): HasMany
    {
        return $this->hasMany(InspectionChecklist::class, 'gold_type_id', 'gold_type_id');
    }
}
