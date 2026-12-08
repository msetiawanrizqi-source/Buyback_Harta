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
        Schema::table('buyback_items', function (Blueprint $table) {
            $table->boolean('ema_code_mismatch')->default(false);
            $table->text('ema_code_mismatch_reason')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('buyback_items', function (Blueprint $table) {
            $table->dropColumn(['ema_code_mismatch', 'ema_code_mismatch_reason']);
        });
    }
};
