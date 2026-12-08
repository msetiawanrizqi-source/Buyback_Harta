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
         Schema::table('inspection_checklists', function (Blueprint $table): void {
             $table->json('response_options')->nullable();
         });

         Schema::table('inspection_details', function (Blueprint $table): void {
             $table->string('response_value', 255)->nullable();
         });
     }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('inspection_details', function (Blueprint $table): void {
            $table->dropColumn('response_value');
        });

        Schema::table('inspection_checklists', function (Blueprint $table): void {
            $table->dropColumn('response_options');
        });
    }
};
