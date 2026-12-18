<?php

namespace App\Livewire\Pages;

use App\Livewire\Concerns\UsesMusic;
use App\Music\Data\Track;
use Livewire\Component;

class TrackShow extends Component
{
    use UsesMusic;

    public string $id;

    public function mount(string $id): void
    {
        $this->id = $id;
        $this->trend($this->track(), 'click'); // also 404s early
    }

    private function track(): Track
    {
        return $this->deezer()->track($this->id) ?? abort(404);
    }

    public function render()
    {
        $track = $this->track();
        $more = $track->artistId ? self::without($this->deezer()->artistTop($track->artistId, 11), $track->id) : [];

        return $this->page(view('livewire.pages.track-show', [
            'track' => $track,
            'more' => array_slice($more, 0, 10),
        ]), "{$track->title} - {$track->artistName}",
            $track->albumTitle
                ? __('Listen to :title by :artist from the album :album.', ['title' => $track->title, 'artist' => $track->artistName, 'album' => $track->albumTitle])
                : __('Listen to :title by :artist.', ['title' => $track->title, 'artist' => $track->artistName]),
            $track->artworkLarge,
            array_filter([
                '@context' => 'https://schema.org',
                '@type' => 'MusicRecording',
                'name' => $track->title,
                'url' => $track->url(),
                'byArtist' => ['@type' => 'MusicGroup', 'name' => $track->artistName],
                'inAlbum' => $track->albumTitle ? ['@type' => 'MusicAlbum', 'name' => $track->albumTitle] : null,
                'duration' => 'PT'.intdiv($track->duration, 60).'M'.($track->duration % 60).'S',
                'image' => $track->artworkLarge,
            ]));
    }
}
