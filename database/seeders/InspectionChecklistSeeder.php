<?php

namespace Database\Seeders;

use App\Models\GoldType;
use App\Models\InspectionChecklist;
use Illuminate\Database\Seeder;

class InspectionChecklistSeeder extends Seeder
{
    public function run(): void
    {
        foreach (GoldType::query()->get() as $goldType) {
            InspectionChecklist::query()->updateOrCreate(
                [
                    'gold_type_id' => $goldType->getKey(),
                    'checklist_name' => 'BullionProtect',
                ],
                [
                    'description' => 'Pastikan BullionProtect pada kemasan dalam kondisi baik.',
                    'input_type' => 'checkbox',
                    'is_required' => true,
                    'display_order' => 10,
                    'status' => 'active',
                ],
            );

            InspectionChecklist::query()->updateOrCreate(
                [
                    'gold_type_id' => $goldType->getKey(),
                    'checklist_name' => 'Berat Emas',
                ],
                [
                    'description' => 'Masukkan berat emas hasil pengukuran manual dalam gram.',
                    'input_type' => 'number',
                    'is_required' => true,
                    'display_order' => 20,
                    'status' => 'active',
                ],
            );

            InspectionChecklist::query()
                ->where('gold_type_id', $goldType->getKey())
                ->where('checklist_name', 'minted')
                ->update(['status' => 'inactive']);
        }
    }
}
