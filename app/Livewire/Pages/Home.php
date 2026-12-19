<?php

namespace App\Livewire\Pages;

use App\Livewire\Concerns\UsesMusic;
use App\Music\Recommender;
use App\Music\Trending;
use Livewire\Component;

class Home extends Component
{
    use UsesMusic;

    public function render()
    {
        $deezer = $this->deezer();
        $featured = ($id = config('music.deezer.featured_playlist')) ? $deezer->playlist((string) $id) : null;
        $featuredTracks = array_slice($featured?->tracks ?? [], 0, $this->pageSize());
        $chart = $deezer->chart($this->pageSize());

        return $this->page(view('livewire.pages.home', [
            // A different popular song on every visit, not always the chart's number one.
            'spotlight' => $this->spotlight(null, $featuredTracks ?: $chart),
            'popular' => app(Trending::class)->popular(),
            'featured' => $featured,
            'featuredTracks' => $featuredTracks,
            'chart' => $chart,
            'artists' => $deezer->chartArtists(12),
            'albums' => $deezer->chartAlbums(12),
            'playlists' => $deezer->chartPlaylists(12),
            'genres' => $this->genresByTaste(),
            'reco' => auth()->check() ? app(Recommender::class)->forUser(auth()->user()) : null,
        ]), config('app.name').' - '.__('official songs from the original artists'),
            __('Official charts, albums and favourite artists. Play full songs from official releases, free.'));
    }
}
