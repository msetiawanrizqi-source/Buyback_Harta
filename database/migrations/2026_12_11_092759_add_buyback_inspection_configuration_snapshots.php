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
        Schema::table('buyback_transactions', function (Blueprint $table): void {
            $table->json('inspection_recommendations_snapshot')->nullable();
        });

        Schema::table('buyback_transaction_type_targets', function (Blueprint $table): void {
            $table->json('inspection_checklists_snapshot')->nullable();
        });

        Schema::table('inspections', function (Blueprint $table): void {
            $table->string('inspector_name_snapshot', 150)->nullable();
            $table->string('inspector_department_name_snapshot', 100)->nullable();
        });

        $recommendations = DB::table('inspection_recommendations')
            ->where('is_active', true)
            ->orderBy('recommendation_id')
            ->get([
                'recommendation_id',
                'minimum_score',
                'maximum_score',
                'recommendation_text',
                'is_active',
            ])
            ->map(static fn (object $recommendation): array => (array) $recommendation)
            ->all();

        DB::table('buyback_transactions')
            ->whereNull('inspection_recommendations_snapshot')
            ->chunkById(500, function ($transactions) use ($recommendations): void {
                foreach ($transactions as $transaction) {
                    DB::table('buyback_transactions')
                        ->where('transaction_id', $transaction->transaction_id)
                        ->update([
                            'inspection_recommendations_snapshot' => json_encode(
                                $recommendations,
                                JSON_THROW_ON_ERROR,
                            ),
                        ]);
                }
            }, 'transaction_id');

        DB::table('buyback_transaction_type_targets')
            ->whereNull('inspection_checklists_snapshot')
            ->chunkById(500, function ($targets): void {
                foreach ($targets as $target) {
                    $checklists = DB::table('inspection_checklists')
                        ->where('gold_type_id', $target->gold_type_id)
                        ->where('status', 'active')
                        ->orderBy('display_order')
                        ->get([
                            'checklist_id',
                            'gold_type_id',
                            'checklist_name',
                            'description',
                            'input_type',
                            'response_options',
                            'is_required',
                            'weight_percentage',
                            'display_order',
                            'status',
                        ])
                        ->map(static function (object $checklist): array {
                            $snapshot = (array) $checklist;

                            if (is_string($snapshot['response_options'])) {
                                $snapshot['response_options'] = json_decode(
                                    $snapshot['response_options'],
                                    true,
                                    512,
                                    JSON_THROW_ON_ERROR,
                                );
                            }

                            return $snapshot;
                        })
                        ->all();

                    DB::table('buyback_transaction_type_targets')
                        ->where('target_id', $target->target_id)
                        ->update([
                            'inspection_checklists_snapshot' => json_encode(
                                $checklists,
                                JSON_THROW_ON_ERROR,
                            ),
                        ]);
                }
            }, 'target_id');

        DB::table('inspections as inspections')
            ->leftJoin('users', 'users.user_id', '=', 'inspections.inspected_by')
            ->leftJoin('departments', 'departments.department_id', '=', 'users.department_id')
            ->where(function ($query): void {
                $query->whereNull('inspections.inspector_name_snapshot')
                    ->orWhereNull('inspections.inspector_department_name_snapshot');
            })
            ->select([
                'inspections.inspection_id',
                'inspections.inspector_name_snapshot',
                'inspections.inspector_department_name_snapshot',
                'users.full_name',
                'departments.department_name',
            ])
            ->chunkById(500, function ($inspections): void {
                foreach ($inspections as $inspection) {
                    $snapshots = [];

                    if ($inspection->inspector_name_snapshot === null && $inspection->full_name !== null) {
                        $snapshots['inspector_name_snapshot'] = $inspection->full_name;
                    }

                    if (
                        $inspection->inspector_department_name_snapshot === null
                        && $inspection->department_name !== null
                    ) {
                        $snapshots['inspector_department_name_snapshot'] = $inspection->department_name;
                    }

                    if ($snapshots !== []) {
                        DB::table('inspections')
                            ->where('inspection_id', $inspection->inspection_id)
                            ->update($snapshots);
                    }
                }
            }, 'inspections.inspection_id', 'inspection_id');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        $hasSnapshots = DB::table('buyback_transactions')
            ->whereNotNull('inspection_recommendations_snapshot')
            ->exists()
            || DB::table('buyback_transaction_type_targets')
                ->whereNotNull('inspection_checklists_snapshot')
                ->exists()
            || DB::table('inspections')
                ->whereNotNull('inspector_name_snapshot')
                ->orWhereNotNull('inspector_department_name_snapshot')
                ->exists();

        if ($hasSnapshots) {
            throw new LogicException('Buyback inspection snapshots contain data and cannot be dropped safely. Roll back the application code without rolling back this migration.');
        }

        Schema::table('inspections', function (Blueprint $table): void {
            $table->dropColumn([
                'inspector_name_snapshot',
                'inspector_department_name_snapshot',
            ]);
        });

        Schema::table('buyback_transaction_type_targets', function (Blueprint $table): void {
            $table->dropColumn('inspection_checklists_snapshot');
        });

        Schema::table('buyback_transactions', function (Blueprint $table): void {
            $table->dropColumn('inspection_recommendations_snapshot');
        });
    }
};
