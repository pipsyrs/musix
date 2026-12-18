<?php

namespace App\Livewire\Pages;

use App\Livewire\Concerns\UsesMusic;
use Livewire\Component;

class ArtistShow extends Component
{
    use UsesMusic;

    public string $id;

    public function mount(string $id): void
    {
        $this->id = $id;
        $artist = $this->deezer()->artist($id) ?? abort(404);
        $this->taste()?->visitArtist(auth()->user(), $artist);
    }

    public function render()
    {
        $artist = $this->deezer()->artist($this->id) ?? abort(404);

        return $this->page(view('livewire.pages.artist-show', [
            'artist' => $artist,
            'tracks' => $this->deezer()->artistTop($this->id, 20),
            'albums' => $this->deezer()->artistAlbums($this->id, 24),
        ]), $artist->name, __('Top songs and albums by :artist.', ['artist' => $artist->name]), $artist->cover ?? $artist->avatar,
            ['@context' => 'https://schema.org', '@type' => 'MusicGroup', 'name' => $artist->name, 'url' => $artist->url()]);
    }
}
