<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Channel extends Model
{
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
}
