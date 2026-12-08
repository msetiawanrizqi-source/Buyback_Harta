<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('printers', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100);
            $table->string('connection_type', 20);
            $table->string('ip_address', 45)->nullable();
            $table->unsignedSmallInteger('port')->nullable()->default(9100);
            $table->string('paper_width', 10)->default('80mm');
            $table->string('driver_type', 20)->default('esc_pos');
            $table->boolean('is_default')->default(false);
            $table->string('status', 20)->default('active');
            $table->timestamps();

            $table->index(['status', 'is_default'], 'idx_printers_status_default');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('printers');
    }
};
