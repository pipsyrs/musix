<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('taste_signals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('type', 10); // track | artist | album | genre
            $table->string('ref', 40);  // Deezer id, or genre slug
            $table->double('score');    // decayed when it is updated, see App\Music\Taste
            $table->json('data')->nullable(); // what is needed to show it without an API call
            $table->timestamp('last_at');

            $table->unique(['user_id', 'type', 'ref']);
            $table->index(['user_id', 'type', 'score']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('taste_signals');
    }
};
