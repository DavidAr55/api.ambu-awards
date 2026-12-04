<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // MySQL needs an index for the category_id foreign key before the unique one can go.
        Schema::table('nominees', function (Blueprint $table) {
            $table->index('category_id');
        });

        Schema::table('nominees', function (Blueprint $table) {
            $table->dropUnique(['category_id', 'user_id']);
        });
    }

    public function down(): void
    {
        // Fails while someone is nominated twice in a category: remove the repeats first.
        Schema::table('nominees', function (Blueprint $table) {
            $table->unique(['category_id', 'user_id']);
        });

        Schema::table('nominees', function (Blueprint $table) {
            $table->dropIndex(['category_id']);
        });
    }
};
