<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_playlists', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name', 80);
            $table->string('description', 300)->nullable();
            $table->string('artwork')->nullable(); // cover of its first song
            $table->timestamps();

            $table->index(['user_id', 'updated_at']);
        });

        Schema::create('user_playlist_tracks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_playlist_id')->constrained()->cascadeOnDelete();
            $table->string('external_id', 40); // Deezer track id
            $table->string('title');
            $table->string('artist_name');
            $table->json('snapshot');
            $table->unsignedInteger('position');
            $table->timestamps();

            $table->unique(['user_playlist_id', 'external_id']);
            $table->index(['user_playlist_id', 'position']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_playlist_tracks');
        Schema::dropIfExists('user_playlists');
    }
};
