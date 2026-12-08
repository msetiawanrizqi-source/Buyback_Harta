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
        Schema::create('buyback_transaction_type_targets', function (Blueprint $table) {
            $table->id('target_id');
            $table->unsignedBigInteger('transaction_id');
            $table->unsignedBigInteger('gold_type_id');
            $table->unsignedInteger('quantity');
            $table->timestamps();

            $table->foreign('transaction_id')
                ->references('transaction_id')
                ->on('buyback_transactions')
                ->cascadeOnDelete();
            $table->foreign('gold_type_id')
                ->references('gold_type_id')
                ->on('gold_types')
                ->restrictOnDelete();
            $table->unique(['transaction_id', 'gold_type_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('buyback_transaction_type_targets');
    }
};
