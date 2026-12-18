<?php

namespace App\Livewire\Pages;

use App\Livewire\Concerns\UsesMusic;
use App\Models\SavedTrack;
use App\Music\Taste;
use Livewire\Component;
use Livewire\WithPagination;

class Library extends Component
{
    use UsesMusic, WithPagination;

    public bool $tasteReset = false;

    public function resetTaste(Taste $taste): void
    {
        $taste->forget(auth()->user());
        $this->tasteReset = true;
    }

    public function render()
    {
        $saved = auth()->user()->savedTracks()->latest()->paginate(50);

        return $this->page(view('livewire.pages.library', [
            'saved' => $saved,
            'tracks' => $saved->getCollection()->map(fn (SavedTrack $s) => $s->toTrack())->all(),
        ]), __('Your library'));
    }
}
