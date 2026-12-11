<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BuybackTransactionTypeTarget extends Model
{
    protected $primaryKey = 'target_id';

    protected $fillable = [
        'transaction_id',
        'gold_type_id',
        'quantity',
        'gold_type_name_snapshot',
        'minimum_weight_snapshot',
        'maximum_weight_snapshot',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $target): void {
            $goldType = GoldType::query()->findOrFail($target->gold_type_id);
            $target->gold_type_name_snapshot ??= $goldType->type_name;
            $target->minimum_weight_snapshot ??= $goldType->minimum_weight;
            $target->maximum_weight_snapshot ??= $goldType->maximum_weight;
        });
    }

    public function transaction(): BelongsTo
    {
        return $this->belongsTo(BuybackTransaction::class, 'transaction_id', 'transaction_id');
    }

    public function goldType(): BelongsTo
    {
        return $this->belongsTo(GoldType::class, 'gold_type_id', 'gold_type_id');
    }

    public function goldTypeNameForHistory(): ?string
    {
        return $this->gold_type_name_snapshot ?? $this->goldType?->type_name;
    }
}
