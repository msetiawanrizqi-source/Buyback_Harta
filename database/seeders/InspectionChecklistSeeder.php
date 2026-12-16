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

            $weightChecklist = InspectionChecklist::query()->firstOrNew([
                'gold_type_id' => $goldType->getKey(),
                'checklist_name' => 'Berat Emas',
            ]);
            $weightChecklist->fill([
                'description' => 'Ukur berat aktual dan cocokkan selisihnya dengan toleransi pada master data.',
                'input_type' => 'select',
                'is_required' => true,
                'display_order' => 20,
                'status' => 'active',
            ]);
            if (! is_array($weightChecklist->weight_tolerance_options) || $weightChecklist->weight_tolerance_options === []) {
                $weightChecklist->weight_tolerance_options = InspectionChecklist::defaultWeightToleranceOptions();
            }
            $weightChecklist->save();

            InspectionChecklist::query()
                ->where('gold_type_id', $goldType->getKey())
                ->where('checklist_name', 'minted')
                ->update(['status' => 'inactive']);
        }
    }
}
