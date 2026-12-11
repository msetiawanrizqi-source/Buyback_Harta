<?php

namespace App\Models;

use App\Models\Concerns\PreventsPrimaryKeyChanges;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Validation\ValidationException;

class Channel extends Model
{
    use PreventsPrimaryKeyChanges;

    protected $primaryKey = 'channel_id';

    protected $fillable = [
        'channel_name',
        'description',
        'status',
    ];

    public function buybackTransactions(): HasMany
    {
        return $this->hasMany(BuybackTransaction::class, 'channel_id', 'channel_id');
    }

    public function departments(): BelongsToMany
    {
        return $this->belongsToMany(Department::class, 'channel_department', 'channel_id', 'department_id')
            ->withPivot('status')
            ->withTimestamps();
    }

    public function departmentMappings(): HasMany
    {
        return $this->hasMany(ChannelDepartment::class, 'channel_id', 'channel_id');
    }

    public function canBeDeleted(): bool
    {
        return ! $this->buybackTransactions()->exists()
            && ! $this->departmentMappings()->exists();
    }

    protected static function booted(): void
    {
        static::deleting(function (self $channel): void {
            if (! $channel->canBeDeleted()) {
                throw ValidationException::withMessages([
                    'record' => 'Channel sudah digunakan pada transaksi atau penugasan partner sehingga tidak dapat dihapus.',
                ]);
            }
        });
    }
}
