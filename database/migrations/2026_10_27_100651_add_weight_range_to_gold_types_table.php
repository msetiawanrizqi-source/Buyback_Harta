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
        Schema::table('gold_types', function (Blueprint $table) {
            $table->decimal('minimum_weight', 12, 3)->nullable();
            $table->decimal('maximum_weight', 12, 3)->nullable();
        });

        \Illuminate\Support\Facades\DB::table('gold_types')
            ->whereRaw('LOWER(TRIM(type_name)) = ?', ['micro minted'])
            ->update(['minimum_weight' => 0.1, 'maximum_weight' => 0.25]);
        \Illuminate\Support\Facades\DB::table('gold_types')
            ->whereRaw('LOWER(TRIM(type_name)) = ?', ['minted'])
            ->update(['minimum_weight' => 0.5, 'maximum_weight' => 100]);
        \Illuminate\Support\Facades\DB::table('gold_types')
            ->whereRaw('LOWER(TRIM(type_name)) = ?', ['kilobar'])
            ->update(['minimum_weight' => 125, 'maximum_weight' => 1000]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('gold_types', function (Blueprint $table) {
            $table->dropColumn(['minimum_weight', 'maximum_weight']);
        });
    }
};
