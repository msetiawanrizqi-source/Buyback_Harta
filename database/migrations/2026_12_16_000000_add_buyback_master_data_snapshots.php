<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('channel_department', function (Blueprint $table): void {
            $table->dropForeign(['channel_id']);
            $table->foreign('channel_id')
                ->references('channel_id')
                ->on('channels')
                ->restrictOnDelete();
        });

        Schema::table('buyback_transactions', function (Blueprint $table): void {
            $table->string('channel_name_snapshot', 100)->nullable();
            $table->string('department_name_snapshot', 100)->nullable();
            $table->string('gold_type_name_snapshot', 100)->nullable();
        });

        Schema::table('buyback_transaction_type_targets', function (Blueprint $table): void {
            $table->string('gold_type_name_snapshot', 100)->nullable();
            $table->decimal('minimum_weight_snapshot', 12, 3)->nullable();
            $table->decimal('maximum_weight_snapshot', 12, 3)->nullable();
        });

        Schema::table('buyback_items', function (Blueprint $table): void {
            $table->string('gold_type_name_snapshot', 100)->nullable();
        });

        Schema::table('inspections', function (Blueprint $table): void {
            $table->unsignedBigInteger('recommendation_id')->nullable()->index();
            $table->text('recommendation_text_snapshot')->nullable();
            $table->foreign('recommendation_id')
                ->references('recommendation_id')
                ->on('inspection_recommendations')
                ->restrictOnDelete();
        });

        DB::table('buyback_transactions as transactions')
            ->leftJoin('channels', 'channels.channel_id', '=', 'transactions.channel_id')
            ->leftJoin('departments as transaction_departments', 'transaction_departments.department_id', '=', 'transactions.department_id')
            ->leftJoin('users', 'users.user_id', '=', 'transactions.created_by')
            ->leftJoin('departments as creator_departments', 'creator_departments.department_id', '=', 'users.department_id')
            ->leftJoin('gold_types', 'gold_types.gold_type_id', '=', 'transactions.gold_type_id')
            ->where(function ($query): void {
                $query->whereNull('transactions.channel_name_snapshot')
                    ->orWhereNull('transactions.department_name_snapshot')
                    ->orWhereNull('transactions.gold_type_name_snapshot');
            })
            ->select([
                'transactions.transaction_id',
                'transactions.channel_name_snapshot',
                'transactions.department_name_snapshot',
                'transactions.gold_type_name_snapshot',
                'channels.channel_name',
                'gold_types.type_name as gold_type_name',
                'transaction_departments.department_name as transaction_department_name',
                'creator_departments.department_name as creator_department_name',
            ])
            ->chunkById(500, function ($transactions): void {
                foreach ($transactions as $transaction) {
                    $snapshots = [];

                    if ($transaction->channel_name_snapshot === null && $transaction->channel_name !== null) {
                        $snapshots['channel_name_snapshot'] = $transaction->channel_name;
                    }

                    $departmentName = $transaction->transaction_department_name
                        ?? $transaction->creator_department_name;

                    if ($transaction->department_name_snapshot === null && $departmentName !== null) {
                        $snapshots['department_name_snapshot'] = $departmentName;
                    }

                    if ($transaction->gold_type_name_snapshot === null && $transaction->gold_type_name !== null) {
                        $snapshots['gold_type_name_snapshot'] = $transaction->gold_type_name;
                    }

                    if ($snapshots !== []) {
                        DB::table('buyback_transactions')
                            ->where('transaction_id', $transaction->transaction_id)
                            ->update($snapshots);
                    }
                }
            }, 'transactions.transaction_id', 'transaction_id');

        DB::table('buyback_transaction_type_targets as targets')
            ->join('gold_types', 'gold_types.gold_type_id', '=', 'targets.gold_type_id')
            ->whereNull('targets.gold_type_name_snapshot')
            ->select([
                'targets.target_id',
                'gold_types.type_name',
                'gold_types.minimum_weight',
                'gold_types.maximum_weight',
            ])
            ->chunkById(500, function ($targets): void {
                foreach ($targets as $target) {
                    DB::table('buyback_transaction_type_targets')
                        ->where('target_id', $target->target_id)
                        ->update([
                            'gold_type_name_snapshot' => $target->type_name,
                            'minimum_weight_snapshot' => $target->minimum_weight,
                            'maximum_weight_snapshot' => $target->maximum_weight,
                        ]);
                }
            }, 'targets.target_id', 'target_id');

        DB::table('buyback_items as items')
            ->join('gold_types', 'gold_types.gold_type_id', '=', 'items.gold_type_id')
            ->whereNull('items.gold_type_name_snapshot')
            ->select(['items.item_id', 'gold_types.type_name'])
            ->chunkById(500, function ($items): void {
                foreach ($items as $item) {
                    DB::table('buyback_items')
                        ->where('item_id', $item->item_id)
                        ->update(['gold_type_name_snapshot' => $item->type_name]);
                }
            }, 'items.item_id', 'item_id');

        DB::table('inspections')
            ->select(['inspection_id', 'recommendation_score'])
            ->chunkById(500, function ($inspections): void {
                foreach ($inspections as $inspection) {
                    $recommendation = $inspection->recommendation_score === null
                        ? null
                        : DB::table('inspection_recommendations')
                            ->where('is_active', true)
                            ->where('minimum_score', '<=', $inspection->recommendation_score)
                            ->where('maximum_score', '>=', $inspection->recommendation_score)
                            ->orderBy('recommendation_id')
                            ->first(['recommendation_id', 'recommendation_text']);

                    DB::table('inspections')
                        ->where('inspection_id', $inspection->inspection_id)
                        ->update([
                            'recommendation_id' => $recommendation?->recommendation_id,
                            'recommendation_text_snapshot' => $recommendation?->recommendation_text ?? '',
                        ]);
                }
            }, 'inspection_id');
    }

    public function down(): void
    {
        $hasSnapshots = DB::table('buyback_transactions')
            ->whereNotNull('channel_name_snapshot')
            ->orWhereNotNull('department_name_snapshot')
            ->orWhereNotNull('gold_type_name_snapshot')
            ->exists()
            || DB::table('buyback_transaction_type_targets')
                ->whereNotNull('gold_type_name_snapshot')
                ->exists()
            || DB::table('buyback_items')
                ->whereNotNull('gold_type_name_snapshot')
                ->exists()
            || DB::table('inspections')
                ->whereNotNull('recommendation_text_snapshot')
                ->exists();

        if ($hasSnapshots) {
            throw new LogicException('Buyback history snapshots contain data and cannot be dropped safely. Roll back the application code without rolling back this migration.');
        }

        Schema::table('channel_department', function (Blueprint $table): void {
            $table->dropForeign(['channel_id']);
            $table->foreign('channel_id')
                ->references('channel_id')
                ->on('channels')
                ->cascadeOnDelete();
        });

        Schema::table('inspections', function (Blueprint $table): void {
            $table->dropForeign(['recommendation_id']);
            $table->dropIndex(['recommendation_id']);
            $table->dropColumn(['recommendation_id', 'recommendation_text_snapshot']);
        });

        Schema::table('buyback_items', function (Blueprint $table): void {
            $table->dropColumn('gold_type_name_snapshot');
        });

        Schema::table('buyback_transaction_type_targets', function (Blueprint $table): void {
            $table->dropColumn([
                'gold_type_name_snapshot',
                'minimum_weight_snapshot',
                'maximum_weight_snapshot',
            ]);
        });

        Schema::table('buyback_transactions', function (Blueprint $table): void {
            $table->dropColumn([
                'channel_name_snapshot',
                'department_name_snapshot',
                'gold_type_name_snapshot',
            ]);
        });
    }
};
