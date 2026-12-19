<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Our own ids become UUIDs (v7, so they still sort by age); existing rows and their relations are
 * kept. Deezer ids stay as they are, and so do Laravel's own queue tables, which need a counter.
 *
 * Every step can run again, so a migration that was interrupted can simply be restarted.
 */
return new class extends Migration
{
    /** table => [foreign key, parent table] */
    private const CHILDREN = [
        'saved_tracks' => ['user_id', 'users'],
        'taste_signals' => ['user_id', 'users'],
        'user_playlists' => ['user_id', 'users'],
        'user_devices' => ['user_id', 'users'],
        'user_playlist_tracks' => ['user_playlist_id', 'user_playlists'],
    ];

    public function up(): void
    {
        // Sessions remember the old numeric id, and MySQL would match 1 to a UUID such as
        // "01a2…": someone else's account. Everyone signs in again.
        DB::table('sessions')->delete();
        Schema::table('sessions', fn (Blueprint $table) => $table->uuid('user_id')->nullable()->change());

        foreach (self::CHILDREN as $name => [$key]) {
            if ($this->hasForeignKey($name, $key)) {
                Schema::table($name, fn (Blueprint $table) => $table->dropForeign([$key]));
            }
        }

        Schema::table('users', fn (Blueprint $table) => $table->uuid('id')->change());
        foreach (self::CHILDREN as $name => [$key]) {
            Schema::table($name, function (Blueprint $table) use ($key) {
                $table->uuid('id')->change();
                $table->uuid($key)->change();
            });
        }

        foreach (['users', ...array_keys(self::CHILDREN)] as $name) {
            $this->renumber($name);
        }

        foreach (self::CHILDREN as $name => [$key, $parent]) {
            if (! $this->hasForeignKey($name, $key)) {
                Schema::table($name, fn (Blueprint $table) => $table->foreign($key)->references('id')->on($parent)->cascadeOnDelete());
            }
        }
    }

    public function down(): void
    {
        throw new RuntimeException('UUIDs cannot be turned back into the old numeric ids. Restore a database backup instead.');
    }

    /** Gives every row that still has a number a UUID, oldest first, and updates the rows that point to it. */
    private function renumber(string $name): void
    {
        $children = array_filter(self::CHILDREN, fn ($child) => $child[1] === $name);
        $old = fn () => DB::table($name)->whereRaw('LENGTH(id) < 36')->orderByRaw('LENGTH(id), id')->limit(1000)->pluck('id');

        while (($ids = $old())->isNotEmpty()) {
            DB::transaction(function () use ($name, $children, $ids) {
                foreach ($ids as $id) {
                    $uuid = (string) Str::uuid7();
                    foreach ($children as $child => [$key]) {
                        DB::table($child)->where($key, (string) $id)->update([$key => $uuid]);
                    }
                    DB::table($name)->where('id', (string) $id)->update(['id' => $uuid]);
                }
            });
        }
    }

    private function hasForeignKey(string $name, string $column): bool
    {
        return collect(Schema::getForeignKeys($name))->contains(fn ($key) => $key['columns'] === [$column]);
    }
};
