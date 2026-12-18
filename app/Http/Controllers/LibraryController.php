<?php

namespace App\Http\Controllers;

use App\Music\Deezer;
use App\Music\Taste;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

use function Illuminate\Support\defer; // explicit: Swoole also defines a global defer()

class LibraryController extends Controller
{
    /** Save or remove a track from the signed-in user's library. */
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

        $saved->firstOrCreate(['external_id' => $id], [
            'title' => mb_substr($track->title, 0, 255),
            'artist_name' => mb_substr($track->artistName, 0, 255),
            'snapshot' => $track->toSnapshot(),
        ]);
        defer(fn () => $taste->save($request->user(), $track));

        return response()->json(['saved' => true]);
    }
}
