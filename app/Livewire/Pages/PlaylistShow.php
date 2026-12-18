<?php

namespace App\Livewire\Pages;

use App\Livewire\Concerns\UsesMusic;
use App\Music\Data\Playlist;
use Livewire\Component;

/** Album and playlist pages share one layout. */
class PlaylistShow extends Component
{
    use UsesMusic;

    public string $id;

    public string $type;

    public function mount(string $id): void
    {
        $this->id = $id;
        $this->type = request()->routeIs('album.show') ? 'album' : 'playlist';
        $list = $this->list(); // 404 early
        if ($list->type === 'album') {
            $this->taste()?->visitAlbum(auth()->user(), $list);
        }
    }

    private function list(): Playlist
    {
        return ($this->type === 'album' ? $this->deezer()->album($this->id) : $this->deezer()->playlist($this->id)) ?? abort(404);
    }

    public function render()
    {
        $list = $this->list();

        return $this->page(view('livewire.pages.playlist-show', ['list' => $list]),
            $list->owner && $list->type === 'album' ? "{$list->name} - {$list->owner}" : $list->name,
            $list->description ?: ($list->type === 'album'
                ? __('Album :name by :artist, :count songs.', ['name' => $list->name, 'artist' => $list->owner, 'count' => $list->trackCount])
                : __('Playlist :name, :count songs.', ['name' => $list->name, 'count' => $list->trackCount])),
            $list->artwork,
            $list->type === 'album' ? ['@context' => 'https://schema.org', '@type' => 'MusicAlbum', 'name' => $list->name, 'url' => $list->url(), 'byArtist' => ['@type' => 'MusicGroup', 'name' => $list->owner]] : null);
    }
}
