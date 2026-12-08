<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class BuybackItem extends Model
{
    protected $primaryKey = 'item_id';

    protected $hidden = [
        'purity_snapshot',
    ];

    protected $fillable = [
        'transaction_id',
        'gold_product_id',
        'gold_type_id',
        'identification_method',
        'identification_code',
        'qr_link_snapshot',
        'production_code_snapshot',
        'sku_snapshot',
        'ema_code_snapshot',
        'ema_code_mismatch',
        'ema_code_mismatch_reason',
        'weight_snapshot',
        'authenticity_snapshot',
        'item_status',
    ];

    public function transaction(): BelongsTo
    {
        return $this->belongsTo(BuybackTransaction::class, 'transaction_id', 'transaction_id');
    }

    public function goldProduct(): BelongsTo
    {
        return $this->belongsTo(GoldProduct::class, 'gold_product_id', 'gold_product_id');
    }

    public function goldType(): BelongsTo
    {
        return $this->belongsTo(GoldType::class, 'gold_type_id', 'gold_type_id');
    }

    public function inspection(): HasOne
    {
        return $this->hasOne(Inspection::class, 'item_id', 'item_id');
    }
}
