<?php

namespace App\Models;

use App\Models\Concerns\PreventsPrimaryKeyChanges;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Validation\ValidationException;

class ChannelDepartment extends Model
{
    use PreventsPrimaryKeyChanges;

    protected $table = 'channel_department';

    protected $fillable = [
        'channel_id',
        'department_id',
        'status',
    ];

    public function channel(): BelongsTo
    {
        return $this->belongsTo(Channel::class, 'channel_id', 'channel_id');
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class, 'department_id', 'department_id');
    }

    public function hasBuybackTransactions(): bool
    {
        return BuybackTransaction::query()
            ->where('channel_id', $this->channel_id)
            ->where('department_id', $this->department_id)
            ->exists();
    }

    protected static function booted(): void
    {
        static::deleting(function (self $mapping): void {
            if ($mapping->hasBuybackTransactions()) {
                throw ValidationException::withMessages([
                    'record' => 'Penugasan partner sudah digunakan pada transaksi buyback sehingga tidak dapat dihapus.',
                ]);
            }
        });
    }
}
