<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['email']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['email', 'password']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->string('employee_number', 10)->unique()->after('id');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['employee_number']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('employee_number');
            $table->string('email')->nullable()->unique();
            $table->string('password')->nullable();
        });
    }
};
