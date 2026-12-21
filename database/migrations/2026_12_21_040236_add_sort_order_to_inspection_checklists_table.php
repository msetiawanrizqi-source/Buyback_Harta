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
            $table->unsignedInteger('sort_order')->default(0);
            $table->index(['gold_type_id', 'sort_order'], 'idx_checklists_type_sort_order');
        });

        $goldTypeId = null;
        $sortOrder = 0;

        foreach (
            DB::table('inspection_checklists')
                ->orderBy('gold_type_id')
                ->orderBy('display_order')
                ->orderBy('checklist_id')
                ->cursor(['checklist_id', 'gold_type_id']) as $checklist
        ) {
            if ($goldTypeId !== $checklist->gold_type_id) {
                $goldTypeId = $checklist->gold_type_id;
                $sortOrder = 0;
            }

            DB::table('inspection_checklists')
                ->where('checklist_id', $checklist->checklist_id)
                ->update(['sort_order' => ++$sortOrder]);
        }
    }

    public function down(): void
    {
        $goldTypeId = null;
        $displayOrder = 0;

        foreach (
            DB::table('inspection_checklists')
                ->orderBy('gold_type_id')
                ->orderBy('sort_order')
                ->orderBy('display_order')
                ->orderBy('checklist_id')
                ->cursor(['checklist_id', 'gold_type_id']) as $checklist
        ) {
            if ($goldTypeId !== $checklist->gold_type_id) {
                $goldTypeId = $checklist->gold_type_id;
                $displayOrder = 0;
            }

            DB::table('inspection_checklists')
                ->where('checklist_id', $checklist->checklist_id)
                ->update(['display_order' => ++$displayOrder]);
        }

        Schema::table('inspection_checklists', function (Blueprint $table): void {
            $table->dropIndex('idx_checklists_type_sort_order');
            $table->dropColumn('sort_order');
        });
    }
};
