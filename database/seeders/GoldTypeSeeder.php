<?php

namespace Database\Seeders;

use App\Models\GoldType;
use Illuminate\Database\Seeder;

class GoldTypeSeeder extends Seeder
{
    public function run(): void
    {
        foreach ([
            'Minted' => [0.5, 100],
            'Micro Minted' => [0.1, 0.25],
            'Kilobar' => [125, 1000],
        ] as $typeName => [$minimumWeight, $maximumWeight]) {
            $normalizedName = mb_strtolower($typeName);
            $exists = GoldType::query()
                ->whereRaw('LOWER(type_name) = ?', [$normalizedName])
                ->exists();

            if (! $exists) {
                GoldType::query()->create([
                    'type_name' => $typeName,
                    'status' => 'active',
                    'minimum_weight' => $minimumWeight,
                    'maximum_weight' => $maximumWeight,
                ]);
            }
        }
    }
}
