<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Site-wide popularity of a song: plays, searches and page opens by every visitor.
        Schema::create('track_stats', function (Blueprint $table) {
            $table->string('track_id', 20)->primary();
            $table->string('genre', 40)->nullable(); // our genre slug, see config music.genres
            $table->double('score');                 // decayed when it is updated, see App\Music\Trending
            $table->unsignedInteger('plays')->default(0);
            $table->unsignedInteger('searches')->default(0);
            $table->unsignedInteger('clicks')->default(0);
            $table->json('snapshot');
            $table->timestamp('last_at');

            $table->index('score');
            $table->index(['genre', 'score']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('track_stats');
    }
};
