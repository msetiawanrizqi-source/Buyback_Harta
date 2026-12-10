<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'sqlite') {
            $this->rebuildPivotTable(true);

            return;
        }

        Schema::table('channel_department', function (Blueprint $table) {
            $table->id();
        });
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'sqlite') {
            $this->rebuildPivotTable(false);

            return;
        }

        Schema::table('channel_department', function (Blueprint $table) {
            $table->dropPrimary('channel_department_pkey');
            $table->dropColumn('id');
        });
    }

    private function rebuildPivotTable(bool $withId): void
    {
        $temporaryTable = 'channel_department_rebuild';

        Schema::dropIfExists($temporaryTable);

        Schema::create($temporaryTable, function (Blueprint $table) use ($withId): void {
            if ($withId) {
                $table->id();
            }

            $table->unsignedBigInteger('channel_id');
            $table->unsignedBigInteger('department_id');
            $table->string('status', 20)->default('active');
            $table->timestamps();

            $table->foreign('channel_id')->references('channel_id')->on('channels')->cascadeOnDelete();
            $table->foreign('department_id')->references('department_id')->on('departments')->cascadeOnDelete();
            $table->unique(['channel_id', 'department_id'], 'uq_channel_department_rebuild');
        });

        $columns = ['channel_id', 'department_id', 'status', 'created_at', 'updated_at'];
        DB::table($temporaryTable)->insertUsing($columns, DB::table('channel_department')->select($columns));
        Schema::drop('channel_department');
        Schema::rename($temporaryTable, 'channel_department');
    }
};
