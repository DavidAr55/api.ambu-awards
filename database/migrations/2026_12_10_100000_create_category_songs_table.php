<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Kept apart from categories so the board never loads the audio.
        Schema::create('category_songs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('category_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('title', 120);
            $table->decimal('duration', 6, 2);
            // The clip as base64 MP3: there is no file storage, like nominee photos.
            $table->longText('audio');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('category_songs');
    }
};
