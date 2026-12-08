<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class GoldProduct extends Model
{
    protected $primaryKey = 'gold_product_id';

    protected $hidden = [
        'purity',
    ];

    protected $fillable = [
        'gold_type_id',
        'barcode_value',
        'production_code',
        'ema_code',
        'weight',
        'authenticity_status',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'weight' => 'decimal:3',
        ];
    }

    public function goldType(): BelongsTo
    {
        return $this->belongsTo(GoldType::class, 'gold_type_id', 'gold_type_id');
    }

    public function buybackItems(): HasMany
    {
        return $this->hasMany(BuybackItem::class, 'gold_product_id', 'gold_product_id');
    }
}
