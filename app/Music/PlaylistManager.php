<?php

namespace App\Music;

use App\Models\User;
use App\Models\UserPlaylist;
use App\Models\UserPlaylistTrack;
use App\Music\Data\Track;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Creates user playlists and changes their songs. Callers check the policy first. */
class PlaylistManager
{
    public function create(User $user, string $name, ?string $description = null): UserPlaylist
    {
        if ($user->playlists()->count() >= config('music.playlists.max_per_user')) {
            throw ValidationException::withMessages(['name' => __('You have reached the playlist limit. Delete one to make a new one.')]);
        }

        return $user->playlists()->create(self::clean(['name' => $name, 'description' => $description]));
    }

    public function update(UserPlaylist $playlist, string $name, ?string $description): void
    {
        $playlist->update(self::clean(['name' => $name, 'description' => $description]));
    }

    /** @return bool false when the song was already in the playlist */
    public function add(UserPlaylist $playlist, Track $track): bool
    {
        try {
            return $this->insert($playlist, $track);
        } catch (UniqueConstraintViolationException) {
            return false; // a parallel request added it first
        }
    }

    private function insert(UserPlaylist $playlist, Track $track): bool
    {
        return DB::transaction(function () use ($playlist, $track) {
            $tracks = $playlist->tracks();
            if ((clone $tracks)->where('external_id', $track->id)->exists()) {
                return false;
            }
            if ((clone $tracks)->count() >= config('music.playlists.max_tracks')) {
                throw ValidationException::withMessages(['track' => __('This playlist is full. Remove a song to add a new one.')]);
            }

            $playlist->tracks()->create(UserPlaylistTrack::attributesFor($track) + [
                'position' => (int) $playlist->tracks()->max('position') + 1,
            ]);
            $covers = $playlist->covers ?? [];
            if ($track->artwork && count($covers) < UserPlaylist::MAX_COVERS && ! in_array($track->artwork, $covers, true)) {
                $playlist->covers = [...$covers, $track->artwork];
            }
            $playlist->touch(); // also saves the covers; recently changed playlists list first

            return true;
        });
    }

    public function remove(UserPlaylist $playlist, string $trackId): void
    {
        DB::transaction(function () use ($playlist, $trackId) {
            $playlist->tracks()->where('external_id', $trackId)->delete();
            // Covers follow the songs left.
            $playlist->covers = $playlist->tracks()->limit(200)->get()
                ->map(fn (UserPlaylistTrack $t) => $t->toTrack()->artwork)
                ->filter()->unique()->take(UserPlaylist::MAX_COVERS)->values()->all() ?: null;
            $playlist->touch();
        });
    }

    /** Trims input; an empty description is stored as null. */
    private static function clean(array $data): array
    {
        $data['name'] = trim(preg_replace('/\s+/u', ' ', $data['name']));
        $data['description'] = filled($data['description'] ?? null) ? trim($data['description']) : null;

        return $data;
    }
}
