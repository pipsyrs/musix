<?php

namespace App\Livewire\Pages;

use App\Livewire\Concerns\UsesMusic;
use App\Models\SavedTrack;
use Livewire\Component;
use Livewire\WithPagination;

class Favorites extends Component
{
    use UsesMusic, WithPagination;

    /** The player keeps at most this many songs in its queue. */
    private const QUEUE_MAX = 300;

    public function render()
    {
        $favorites = auth()->user()->savedTracks()->latest();
        $saved = (clone $favorites)->paginate(50);

        return $this->page(view('livewire.pages.favorites', [
            'saved' => $saved,
            'tracks' => $saved->getCollection()->map(fn (SavedTrack $s) => $s->toTrack())->all(),
            // "Play all" starts from the newest favourite, whatever page is open.
            'queue' => $saved->total() ? (clone $favorites)->limit(self::QUEUE_MAX)->get()->map(fn (SavedTrack $s) => $s->toTrack())->all() : [],
        ]), __('Favorites'));
    }
}
