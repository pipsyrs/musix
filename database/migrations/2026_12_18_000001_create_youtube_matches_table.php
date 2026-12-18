<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Deezer track -> official YouTube upload. Null video_id = searched, nothing suitable.
        Schema::create('youtube_matches', function (Blueprint $table) {
            $table->string('track_id', 20)->primary();
            $table->string('video_id', 16)->nullable();
            $table->timestamp('resolved_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('youtube_matches');
    }
};
