<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Printer extends Model
{
    protected $fillable = [
        'name',
        'connection_type',
        'ip_address',
        'port',
        'paper_width',
        'driver_type',
        'is_default',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'port' => 'integer',
            'is_default' => 'boolean',
        ];
    }
}
