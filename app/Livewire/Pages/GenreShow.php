<?php

namespace App\Livewire\Pages;

use App\Livewire\Concerns\UsesMusic;
use Livewire\Component;

class GenreShow extends Component
{
    use UsesMusic;

    public string $genre;

    public function mount(string $genre): void
    {
        abort_unless(array_key_exists($genre, config('music.genres')), 404);
        $this->genre = $genre;
        $this->taste()?->visitGenre(auth()->user(), $genre);
    }

    public function render()
    {
        [$label, $genreId] = config("music.genres.{$this->genre}");
        $label = __($label);

        $tracks = $this->deezer()->chart($this->pageSize(), $genreId);

        return $this->page(view('livewire.pages.genre-show', [
            'label' => $label,
            'spotlight' => $this->spotlight($this->genre, $tracks),
            'tracks' => $tracks,
            'artists' => $this->deezer()->chartArtists(10, $genreId),
            'genres' => $this->genresByTaste(),
        ]), __(':genre music', ['genre' => $label]), __('The most popular :genre songs right now, from official releases.', ['genre' => $label]));
    }
}
