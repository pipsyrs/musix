<?php

namespace App\Music;

use App\Models\TasteSignal;
use App\Models\User;
use App\Music\Data\Artist;
use App\Music\Data\Playlist;
use App\Music\Data\Track;
use Illuminate\Support\Facades\Cache;

/** Turns a user's taste (App\Music\Taste) into shelves for the home page. */
class Recommender
{
    public function __construct(private Taste $taste, private Deezer $deezer, private Trending $trending) {}

    public static function cacheKey(User $user): string
    {
        return "taste:reco:v2:{$user->id}"; // v2: cached Tracks carry `isrc`
    }

    /**
     * @return array{forYou: list<Track>, onRepeat: list<Track>, artists: list<Artist>, albums: list<Playlist>, genres: list<string>, because: list<string>}|null
     *                                                                                                                                                            null until the user has played or saved something
     */
    public function forUser(User $user): ?array
    {
        return Cache::remember(self::cacheKey($user), 300, fn () => $this->build($user));
    }

    /**
     * Songs to carry on with when the queue runs out, in random order: the listener's own taste plus
     * artists close to the last song. Guests and new accounts get the last song's genre and what is
     * popular here instead of a taste.
     *
     * @return list<Track>
     */
    public function keepPlaying(?User $user, ?Track $last, int $limit = 20): array
    {
        $taste = $user ? $this->forUser($user) : null;
        $related = $last?->artistId ? $this->deezer->relatedArtists($last->artistId, 10) : [];
        $artists = array_unique(array_filter([
            $last?->artistId,
            ...collect($related)->shuffle()->take(2)->pluck('id'),
            ...collect($taste['artists'] ?? [])->shuffle()->take(2)->pluck('id'),
        ]));

        $lists = array_map(fn ($id) => $this->deezer->artistTop($id, 10), $artists);
        if ($taste) {
            array_push($lists, $taste['forYou'], $taste['onRepeat']);
        } else {
            $genre = $last ? $this->deezer->genreOf($last) : null;
            array_push($lists, $this->trending->popular()['tracks'], $genre ? $this->deezer->chart(30, config("music.genres.$genre.1")) : []);
        }

        $pick = fn (array $tracks) => collect($tracks)->reject(fn (Track $t) => $t->id === $last?->id)
            ->unique('id')->shuffle()
            ->groupBy('artistName')->flatMap(fn ($songs) => $songs->take(3)) // no artist takes over
            ->shuffle()->take($limit)->values()->all();

        return $pick(array_merge(...array_values($lists))) ?: $pick($this->deezer->chart(50));
    }

    private function build(User $user): ?array
    {
        $artists = $this->taste->top($user, 'artist', 6);
        if ($artists->isEmpty()) {
            return null;
        }

        $genres = $this->taste->top($user, 'genre', 16)->pluck('ref')->all();

        return [
            'forYou' => $this->forYou($artists->take(5)->pluck('ref')->all(), $genres[0] ?? null),
            // "Often" means more than one play: a single play scores 3.
            'onRepeat' => $this->taste->top($user, 'track', 10, 5)
                ->map(fn (TasteSignal $s) => Track::fromSnapshot(['id' => $s->ref] + ($s->data ?? [])))->all(),
            'artists' => $this->similarArtists($user, $artists->take(3)->pluck('ref')->all()),
            'albums' => $this->taste->top($user, 'album', 12, 1.5)->map(fn (TasteSignal $s) => new Playlist(
                type: 'album', id: $s->ref, name: $s->data['name'] ?? '', owner: $s->data['owner'] ?? null,
                artwork: $s->data['artwork'] ?? null, year: $s->data['year'] ?? null, ownerId: $s->data['ownerId'] ?? null,
            ))->filter(fn (Playlist $p) => $p->name !== '')->values()->all(),
            'genres' => $genres,
            'because' => $artists->take(3)->map(fn (TasteSignal $s) => $s->data['name'] ?? null)->filter()->values()->all(),
        ];
    }

    /**
     * Top songs of the favourite artists, interleaved so no artist dominates,
     * plus some of the favourite genre's chart for discovery.
     *
     * @return list<Track>
     */
    private function forYou(array $artistIds, ?string $genre): array
    {
        $lists = array_map(fn ($id) => $this->deezer->artistTop($id, 8), $artistIds);
        if ($genre && ($genreId = config("music.genres.$genre.1"))) {
            $lists[] = $this->deezer->chart(10, $genreId);
        }

        $tracks = [];
        for ($i = 0; count($tracks) < 30 && $i < 10; $i++) {
            foreach ($lists as $list) {
                if (isset($list[$i])) {
                    $tracks[$list[$i]->id] ??= $list[$i];
                }
            }
        }

        return array_values(array_slice($tracks, 0, 30));
    }

    /** @return list<Artist> related to the favourites, minus artists the user already plays */
    private function similarArtists(User $user, array $artistIds): array
    {
        $known = $this->taste->top($user, 'artist', 50, 0)->pluck('ref')->flip();
        $found = [];
        foreach ($artistIds as $id) {
            foreach ($this->deezer->relatedArtists($id, 10) as $artist) {
                if (! $known->has($artist->id)) {
                    $found[$artist->id] ??= $artist;
                }
            }
        }

        return array_values(array_slice($found, 0, 12));
    }
}
