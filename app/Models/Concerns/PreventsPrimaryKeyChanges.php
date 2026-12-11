<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

trait PreventsPrimaryKeyChanges
{
    protected static function bootPreventsPrimaryKeyChanges(): void
    {
        static::updating(function (Model $model): void {
            $keyName = $model->getKeyName();

            if ($model->isDirty($keyName)) {
                throw ValidationException::withMessages([
                    $keyName => 'ID data master tidak boleh diubah.',
                ]);
            }
        });
    }
}
