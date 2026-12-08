<?php

namespace App\Models;

use Spatie\Permission\Models\Permission as SpatiePermission;

class AccessPermission extends SpatiePermission
{
    protected $fillable = [
        'name',
        'guard_name',
        'display_name',
        'description',
    ];
}
    