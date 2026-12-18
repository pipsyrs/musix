<?php

namespace App\Http\Controllers;

use App\Models\UserPlaylist;
use App\Music\Deezer;
use App\Music\PlaylistManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** JSON endpoints for the "Add to playlist" picker. Pages live in App\Livewire\Pages. */
class PlaylistController extends Controller
{
    /** The user's playlists, each marked when it already holds `?track=`. */
    public function index(Request $request): JsonResponse
    {
        $track = $request->query('track');
        $track = is_string($track) && Deezer::validId($track) ? $track : null;

        $playlists = $request->user()->playlists()->latest('updated_at')->withCount('tracks')
            ->when($track, fn ($q) => $q->withExists(['tracks as contains' => fn ($t) => $t->where('external_id', $track)]))
            ->get();

        return response()->json(['playlists' => $playlists->map(fn (UserPlaylist $p) => $this->present($p))]);
    }

    /** Creates a playlist, optionally with a first song. */
    public function store(Request $request, Deezer $deezer, PlaylistManager $manager): JsonResponse
    {
        $data = $request->validate(UserPlaylist::rules() + ['track' => ['nullable', 'string', 'regex:/^\d{1,20}$/']]);
        $track = isset($data['track']) ? ($deezer->track($data['track']) ?? abort(404, __('Song not found.'))) : null;

        $playlist = $manager->create($request->user(), $data['name'], $data['description'] ?? null);
        if ($track) {
            $manager->add($playlist, $track);
        }
        $playlist->loadCount('tracks')->setAttribute('contains', (bool) $track);

        return response()->json(['playlist' => $this->present($playlist)], 201);
    }

    public function add(Request $request, Deezer $deezer, PlaylistManager $manager, UserPlaylist $playlist, string $id): JsonResponse
    {
        Gate::authorize('update', $playlist);
        // Metadata comes from Deezer, never from the client: it only sends an id.
        $track = $deezer->track($id) ?? abort(404, __('Song not found.'));

        $added = $manager->add($playlist, $track);

        return response()->json(['added' => $added, 'count' => $playlist->tracks()->count()]);
    }

    public function remove(Request $request, PlaylistManager $manager, UserPlaylist $playlist, string $id): JsonResponse
    {
        Gate::authorize('update', $playlist);
        $manager->remove($playlist, $id);

        return response()->json(['removed' => true, 'count' => $playlist->tracks()->count()]);
    }

    private function present(UserPlaylist $playlist): array
    {
        return [
            'id' => $playlist->id,
            'name' => $playlist->name,
            'count' => (int) $playlist->tracks_count,
            'contains' => (bool) $playlist->getAttribute('contains'),
            'url' => $playlist->url(),
        ];
    }
}
