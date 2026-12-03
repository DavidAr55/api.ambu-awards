<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ceremonies', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('title', 60);
            $table->string('tagline', 140)->default('');
            $table->string('venue', 80)->default('');
            $table->dateTime('event_date')->nullable();
            $table->boolean('voting_open')->default(true);
            $table->boolean('revealed')->default(false);
            $table->string('results_mode', 16)->default('sealed');
            $table->timestamps();
        });

        Schema::create('categories', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('title', 60);
            $table->string('emoji', 8)->default('🏆');
            $table->string('description', 180)->default('');
            $table->unsignedInteger('order')->default(0);
            $table->timestamps();
        });

        Schema::create('nominees', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('category_id')->constrained()->cascadeOnDelete();
            $table->string('name', 60);
            $table->string('reason', 180)->default('');
            $table->mediumText('photo_url')->nullable();
            $table->unsignedInteger('order')->default(0);
            $table->timestamps();
        });

        Schema::create('votes', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('category_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('nominee_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('voter_name')->default('');
            $table->timestamps();

            $table->unique(['category_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('votes');
        Schema::dropIfExists('nominees');
        Schema::dropIfExists('categories');
        Schema::dropIfExists('ceremonies');
    }
};
