<?php

namespace App\Music;

use App\Models\TasteSignal;
use App\Models\User;
use App\Music\Data\Artist;
use App\Music\Data\Playlist;
use App\Music\Data\Track;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Lottery;
use Illuminate\Support\Str;

/**
 * A user's music taste: one decaying score per track, artist, album and genre.
 *
 * Each action adds a weight (config music.taste.weights). Scores halve every
 * `half_life_days`, so what someone plays now outweighs what they played months ago.
 */
class Taste
{
    public function __construct(private Deezer $deezer) {}

    public function play(User $user, Track $track): void
    {
        $this->trackSignals($user, 'play', $track);
    }

    public function save(User $user, Track $track): void
    {
        $this->trackSignals($user, 'save', $track);
    }

    /** Counts the artist a search was about, once per artist per 10 minutes (typing fires many searches). */
    public function search(User $user, string $query, array $artists, array $tracks): void
    {
        $q = Str::lower(Str::ascii($query));
        /** @var Artist|null $artist */
        $artist = collect($artists)->first(fn (Artist $a) => str_contains(Str::lower(Str::ascii($a->name)), $q)
            || str_contains($q, Str::lower(Str::ascii($a->name))));
        $id = $artist?->id ?? ($tracks[0] ?? null)?->artistId;
        $name = $artist?->name ?? ($tracks[0] ?? null)?->artistName;

        if ($id && Cache::add("taste:search:{$user->id}:$id", true, 600)) {
            $weight = $this->weights('search')['artist'] * ($artist ? 1 : 0.5);
            $this->bump($user, 'artist', $id, $weight, ['name' => $name, 'avatar' => $artist?->avatar]);
        }
    }

    public function visitArtist(User $user, Artist $artist): void
    {
        $this->visit($user, 'artist', $artist->id, ['name' => $artist->name, 'avatar' => $artist->avatar]);
    }

    public function visitAlbum(User $user, Playlist $album): void
    {
        $this->visit($user, 'album', $album->id, $this->albumData($album->name, $album->owner, $album->ownerId, $album->artwork, $album->year));
        if ($album->ownerId) {
            $this->visit($user, 'artist', $album->ownerId, ['name' => $album->owner]);
        }
        if ($slug = Deezer::genreSlug($album->genreId ?? null)) {
            $this->visit($user, 'genre', $slug);
        }
    }

    public function visitGenre(User $user, string $slug): void
    {
        $this->visit($user, 'genre', $slug);
    }

    /**
     * Strongest signals of one type, best first.
     *
     * @return Collection<int, TasteSignal> each with `strength`, the decayed score now
     */
    public function top(User $user, string $type, int $limit, float $min = 0.5): Collection
    {
        return TasteSignal::where('user_id', $user->id)->where('type', $type)
            ->orderByDesc('score')->limit(max($limit * 3, 30))->get()
            ->each(fn (TasteSignal $s) => $s->strength = $this->decayed($s))
            ->filter(fn (TasteSignal $s) => $s->strength >= $min)
            ->sortByDesc('strength')->take($limit)->values();
    }

    public function forget(User $user): void
    {
        TasteSignal::where('user_id', $user->id)->delete();
        Cache::forget(Recommender::cacheKey($user));
    }

    private function trackSignals(User $user, string $action, Track $track): void
    {
        $w = $this->weights($action);

        $this->bump($user, 'track', $track->id, $w['track'], $track->toSnapshot());
        if ($track->artistId) {
            $this->bump($user, 'artist', $track->artistId, $w['artist'], ['name' => $track->artistName]);
        }
        if ($track->albumId) {
            $this->bump($user, 'album', $track->albumId, $w['album'],
                $this->albumData($track->albumTitle, $track->artistName, $track->artistId, $track->artworkLarge ?? $track->artwork));

            // The genre lives on the album (cached for hours, so this is usually free).
            if ($slug = Deezer::genreSlug($this->deezer->album($track->albumId)?->genreId ?? null)) {
                $this->bump($user, 'genre', $slug, $w['genre']);
            }
        }
    }

    private function visit(User $user, string $type, string $ref, array $data = []): void
    {
        if (Cache::add("taste:visit:{$user->id}:$type:$ref", true, 1800)) {
            $this->bump($user, $type, $ref, $this->weights('visit')[$type], $data);
        }
    }

    private function bump(User $user, string $type, string $ref, float $weight, array $data = [], bool $retry = true): void
    {
        $signal = TasteSignal::firstOrNew(['user_id' => $user->id, 'type' => $type, 'ref' => $ref]);
        $signal->score = ($signal->exists ? $this->decayed($signal) : 0) + $weight;
        // Keep known fields (e.g. an avatar) when a later action knows less.
        $signal->data = array_filter($data, fn ($v) => $v !== null) + ($signal->data ?? []) ?: null;
        $signal->last_at = now();

        try {
            $signal->save();
        } catch (UniqueConstraintViolationException) {
            // Two requests created the same row at once: add to the one that won.
            if ($retry) {
                $this->bump($user, $type, $ref, $weight, $data, false);
            }

            return;
        }

        Cache::forget(Recommender::cacheKey($user)); // the next home page reflects this
        Lottery::odds(1, 25)->winner(fn () => $this->prune($user, $type))->choose();
    }

    private function decayed(TasteSignal $signal): float
    {
        $days = max(0, $signal->last_at->diffInSeconds(now())) / 86400;

        return $signal->score * 0.5 ** ($days / max(1, config('music.taste.half_life_days', 21)));
    }

    /** Keeps the strongest `max_per_type` signals. */
    private function prune(User $user, string $type): void
    {
        $stale = TasteSignal::where('user_id', $user->id)->where('type', $type)
            ->orderByDesc('score')->skip(config('music.taste.max_per_type', 200))->take(1000)->pluck('id');

        if ($stale->isNotEmpty()) {
            TasteSignal::whereIn('id', $stale)->delete();
        }
    }

    private function albumData(?string $name, ?string $owner, ?string $ownerId, ?string $artwork, ?string $year = null): array
    {
        return ['name' => $name, 'owner' => $owner, 'ownerId' => $ownerId, 'artwork' => $artwork, 'year' => $year];
    }

    private function weights(string $action): array
    {
        return config("music.taste.weights.$action");
    }
}
