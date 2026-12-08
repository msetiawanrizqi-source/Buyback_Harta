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
            $table->string('qr_link_snapshot', 255)->nullable()->after('identification_code');
            $table->index(['transaction_id', 'qr_link_snapshot'], 'idx_buyback_items_transaction_qr_link');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('buyback_items', function (Blueprint $table) {
            $table->dropIndex('idx_buyback_items_transaction_qr_link');
            $table->dropColumn('qr_link_snapshot');
        });
    }
};
