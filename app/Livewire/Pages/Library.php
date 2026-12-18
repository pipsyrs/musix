<?php

namespace App\Livewire\Pages;

use App\Livewire\Concerns\UsesMusic;
use App\Models\SavedTrack;
use App\Models\UserPlaylist;
use App\Music\PlaylistManager;
use Livewire\Component;

/** The user's collection: favourites and their own playlists. */
class Library extends Component
{
    use UsesMusic;

    public string $name = '';

    public function createPlaylist(PlaylistManager $manager): void
    {
        $this->name = trim($this->name);
        $data = $this->validate(['name' => UserPlaylist::rules()['name']]);

        $playlist = $manager->create(auth()->user(), $data['name']);
        $this->redirect($playlist->url(), navigate: true);
    }

    public function render()
    {
        $user = auth()->user();
        $favorites = $user->savedTracks();

        return $this->page(view('livewire.pages.library', [
            'favoriteCount' => (clone $favorites)->count(),
            // Random covers from recent favourites, like the playlists (see x-cover-mosaic).
            'favoriteCovers' => (clone $favorites)->latest()->limit(50)->get()
                ->map(fn (SavedTrack $s) => $s->toTrack()->artwork)->filter()->unique()->values()->all(),
            'playlists' => $user->playlists()->withCount('tracks')->latest('updated_at')->get(),
        ]), __('Your library'));
    }
}
