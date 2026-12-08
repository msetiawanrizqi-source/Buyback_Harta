<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id('user_id');
            $table->unsignedBigInteger('department_id');
            $table->unsignedBigInteger('role_id');
            $table->string('full_name', 150);
            $table->string('email', 191)->unique();
            $table->string('password_hash', 255);
            $table->string('status', 20)->default('active');
            $table->rememberToken();
            $table->timestamps();

            $table->foreign('department_id')->references('department_id')->on('departments')->onDelete('restrict');
            $table->foreign('role_id')->references('role_id')->on('roles')->onDelete('restrict');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('users');
    }
};
