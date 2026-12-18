<?php

namespace App\Http\Controllers;

use App\Music\Deezer;
use App\Music\Taste;
use App\Music\Trending;
use App\Music\YouTubeMatcher;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

use function Illuminate\Support\defer; // explicit: Swoole also defines a global defer()

class PlayController extends Controller
{
    /** What the player should load: official YouTube videos in order, and Deezer's preview as fallback. */
    public function show(Request $request, Deezer $deezer, YouTubeMatcher $youtube, Taste $taste, Trending $trending, string $id): JsonResponse
    {
        $track = $deezer->track($id) ?? abort(404);

        // Every play is a click on this song: learn from it after the response is sent.
        $user = $request->user();
        $visitor = Trending::visitor($request);
        defer(function () use ($user, $track, $taste, $trending, $visitor) {
            $trending->record($track, 'play', $visitor);
            if ($user) {
                $taste->play($user, $track);
            }
        });

        return response()->json([
            'videos' => $youtube->videosFor($track),
            'preview' => $deezer->preview($id),
        ])->header('Cache-Control', 'no-store'); // every click must reach us: it is a play
    }

    /** The YouTube embed refused this video (owner blocks embedding), so stop offering it. */
    public function reject(Request $request, YouTubeMatcher $youtube, string $id): Response
    {
        $video = $request->validate(['video' => ['required', 'string', 'regex:/^[\w-]{11}$/']])['video'];
        $youtube->reject($id, $video);

        return response()->noContent();
    }
}
