<?php

namespace App\Livewire\Pages;

use App\Livewire\Concerns\UsesMusic;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Url;
use Livewire\Component;

class Search extends Component
{
    use UsesMusic;

    #[Url(except: '')]
    public string $q = '';

    public function render()
    {
        $query = trim(preg_replace('/\s+/', ' ', mb_substr($this->q, 0, config('music.search.max_length'))));
        $results = null;
        $throttled = false;

        if (mb_strlen($query) >= config('music.search.min_length')) {
            $key = 'search:'.(auth()->id() ?: request()->ip());
            $throttled = ! RateLimiter::attempt($key, config('music.search.rate_limit'), fn () => true, 60);

            if (! $throttled) {
                $results = [
                    'tracks' => $this->deezer()->searchTracks($query, 25),
                    'artists' => $this->deezer()->searchArtists($query, 8),
                    'albums' => $this->deezer()->searchAlbums($query, 10),
                ];
                $this->taste()?->search(auth()->user(), $query, $results['artists'], $results['tracks']);
                if ($top = $results['tracks'][0] ?? null) {
                    $this->trend($top, 'search'); // the best match is the song people look for
                }
            }
        }

        return $this->page(view('livewire.pages.search', [
            'query' => $query,
            'results' => $results,
            'throttled' => $throttled,
            'genres' => $this->genresByTaste(),
        ]), $query !== '' ? __('Search ":query"', ['query' => $query]) : __('Search music'), __('Search official songs, artists and albums.'));
    }
}
