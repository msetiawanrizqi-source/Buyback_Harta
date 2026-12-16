<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $checklists = DB::table('inspection_checklists')
            ->join('gold_types', 'gold_types.gold_type_id', '=', 'inspection_checklists.gold_type_id')
            ->whereRaw('LOWER(TRIM(inspection_checklists.checklist_name)) = ?', ['berat emas'])
            ->get([
                'inspection_checklists.checklist_id',
                'inspection_checklists.scale_options',
                'gold_types.minimum_weight',
                'gold_types.maximum_weight',
            ]);

        foreach ($checklists as $checklist) {
            $scaleOptions = is_array($checklist->scale_options)
                ? $checklist->scale_options
                : json_decode((string) $checklist->scale_options, true);

            if (! is_array($scaleOptions) || $scaleOptions === []) {
                $minimumWeight = is_numeric($checklist->minimum_weight)
                    ? (float) $checklist->minimum_weight
                    : null;
                $maximumWeight = is_numeric($checklist->maximum_weight)
                    ? (float) $checklist->maximum_weight
                    : null;
                $scaleOptions = $this->weightScaleOptions($minimumWeight, $maximumWeight);
            }

            DB::table('inspection_checklists')
                ->where('checklist_id', $checklist->checklist_id)
                ->update([
                    'input_type' => 'select',
                    'scale_options' => json_encode($scaleOptions, JSON_THROW_ON_ERROR),
                    'updated_at' => now(),
                ]);
        }
    }

    public function down(): void
    {
        // Keep configured scales and master edits when rolling back application code.
    }

    /**
     * @return list<array{value: int, minimum_weight: string, maximum_weight: string, percentage: string, description: string, result: string, requires_note: bool, note_label: ?string}>
     */
    private function weightScaleOptions(?float $minimumWeight, ?float $maximumWeight): array
    {
        $minimumSupportedWeight = 0.001;
        $maximumSupportedWeight = 999999999.999;

        if (
            $minimumWeight === null
            || $maximumWeight === null
            || $minimumWeight < $minimumSupportedWeight
            || $maximumWeight < $minimumWeight
            || $maximumWeight > $maximumSupportedWeight
        ) {
            return [];
        }

        $minimumWeight = round($minimumWeight, 3);
        $maximumWeight = round($maximumWeight, 3);
        $options = [];

        if ($minimumWeight > $minimumSupportedWeight) {
            $belowMaximum = number_format($minimumWeight - 0.001, 3, '.', '');
            $options[] = [
                'value' => 1,
                'minimum_weight' => number_format($minimumSupportedWeight, 3, '.', ''),
                'maximum_weight' => $belowMaximum,
                'percentage' => '0.00',
                'description' => 'Di bawah standar ('.$minimumSupportedWeight.'–'.$belowMaximum.' g)',
                'result' => 'fail',
                'requires_note' => true,
                'note_label' => 'Catatan QC',
            ];
        }

        $options[] = [
            'value' => count($options) + 1,
            'minimum_weight' => number_format($minimumWeight, 3, '.', ''),
            'maximum_weight' => number_format($maximumWeight, 3, '.', ''),
            'percentage' => '100.00',
            'description' => 'Sesuai standar ('.number_format($minimumWeight, 3, '.', '').'–'.number_format($maximumWeight, 3, '.', '').' g)',
            'result' => 'pass',
            'requires_note' => false,
            'note_label' => null,
        ];

        if ($maximumWeight < $maximumSupportedWeight) {
            $aboveMinimum = number_format($maximumWeight + 0.001, 3, '.', '');
            $options[] = [
                'value' => count($options) + 1,
                'minimum_weight' => $aboveMinimum,
                'maximum_weight' => number_format($maximumSupportedWeight, 3, '.', ''),
                'percentage' => '0.00',
                'description' => 'Di atas standar ('.$aboveMinimum.' g ke atas)',
                'result' => 'fail',
                'requires_note' => true,
                'note_label' => 'Catatan QC',
            ];
        }

        return $options;
    }
};
