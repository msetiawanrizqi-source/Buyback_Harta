<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Validation\ValidationException;

class Department extends Model
{
    protected $primaryKey = 'department_id';

    protected $fillable = [
        'department_name',
        'status',
    ];

    protected static function booted(): void
    {
        static::deleting(function (self $department): void {
            if (! $department->canBeDeleted()) {
                throw ValidationException::withMessages([
                    'record' => 'Departemen yang sudah digunakan tidak dapat dihapus.',
                ]);
            }
        });
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class, 'department_id', 'department_id');
    }

    public function buybackTransactions(): HasMany
    {
        return $this->hasMany(BuybackTransaction::class, 'department_id', 'department_id');
    }

    public function channels(): BelongsToMany
    {
        return $this->belongsToMany(Channel::class, 'channel_department', 'department_id', 'channel_id')
            ->withPivot('status')
            ->withTimestamps();
    }

    public function canBeDeleted(): bool
    {
        return ! $this->users()->exists()
            && ! $this->channels()->exists()
            && ! $this->buybackTransactions()->exists();
    }
}
