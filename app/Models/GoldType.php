<?php

namespace App\Models;

use App\Models\Concerns\PreventsPrimaryKeyChanges;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Validation\ValidationException;

class GoldType extends Model
{
    use PreventsPrimaryKeyChanges;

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

    public function buybackTransactions(): HasMany
    {
        return $this->hasMany(BuybackTransaction::class, 'gold_type_id', 'gold_type_id');
    }

    public function transactionTargets(): HasMany
    {
        return $this->hasMany(BuybackTransactionTypeTarget::class, 'gold_type_id', 'gold_type_id');
    }

    public function inspectionChecklists(): HasMany
    {
        return $this->hasMany(InspectionChecklist::class, 'gold_type_id', 'gold_type_id');
    }

    public function canBeDeleted(): bool
    {
        return ! $this->products()->exists()
            && ! $this->buybackItems()->exists()
            && ! $this->buybackTransactions()->exists()
            && ! $this->transactionTargets()->exists()
            && ! $this->inspectionChecklists()->exists();
    }

    protected static function booted(): void
    {
        static::deleting(function (self $goldType): void {
            if (! $goldType->canBeDeleted()) {
                throw ValidationException::withMessages([
                    'record' => 'Jenis emas sudah digunakan atau masih memiliki data terkait sehingga tidak dapat dihapus.',
                ]);
            }
        });
    }
}
