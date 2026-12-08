<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('buyback_transactions', function (Blueprint $table) {
            $table->id('transaction_id');
            $table->string('transaction_number', 50)->unique()->nullable();
            $table->unsignedBigInteger('channel_id');
            $table->unsignedBigInteger('created_by');
            $table->date('received_date');
            $table->string('letter_number', 100);
            $table->unsignedInteger('expected_item_count');
            $table->string('transaction_status', 30)->default('draft');
            $table->timestamps();

            $table->foreign('channel_id')->references('channel_id')->on('channels')->onDelete('restrict');
            $table->foreign('created_by')->references('user_id')->on('users')->onDelete('restrict');
            $table->index('received_date', 'idx_transactions_received_date');
            $table->index('transaction_status', 'idx_transactions_status');
        });

        Schema::create('buyback_items', function (Blueprint $table) {
            $table->id('item_id');
            $table->unsignedBigInteger('transaction_id');
            $table->unsignedBigInteger('gold_product_id')->nullable();
            $table->unsignedBigInteger('gold_type_id');
            $table->string('identification_method', 30);
            $table->string('identification_code', 191);

            $table->string('production_code_snapshot', 100)->nullable();
            $table->string('ema_code_snapshot', 100)->nullable();
            $table->decimal('weight_snapshot', 12, 3)->nullable();
            $table->decimal('purity_snapshot', 8, 3)->nullable();
            $table->string('authenticity_snapshot', 30)->nullable();

            $table->string('item_status', 30)->default('pending');
            $table->timestamps();

            $table->foreign('transaction_id')->references('transaction_id')->on('buyback_transactions')->onDelete('restrict');
            $table->foreign('gold_product_id')->references('gold_product_id')->on('gold_products')->onDelete('restrict');
            $table->foreign('gold_type_id')->references('gold_type_id')->on('gold_types')->onDelete('restrict');
        });

        // Tabel Inspeksi dipindah ke sini agar buyback_items sudah pasti ada duluan
        Schema::create('inspections', function (Blueprint $table) {
            $table->id('inspection_id');
            $table->unsignedBigInteger('item_id')->unique();
            $table->unsignedBigInteger('inspected_by');
            $table->string('result_status', 30);
            $table->text('rejection_reason')->nullable();
            $table->timestamp('inspected_at')->useCurrent();
            $table->timestamps();

            $table->foreign('item_id')->references('item_id')->on('buyback_items')->onDelete('restrict');
            $table->foreign('inspected_by')->references('user_id')->on('users')->onDelete('restrict');
        });

        Schema::create('inspection_details', function (Blueprint $table) {
            $table->id('detail_id');
            $table->unsignedBigInteger('inspection_id');
            $table->unsignedBigInteger('checklist_id');
            $table->string('checklist_name_snapshot', 150);
            $table->string('result', 30);
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->foreign('inspection_id')->references('inspection_id')->on('inspections')->onDelete('restrict');
            $table->foreign('checklist_id')->references('checklist_id')->on('inspection_checklists')->onDelete('restrict');
            $table->unique(['inspection_id', 'checklist_id'], 'uq_inspection_checklist');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inspection_details');
        Schema::dropIfExists('inspections');
        Schema::dropIfExists('buyback_items');
        Schema::dropIfExists('buyback_transactions');
    }
};
