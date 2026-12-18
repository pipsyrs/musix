<?php

namespace App\Http\Controllers;

use App\Models\SavedTrack;
use App\Music\Deezer;
use App\Music\Taste;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

use function Illuminate\Support\defer; // explicit: Swoole also defines a global defer()

class LibraryController extends Controller
{
    /** Add or remove a song from the signed-in user's favourites. */
    public function toggle(Request $request, Deezer $deezer, Taste $taste, string $id): JsonResponse
    {
        $saved = $request->user()->savedTracks();

        if ($existing = (clone $saved)->where('external_id', $id)->first()) {
            $existing->delete();

            return response()->json(['saved' => false]);
        }

        if ((clone $saved)->count() >= config('music.library.max_tracks')) {
            return response()->json(['message' => __('Your library is full. Remove a song to save a new one.')], 422);
        }

        // Metadata comes from Deezer, never from the client: it only sends an id.
        $track = $deezer->track($id) ?? abort(404, __('Song not found.'));

        $saved->firstOrCreate(['external_id' => $id], SavedTrack::attributesFor($track));
        defer(fn () => $taste->save($request->user(), $track));

        return response()->json(['saved' => true]);
    }
}
