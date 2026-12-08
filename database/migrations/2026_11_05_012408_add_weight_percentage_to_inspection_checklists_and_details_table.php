<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('inspection_checklists', function (Blueprint $table): void {
            $table->decimal('weight_percentage', 5, 2)->nullable();
        });

        Schema::table('inspection_details', function (Blueprint $table): void {
            $table->decimal('weight_percentage_snapshot', 5, 2)->nullable();
        });

        Schema::table('inspections', function (Blueprint $table): void {
            $table->decimal('recommendation_score', 5, 2)->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('inspection_details', function (Blueprint $table): void {
            $table->dropColumn('weight_percentage_snapshot');
        });

        Schema::table('inspections', function (Blueprint $table): void {
            $table->dropColumn('recommendation_score');
        });

        Schema::table('inspection_checklists', function (Blueprint $table): void {
            $table->dropColumn('weight_percentage');
        });
    }
};
