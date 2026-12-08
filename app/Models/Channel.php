<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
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
}
