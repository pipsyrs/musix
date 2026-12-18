<?php

namespace App\Livewire\Pages;

use App\Livewire\Concerns\UsesMusic;
use App\Models\UserPlaylist;
use App\Models\UserPlaylistTrack;
use App\Music\PlaylistManager;
use Illuminate\Support\Facades\Gate;
use Livewire\Component;

/** A playlist the signed-in user made: play, rename, describe, remove songs, delete. */
class MyPlaylist extends Component
{
    use UsesMusic;

    public UserPlaylist $playlist;

    public bool $editing = false;

    public string $name = '';

    public string $description = '';

    public function mount(UserPlaylist $playlist): void
    {
        Gate::authorize('view', $playlist);
        $this->playlist = $playlist;
    }

    public function edit(): void
    {
        $this->name = $this->playlist->name;
        $this->description = (string) $this->playlist->description;
        $this->resetErrorBag();
        $this->editing = true;
    }

    public function save(PlaylistManager $manager): void
    {
        Gate::authorize('update', $this->playlist);
        $data = $this->validate(UserPlaylist::rules());

        $manager->update($this->playlist, $data['name'], $data['description']);
        $this->editing = false;
    }

    public function removeTrack(PlaylistManager $manager, string $id): void
    {
        Gate::authorize('update', $this->playlist);
        $manager->remove($this->playlist, $id);
    }

    public function delete(): void
    {
        Gate::authorize('delete', $this->playlist);
        $this->playlist->delete();

        $this->dispatch('toast', message: __('Playlist deleted.')); // shown by the player, which survives navigation
        $this->redirectRoute('library', navigate: true);
    }

    public function render()
    {
        Gate::authorize('view', $this->playlist);
        $tracks = $this->playlist->tracks()->get()->map(fn (UserPlaylistTrack $t) => $t->toTrack())->all();

        return $this->page(view('livewire.pages.my-playlist', [
            'tracks' => $tracks,
            'covers' => array_column($tracks, 'artwork'), // every song's cover, not only the stored few
        ]), $this->playlist->name);
    }
}
