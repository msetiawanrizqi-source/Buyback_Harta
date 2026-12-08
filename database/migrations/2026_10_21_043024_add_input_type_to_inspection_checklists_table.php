<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inspection_checklists', function (Blueprint $table): void {
            $table->string('input_type', 20)->default('checkbox');
        });

        DB::table('inspection_checklists')
            ->where('checklist_name', 'Berat Emas')
            ->update(['input_type' => 'number']);
    }

    public function down(): void
    {
        Schema::table('inspection_checklists', function (Blueprint $table): void {
            $table->dropColumn('input_type');
        });
    }
};
