<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inspection_recommendations', function (Blueprint $table): void {
            $table->id('recommendation_id');
            $table->decimal('minimum_score', 5, 2);
            $table->decimal('maximum_score', 5, 2);
            $table->text('recommendation_text');
            $table->unsignedSmallInteger('priority')->default(100);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['is_active', 'priority'], 'idx_inspection_recommendation_priority');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inspection_recommendations');
    }
};
