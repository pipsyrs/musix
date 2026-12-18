<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_devices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('device_id', 64); // random id made by the browser tab
            $table->string('name', 60);
            $table->string('kind', 10); // phone | tablet | computer
            $table->json('state')->nullable(); // what it plays right now (small, every check-in)
            $table->json('session')->nullable(); // its queue, sent only when it changes
            $table->string('session_rev', 40)->nullable();
            $table->json('command')->nullable(); // waiting for the device to pick up
            $table->unsignedBigInteger('activated_ms')->nullable(); // newest wins: the device that plays
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'device_id']);
            $table->index(['user_id', 'last_seen_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_devices');
    }
};
