<?php

namespace App\Livewire\Concerns;

use App\Music\Data\Track;
use App\Music\Deezer;
use App\Music\Taste;
use Illuminate\Contracts\View\View;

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

    /** @return array<string, string> genres, the signed-in user's favourites first */
    protected function genresByTaste(): array
    {
        $genres = self::genres();
        $favourites = auth()->check() ? app(Taste::class)->top(auth()->user(), 'genre', count($genres))->pluck('ref')->all() : [];

        // Favourite slugs first (in their order), then the rest; labels come from $genres.
        return array_replace(array_intersect_key(array_flip($favourites), $genres), $genres);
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
