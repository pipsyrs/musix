<?php

namespace App\Http\Controllers;

use App\Music\Deezer;
use App\Music\LyricsService;
use Illuminate\Http\JsonResponse;

class LyricsController extends Controller
{
    public function __invoke(Deezer $deezer, LyricsService $lyrics, string $id): JsonResponse
    {
        $track = $deezer->track($id) ?? abort(404);

        return response()->json($lyrics->forTrack($track))->setPublic()->setMaxAge(3600);
    }
}
