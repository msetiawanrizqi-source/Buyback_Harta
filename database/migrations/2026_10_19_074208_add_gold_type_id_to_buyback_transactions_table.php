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
        Schema::table('buyback_transactions', function (Blueprint $table) {
            $table->unsignedBigInteger('gold_type_id')->nullable();

            $table->foreign('gold_type_id')
                ->references('gold_type_id')
                ->on('gold_types')
                ->onDelete('restrict');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('buyback_transactions', function (Blueprint $table) {
            $table->dropForeign(['gold_type_id']);
            $table->dropColumn('gold_type_id');
        });
    }
};
