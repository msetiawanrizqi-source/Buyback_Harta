<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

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
        'gold_type_name_snapshot',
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

    public function canBeDeleted(): bool
    {
        return ! $this->inspection()->exists();
    }

    public function goldTypeNameForHistory(): ?string
    {
        return $this->gold_type_name_snapshot ?? $this->goldType?->type_name;
    }

    public function goldTypeLabelForHistory(): ?string
    {
        $typeName = $this->goldTypeNameForHistory();
        $normalizedTypeName = mb_strtolower(trim($typeName ?? ''));

        if (
            $typeName !== null
            && ! in_array($normalizedTypeName, ['micro minted', 'minted', 'kilobar'], true)
        ) {
            return $typeName;
        }

        $weight = is_numeric($this->weight_snapshot) ? (float) $this->weight_snapshot : null;

        return BuybackTransaction::goldTypeLabel($typeName, $weight);
    }

    protected static function booted(): void
    {
        static::deleting(function (self $item): void {
            if (! $item->canBeDeleted()) {
                throw ValidationException::withMessages([
                    'record' => 'Barang yang sudah diperiksa tidak dapat dihapus.',
                ]);
            }
        });

        static::creating(function (self $item): void {
            if ($item->gold_product_id !== null) {
                $product = GoldProduct::query()->find($item->gold_product_id);

                if ($product !== null) {
                    $item->production_code_snapshot ??= $product->production_code;
                    $item->ema_code_snapshot ??= $product->ema_code;
                    $item->weight_snapshot ??= $product->weight;
                    $item->authenticity_snapshot ??= $product->authenticity_status;
                }
            }

            if ($item->gold_type_name_snapshot !== null) {
                return;
            }

            $targetName = DB::table('buyback_transaction_type_targets')
                ->where('transaction_id', $item->transaction_id)
                ->where('gold_type_id', $item->gold_type_id)
                ->value('gold_type_name_snapshot');

            $item->gold_type_name_snapshot = $targetName
                ?? GoldType::query()->whereKey($item->gold_type_id)->value('type_name');
        });
    }
}
