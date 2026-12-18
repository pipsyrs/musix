<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One recording (ISRC) appears under several Deezer ids: single, album, compilation.
        Schema::table('youtube_matches', function (Blueprint $table) {
            $table->string('isrc', 12)->nullable()->after('track_id')->index();
        });
    }

    public function down(): void
    {
        Schema::table('youtube_matches', function (Blueprint $table) {
            $table->dropIndex(['isrc']);
            $table->dropColumn('isrc');
        });
    }
};
