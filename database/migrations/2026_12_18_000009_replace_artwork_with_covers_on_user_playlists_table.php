<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Up to 12 distinct song covers: the library shows a random four of them.
        Schema::table('user_playlists', function (Blueprint $table) {
            $table->json('covers')->nullable()->after('description');
        });

        DB::table('user_playlists')->orderBy('id')->each(function ($playlist) {
            $covers = DB::table('user_playlist_tracks')->where('user_playlist_id', $playlist->id)
                ->orderBy('position')->limit(200)->pluck('snapshot')
                ->map(fn ($s) => json_decode($s, true)['artwork'] ?? null)
                ->filter(fn ($url) => is_string($url) && str_starts_with($url, 'https://'))
                ->unique()->take(12)->values()->all();

            DB::table('user_playlists')->where('id', $playlist->id)->update(['covers' => $covers ? json_encode($covers) : null]);
        });

        Schema::table('user_playlists', function (Blueprint $table) {
            $table->dropColumn('artwork');
        });
    }

    public function down(): void
    {
        Schema::table('user_playlists', function (Blueprint $table) {
            $table->string('artwork')->nullable()->after('description');
        });

        DB::table('user_playlists')->whereNotNull('covers')->orderBy('id')->each(function ($playlist) {
            DB::table('user_playlists')->where('id', $playlist->id)
                ->update(['artwork' => json_decode($playlist->covers, true)[0] ?? null]);
        });

        Schema::table('user_playlists', function (Blueprint $table) {
            $table->dropColumn('covers');
        });
    }
};
