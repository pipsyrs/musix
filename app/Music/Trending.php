<?php

namespace App\Music;

use App\Models\TrackStat;
use App\Music\Data\Artist;
use App\Music\Data\Playlist;
use App\Music\Data\Track;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Lottery;
use InvalidArgumentException;

/**
 * What the whole site listens to: every visitor's plays, searches and song-page opens,
 * one decaying score per song (half-life: config music.trending.half_life_days).
 */
class Trending
{
    private const COLUMNS = ['play' => 'plays', 'search' => 'searches', 'click' => 'clicks'];

    private const GENRES_KEY = 'trending:genres';

    private const POPULAR_KEY = 'trending:popular';

    public function __construct(private Deezer $deezer) {}

    /** Who counts once: the account, or the network for guests. */
    public static function visitor(Request $request): string
    {
        return $request->user() ? 'u:'.$request->user()->id : 'ip:'.$request->ip();
    }

    /** Counts once per visitor, song and action in the dedupe window, so refreshing adds nothing. */
    public function record(Track $track, string $action, string $visitor): void
    {
        $column = self::COLUMNS[$action] ?? throw new InvalidArgumentException("Unknown action [$action].");
        $ttl = 60 * max(1, (int) config('music.trending.dedupe_minutes', 30));

        if (Cache::add("trending:seen:$action:".sha1($visitor).":{$track->id}", true, $ttl)) {
            $this->bump($track, $column, (float) config("music.trending.weights.$action", 1));
        }
    }

    /**
     * Most popular songs now, best first.
     *
     * @return Collection<int, TrackStat> each with `strength`, the decayed score now
     */
    public function top(?string $genre, int $limit): Collection
    {
        return $this->strongest(TrackStat::query()->when($genre, fn ($q) => $q->where('genre', $genre)), max($limit * 3, 30))
            ->take($limit);
    }

    /**
     * What listeners here play the most now, best first (cached for a few minutes). Only songs that
     * were really played count: a search or a page open alone does not make a song popular.
     *
     * @return array{tracks: list<Track>, artists: list<Artist>, albums: list<Playlist>}
     */
    public function popular(): array
    {
        return Cache::remember(self::POPULAR_KEY, 300, function () {
            $stats = $this->strongest(TrackStat::where('plays', '>', 0)->where('last_at', '>=', now()->subDays(60)), 500);

            return [
                'tracks' => $stats->map(fn (TrackStat $s) => $s->toTrack())
                    ->unique(fn (Track $t) => $t->isrc ?? $t->id)->take(20)->values()->all(),
                'artists' => $this->ranked($stats, 'artistId', 12)->map(fn (Collection $songs, $id) => new Artist(
                    id: (string) $id,
                    name: $songs[0]->snapshot['artistName'] ?? '',
                    // Songs counted before avatars were stored show their cover instead.
                    avatar: $songs->pluck('snapshot.artistAvatar')->filter()->first() ?? $songs[0]->snapshot['artwork'] ?? null,
                ))->values()->all(),
                'albums' => $this->ranked($stats, 'albumId', 12)->map(fn (Collection $songs, $id) => new Playlist(
                    type: 'album',
                    id: (string) $id,
                    name: $songs[0]->snapshot['albumTitle'] ?? $songs[0]->snapshot['title'] ?? '',
                    owner: $songs[0]->snapshot['artistName'] ?? null,
                    artwork: $songs[0]->snapshot['artworkLarge'] ?? $songs[0]->snapshot['artwork'] ?? null,
                    year: $songs[0]->snapshot['albumYear'] ?? null,
                    ownerId: $songs[0]->snapshot['artistId'] ?? null,
                    recordType: $songs[0]->snapshot['albumType'] ?? null,
                ))->values()->all(),
            ];
        });
    }

    /**
     * A song for the spotlight, drawn at random and weighted by popularity, so it changes on
     * every visit and the most played songs come up most often. Chart songs fill the draw
     * while the site has little history.
     *
     * @param  list<Track>  $chart  fallback candidates, best first
     * @param  list<array{0: Track, 1: float}>  $personal  the visitor's own favourites and their weight
     * @return array{track: Track, popular: bool, queue: list<Track>}|null
     */
    public function spotlight(?string $genre, array $chart, array $personal = []): ?array
    {
        /** @var array<string, array{track: Track, weight: float, popular: bool}> $pool */
        $pool = [];
        $add = function (Track $track, float $weight, bool $popular) use (&$pool) {
            $pool[$track->id] ??= ['track' => $track, 'weight' => 0.0, 'popular' => $popular];
            $pool[$track->id]['weight'] += $weight;
            $pool[$track->id]['popular'] = $pool[$track->id]['popular'] || $popular;
        };

        foreach ($this->top($genre, 20) as $stat) {
            $add($stat->toTrack(), $stat->strength, true);
        }
        foreach ($personal as [$track, $weight]) {
            $add($track, $weight, true);
        }
        if (count($pool) < 8) {
            $base = $pool ? min(array_column($pool, 'weight')) : 1.0;
            foreach (array_slice($chart, 0, 10) as $track) {
                $add($track, $base, false);
            }
        }
        if (! $pool) {
            return null;
        }

        $picked = $this->draw($pool);
        uasort($pool, fn ($a, $b) => $b['weight'] <=> $a['weight']);
        $rest = array_values(array_map(fn ($c) => $c['track'], array_diff_key($pool, [$picked => true])));

        return [
            'track' => $pool[$picked]['track'],
            'popular' => $pool[$picked]['popular'],
            'queue' => [$pool[$picked]['track'], ...$rest],
        ];
    }

    /** @return list<string> genre slugs, most listened to first (cached for a few minutes) */
    public function genres(): array
    {
        return Cache::remember(self::GENRES_KEY, 600, fn () => TrackStat::query()
            ->whereNotNull('genre')->where('last_at', '>=', now()->subDays(60))
            ->selectRaw('genre, SUM(score) AS total')->groupBy('genre')->orderByDesc('total')
            ->pluck('genre')->all());
    }

    /** @return Collection<int, TrackStat> the `$rows` highest scores, ordered by `strength` */
    private function strongest(Builder $query, int $rows): Collection
    {
        return $query->orderByDesc('score')->limit($rows)->get()
            ->each(fn (TrackStat $s) => $s->strength = $this->decayed($s))
            ->filter(fn (TrackStat $s) => $s->strength >= 0.5)
            ->sortByDesc('strength')->values();
    }

    /**
     * Songs grouped by an id in their snapshot, the group with the highest total first.
     *
     * @param  Collection<int, TrackStat>  $stats
     * @return Collection<array-key, Collection<int, TrackStat>>
     */
    private function ranked(Collection $stats, string $key, int $limit): Collection
    {
        return $stats->filter(fn (TrackStat $s) => ! empty($s->snapshot[$key]))
            ->groupBy(fn (TrackStat $s) => $s->snapshot[$key])
            ->sortByDesc(fn (Collection $songs) => $songs->sum('strength'))
            ->take($limit);
    }

    /** @param array<string, array{weight: float}> $pool */
    private function draw(array $pool): string
    {
        $tickets = array_map(fn ($c) => max(1, (int) round($c['weight'] * 100)), $pool);
        $ticket = random_int(1, array_sum($tickets));
        foreach ($tickets as $id => $count) {
            if (($ticket -= $count) <= 0) {
                return (string) $id;
            }
        }

        return (string) array_key_first($pool);
    }

    private function bump(Track $track, string $column, float $weight, bool $retry = true): void
    {
        $stat = TrackStat::firstOrNew(['track_id' => $track->id]);
        $stat->score = ($stat->exists ? $this->decayed($stat) : 0) + $weight;
        $stat->{$column} = (int) $stat->{$column} + 1;
        $album = $track->albumId ? $this->deezer->album($track->albumId) : null;
        // Extras for the popular shelves, so the home page needs no API call; known ones survive an outage.
        $stat->snapshot = $track->toSnapshot() + array_filter([
            'artistAvatar' => $track->artistId ? $this->deezer->artist($track->artistId)?->avatar : null,
            'albumYear' => $album?->year,
            'albumType' => $album?->recordType ?? null,
        ]) + ($stat->snapshot ?? []);
        $stat->genre ??= Deezer::genreSlug($album?->genreId);
        $stat->last_at = now();

        try {
            $stat->save();
        } catch (UniqueConstraintViolationException) {
            // Two requests created the same row at once: add to the one that won.
            if ($retry) {
                $this->bump($track, $column, $weight, false);
            }

            return;
        }

        Lottery::odds(1, 50)->winner(fn () => $this->prune())->choose();
    }

    private function decayed(TrackStat $stat): float
    {
        $days = max(0, $stat->last_at->diffInSeconds(now())) / 86400;

        return $stat->score * 0.5 ** ($days / max(1, (int) config('music.trending.half_life_days', 7)));
    }

    /** Keeps the strongest `max_rows` songs. */
    private function prune(): void
    {
        $stale = TrackStat::orderByDesc('score')->skip((int) config('music.trending.max_rows', 5000))->take(1000)->pluck('track_id');

        if ($stale->isNotEmpty()) {
            TrackStat::whereIn('track_id', $stale)->delete();
        }
    }
}
