<?php

namespace App\Livewire\Concerns;

use App\Music\Data\Track;
use App\Music\Deezer;
use App\Music\Taste;
use App\Music\Trending;
use Illuminate\Contracts\View\View;

use function Illuminate\Support\defer; // explicit: Swoole also defines a global defer()

trait UsesMusic
{
    protected function deezer(): Deezer
    {
        return app(Deezer::class);
    }

    protected function pageSize(): int
    {
        return max(6, min(100, (int) config('music.page_size', 30)));
    }

    /** Taste tracking for the signed-in user; null for guests. */
    protected function taste(): ?Taste
    {
        return auth()->check() ? app(Taste::class) : null;
    }

    /** @return array<string, string> slug => translated label */
    public static function genres(): array
    {
        return array_map(fn ($g) => __($g[0]), config('music.genres', []));
    }

    /**
     * Genres in the same order of preference as songs: the signed-in user's favourites first,
     * then what the whole site plays most, then the rest.
     *
     * @return array<string, string>
     */
    protected function genresByTaste(): array
    {
        $genres = self::genres();
        $favourites = auth()->check() ? app(Taste::class)->top(auth()->user(), 'genre', count($genres))->pluck('ref')->all() : [];
        $order = array_unique([...$favourites, ...app(Trending::class)->genres()]);

        // Ordered slugs first, then the rest; labels come from $genres.
        return array_replace(array_intersect_key(array_flip($order), $genres), $genres);
    }

    /**
     * The spotlight song (see Trending::spotlight). On the home page the visitor's own
     * favourite songs join the draw.
     *
     * @param  list<Track>  $chart
     */
    protected function spotlight(?string $genre, array $chart): ?array
    {
        $personal = $genre === null && auth()->check()
            ? app(Taste::class)->top(auth()->user(), 'track', 10, 1.5)
                ->map(fn ($s) => [Track::fromSnapshot(['id' => $s->ref] + ($s->data ?? [])), $s->strength])->all()
            : [];

        return app(Trending::class)->spotlight($genre, $chart, $personal);
    }

    /** Counts a song for the site-wide spotlight, after the response is sent. */
    protected function trend(Track $track, string $action): void
    {
        $trending = app(Trending::class);
        $visitor = Trending::visitor(request());
        defer(fn () => $trending->record($track, $action, $visitor));
    }

    /** Attach SEO data to a full-page view. */
    protected function page(View $view, string $title, ?string $description = null, ?string $image = null, ?array $jsonLd = null): View
    {
        return $view->title($title)->layoutData(array_filter([
            'description' => $description ? mb_strimwidth(preg_replace('/\s+/', ' ', $description), 0, 160, '…') : null,
            'image' => $image,
            'jsonLd' => $jsonLd,
        ]));
    }

    /** @param list<Track> $tracks */
    protected static function without(array $tracks, string $id): array
    {
        return array_values(array_filter($tracks, fn (Track $t) => $t->id !== $id));
    }
}
