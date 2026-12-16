<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inspection_checklists', function (Blueprint $table): void {
            $table->json('scale_options')->nullable();
        });

        Schema::table('inspection_recommendations', function (Blueprint $table): void {
            $table->string('recommendation_label', 100)->nullable();
            $table->string('color', 20)->nullable();
        });

        Schema::table('inspection_details', function (Blueprint $table): void {
            $table->json('scale_options_snapshot')->nullable();
            $table->unsignedSmallInteger('scale_value_snapshot')->nullable();
            $table->decimal('scale_percentage_snapshot', 5, 2)->nullable();
            $table->decimal('score_snapshot', 7, 4)->nullable();
            $table->text('condition_description_snapshot')->nullable();
        });

        Schema::table('inspections', function (Blueprint $table): void {
            $table->string('qc_notes', 500)->nullable();
            $table->json('recommendation_snapshot')->nullable();
        });
    }

    public function down(): void
    {
        $hasNewQcData = DB::table('inspection_checklists')
            ->whereNotNull('scale_options')
            ->exists()
            || DB::table('inspection_recommendations')
                ->whereNotNull('recommendation_label')
                ->orWhereNotNull('color')
                ->exists()
            || DB::table('inspection_details')
                ->whereNotNull('scale_options_snapshot')
                ->orWhereNotNull('scale_value_snapshot')
                ->orWhereNotNull('scale_percentage_snapshot')
                ->orWhereNotNull('score_snapshot')
                ->orWhereNotNull('condition_description_snapshot')
                ->exists()
            || DB::table('inspections')
                ->whereNotNull('qc_notes')
                ->orWhereNotNull('recommendation_snapshot')
                ->exists();

        if ($hasNewQcData) {
            throw new LogicException('Custom QC scale and result snapshots contain data and cannot be dropped safely. Roll back the application code without rolling back this migration.');
        }

        Schema::table('inspections', function (Blueprint $table): void {
            $table->dropColumn(['qc_notes', 'recommendation_snapshot']);
        });

        Schema::table('inspection_details', function (Blueprint $table): void {
            $table->dropColumn([
                'scale_options_snapshot',
                'scale_value_snapshot',
                'scale_percentage_snapshot',
                'score_snapshot',
                'condition_description_snapshot',
            ]);
        });

        Schema::table('inspection_recommendations', function (Blueprint $table): void {
            $table->dropColumn(['recommendation_label', 'color']);
        });

        Schema::table('inspection_checklists', function (Blueprint $table): void {
            $table->dropColumn('scale_options');
        });
    }
};
