<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('channels', function (Blueprint $table) {
            $table->id('channel_id');
            $table->string('channel_name', 100)->unique();
            $table->string('description', 255)->nullable();
            $table->string('status', 20)->default('active');
            $table->timestamps();
        });

        Schema::create('gold_types', function (Blueprint $table) {
            $table->id('gold_type_id');
            $table->string('type_name', 100)->unique();
            $table->string('description', 255)->nullable();
            $table->string('status', 20)->default('active');
            $table->timestamps();
        });

        Schema::create('gold_products', function (Blueprint $table) {
            $table->id('gold_product_id');
            $table->unsignedBigInteger('gold_type_id');
            $table->string('barcode_value', 191)->unique()->nullable();
            $table->string('production_code', 100)->unique()->nullable();
            $table->string('ema_code', 100)->unique()->nullable();
            $table->decimal('weight', 12, 3)->nullable();
            $table->decimal('purity', 8, 3)->nullable();
            $table->string('authenticity_status', 30)->nullable();
            $table->string('status', 20)->default('active');
            $table->timestamps();

            $table->foreign('gold_type_id')->references('gold_type_id')->on('gold_types')->onDelete('restrict');
            $table->index('gold_type_id', 'idx_gold_products_type');
        });

        Schema::create('inspection_checklists', function (Blueprint $table) {
            $table->id('checklist_id');
            $table->unsignedBigInteger('gold_type_id');
            $table->string('checklist_name', 150);
            $table->string('description', 255)->nullable();
            $table->boolean('is_required')->default(true);
            $table->unsignedInteger('display_order')->default(1);
            $table->string('status', 20)->default('active');
            $table->timestamps();

            $table->foreign('gold_type_id')->references('gold_type_id')->on('gold_types')->onDelete('restrict');
            $table->unique(['gold_type_id', 'checklist_name'], 'uq_checklist_per_type');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inspection_checklists');
        Schema::dropIfExists('gold_products');
        Schema::dropIfExists('gold_types');
        Schema::dropIfExists('channels');
    }
};
