<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('channel_department', function (Blueprint $table) {
            $table->unsignedBigInteger('channel_id');
            $table->unsignedBigInteger('department_id');
            $table->string('status', 20)->default('active');
            $table->timestamps();

            $table->foreign('channel_id')->references('channel_id')->on('channels')->cascadeOnDelete();
            $table->foreign('department_id')->references('department_id')->on('departments')->cascadeOnDelete();
            $table->unique(['channel_id', 'department_id'], 'uq_channel_department');
        });

        Schema::table('buyback_transactions', function (Blueprint $table) {
            $table->unsignedBigInteger('department_id')->nullable();
            $table->index('department_id', 'idx_transactions_department_id');
            $table->foreign('department_id')
                ->references('department_id')
                ->on('departments')
                ->nullOnDelete();
        });

        $departmentIds = DB::table('users')
            ->whereNotNull('department_id')
            ->distinct()
            ->orderBy('department_id')
            ->pluck('department_id');

        foreach ($departmentIds as $departmentId) {
            DB::table('buyback_transactions')
                ->whereNull('department_id')
                ->whereIn('created_by', function ($query) use ($departmentId): void {
                    $query->select('user_id')
                        ->from('users')
                        ->where('department_id', $departmentId);
                })
                ->update(['department_id' => $departmentId]);
        }
    }

    public function down(): void
    {
        Schema::table('buyback_transactions', function (Blueprint $table) {
            $table->dropForeign(['department_id']);
            $table->dropIndex('idx_transactions_department_id');
            $table->dropColumn('department_id');
        });

        Schema::dropIfExists('channel_department');
    }
};
