<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('nominees', function (Blueprint $table) {
            // Off the ballot: nobody sees or votes for this nominee; it only exists as a surprise winner.
            $table->boolean('on_ballot')->default(true)->after('photo_url');
            // Wins the category whatever the votes say. At most one per category.
            $table->boolean('is_surprise_winner')->default(false)->after('on_ballot');
        });
    }

    public function down(): void
    {
        Schema::table('nominees', function (Blueprint $table) {
            $table->dropColumn(['on_ballot', 'is_surprise_winner']);
        });
    }
};
