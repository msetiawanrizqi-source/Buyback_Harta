<?php

namespace App\Models;

use Illuminate\Validation\ValidationException;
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

    public function delete(): ?bool
    {
        if (! $this->canBeDeleted()) {
            throw ValidationException::withMessages([
                'record' => 'Role yang sudah digunakan tidak dapat dihapus.',
            ]);
        }

        return parent::delete();
    }

    public function canBeDeleted(): bool
    {
        return $this->name !== 'Administrator'
            && ! $this->users()->exists();
    }
}
