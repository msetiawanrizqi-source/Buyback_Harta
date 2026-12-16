<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('inspection_checklists', function (Blueprint $table): void {
            $table->json('weight_tolerance_options')->nullable();
        });

        Schema::table('inspection_details', function (Blueprint $table): void {
            $table->decimal('standard_weight_snapshot', 12, 3)->nullable();
            $table->decimal('weight_difference_snapshot', 12, 3)->nullable();
            $table->decimal('tolerance_minimum_snapshot', 12, 3)->nullable();
            $table->decimal('tolerance_maximum_snapshot', 12, 3)->nullable();
        });

        $defaultOptions = $this->defaultWeightToleranceOptions();
        $checklists = DB::table('inspection_checklists')
            ->whereRaw('LOWER(TRIM(checklist_name)) = ?', ['berat emas'])
            ->whereNull('weight_tolerance_options')
            ->get(['checklist_id']);

        foreach ($checklists as $checklist) {
            DB::table('inspection_checklists')
                ->where('checklist_id', $checklist->checklist_id)
                ->update([
                    'weight_tolerance_options' => json_encode($defaultOptions, JSON_THROW_ON_ERROR),
                    'updated_at' => now(),
                ]);
        }
    }

    public function down(): void
    {
        $hasNewSnapshots = DB::table('inspection_details')
            ->whereNotNull('standard_weight_snapshot')
            ->orWhereNotNull('weight_difference_snapshot')
            ->orWhereNotNull('tolerance_minimum_snapshot')
            ->orWhereNotNull('tolerance_maximum_snapshot')
            ->exists();

        $hasConfiguredTransactionSnapshots = DB::table('buyback_transaction_type_targets')
            ->whereNotNull('inspection_checklists_snapshot')
            ->get(['inspection_checklists_snapshot'])
            ->contains(function (object $target): bool {
                $snapshots = is_array($target->inspection_checklists_snapshot)
                    ? $target->inspection_checklists_snapshot
                    : json_decode((string) $target->inspection_checklists_snapshot, true);

                return is_array($snapshots)
                    && collect($snapshots)->contains(
                        fn (array $snapshot): bool => filled($snapshot['weight_tolerance_options'] ?? null),
                    );
            });

        $defaultOptions = $this->defaultWeightToleranceOptions();
        $hasCustomMasterOptions = DB::table('inspection_checklists')
            ->whereNotNull('weight_tolerance_options')
            ->get(['weight_tolerance_options'])
            ->contains(function (object $checklist) use ($defaultOptions): bool {
                $options = is_array($checklist->weight_tolerance_options)
                    ? $checklist->weight_tolerance_options
                    : json_decode((string) $checklist->weight_tolerance_options, true);

                return is_array($options) && array_values($options) !== $defaultOptions;
            });

        if ($hasNewSnapshots || $hasConfiguredTransactionSnapshots || $hasCustomMasterOptions) {
            throw new LogicException('Berat QC telah dikonfigurasi atau disimpan. Roll back aplikasi tanpa menghapus snapshot toleransi.');
        }

        Schema::table('inspection_details', function (Blueprint $table): void {
            $table->dropColumn([
                'standard_weight_snapshot',
                'weight_difference_snapshot',
                'tolerance_minimum_snapshot',
                'tolerance_maximum_snapshot',
            ]);
        });

        Schema::table('inspection_checklists', function (Blueprint $table): void {
            $table->dropColumn('weight_tolerance_options');
        });
    }

    /**
     * @return list<array{value: int, minimum_difference: string, maximum_difference: string, percentage: string, description: string, result: string, requires_note: bool, note_label: null}>
     */
    private function defaultWeightToleranceOptions(): array
    {
        return [
            [
                'value' => 1,
                'minimum_difference' => '0.000',
                'maximum_difference' => '1.000',
                'percentage' => '80.00',
                'description' => 'Dalam toleransi',
                'result' => 'pass',
                'requires_note' => false,
                'note_label' => null,
            ],
            [
                'value' => 2,
                'minimum_difference' => '1.001',
                'maximum_difference' => '999999999.999',
                'percentage' => '0.00',
                'description' => 'Di luar toleransi',
                'result' => 'fail',
                'requires_note' => false,
                'note_label' => null,
            ],
        ];
    }
};
