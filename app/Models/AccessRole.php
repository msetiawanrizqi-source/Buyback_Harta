<?php

namespace App\Models;

use Spatie\Permission\Models\Role as SpatieRole;

class AccessRole extends SpatieRole
{
    protected $fillable = [
        'name',
        'guard_name',
        'description',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'status' => 'string',
        ];
    }
}
