<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inspection_recommendations', function (Blueprint $table): void {
            $table->dropIndex('idx_inspection_recommendation_priority');
            $table->dropColumn('priority');
        });
    }

    public function down(): void
    {
        Schema::table('inspection_recommendations', function (Blueprint $table): void {
            $table->unsignedSmallInteger('priority')->default(100);
            $table->index(['is_active', 'priority'], 'idx_inspection_recommendation_priority');
        });
    }
};
