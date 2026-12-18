<?php

namespace Tests\Support;

use Illuminate\Support\Facades\Http;

trait FakesMusic
{
    protected function deezerTrack(array $overrides = []): array
    {
        return array_replace_recursive([
            'id' => 3135556,
            'readable' => true,
            'title' => 'Harder, Better, Faster, Stronger',
            'duration' => 224,
            'explicit_lyrics' => false,
            'isrc' => 'GBDUW0000059',
            'preview' => 'https://cdnt-preview.dzcdn.net/api/1/1/a/b/c.mp3?hdnea=exp=1',
            'artist' => ['id' => 27, 'name' => 'Daft Punk'],
            'album' => ['id' => 302127, 'title' => 'Discovery', 'cover_medium' => 'https://cdn-images.dzcdn.net/images/cover/x/250x250.jpg', 'cover_xl' => 'https://cdn-images.dzcdn.net/images/cover/x/1000x1000.jpg'],
        ], $overrides);
    }

    protected function fakeMusic(array $extra = []): void
    {
        Http::fake($extra + [
            'api.deezer.com/chart/*/tracks*' => Http::response(['data' => [
                $this->deezerTrack(),
                $this->deezerTrack(['id' => 111, 'readable' => false, 'title' => 'Not available']),
                $this->deezerTrack(['id' => 222, 'title' => '<script>alert(1)</script>', 'album' => ['cover_medium' => 'javascript:alert(1)']]),
            ]]),
            'api.deezer.com/chart/*/artists*' => Http::response(['data' => [['id' => 27, 'name' => 'Daft Punk', 'picture_medium' => 'https://cdn-images.dzcdn.net/a.jpg']]]),
            'api.deezer.com/chart/*/albums*' => Http::response(['data' => [['id' => 302127, 'title' => 'Discovery', 'artist' => ['id' => 27, 'name' => 'Daft Punk']]]]),
            'api.deezer.com/chart/*/playlists*' => Http::response(['data' => [['id' => 908622995, 'title' => 'Hits Hari Ini', 'nb_tracks' => 50, 'user' => ['name' => 'Deezer']]]]),
            'api.deezer.com/playlist/*' => Http::response(['id' => 1116188761, 'title' => 'Top Indonesia', 'nb_tracks' => 1, 'tracks' => ['data' => [$this->deezerTrack()]]]),
            'api.deezer.com/search/artist*' => Http::response(['data' => [['id' => 27, 'name' => 'Daft Punk']]]),
            'api.deezer.com/search/album*' => Http::response(['data' => [['id' => 302127, 'title' => 'Discovery', 'artist' => ['name' => 'Daft Punk']]]]),
            'api.deezer.com/search*' => Http::response(['data' => [$this->deezerTrack()]]),
            'api.deezer.com/track/3135556' => Http::response($this->deezerTrack()),
            'api.deezer.com/track/*' => Http::response(['error' => ['type' => 'DataException', 'message' => 'no data', 'code' => 800]]),
            'api.deezer.com/artist/27/top*' => Http::response(['data' => [$this->deezerTrack(), $this->deezerTrack(['id' => 3135553, 'title' => 'One More Time'])]]),
            'api.deezer.com/artist/27/albums*' => Http::response(['data' => [['id' => 302127, 'title' => 'Discovery', 'release_date' => '2001-03-07']]]),
            'api.deezer.com/artist/27/related*' => Http::response(['data' => [['id' => 27, 'name' => 'Daft Punk'], ['id' => 4050, 'name' => 'Justice', 'picture_medium' => 'https://cdn-images.dzcdn.net/j.jpg']]]),
            'api.deezer.com/artist/27' => Http::response(['id' => 27, 'name' => 'Daft Punk', 'nb_fan' => 4000000, 'nb_album' => 30]),
            'api.deezer.com/album/302127' => Http::response(['id' => 302127, 'title' => 'Discovery', 'cover_big' => 'https://cdn-images.dzcdn.net/b.jpg', 'release_date' => '2001-03-07', 'genre_id' => 113,
                'artist' => ['id' => 27, 'name' => 'Daft Punk'], 'tracks' => ['data' => [array_diff_key($this->deezerTrack(), ['album' => 1])]]]),
            'lrclib.net/*' => Http::response([['trackName' => 'Harder, Better, Faster, Stronger', 'duration' => 225, 'instrumental' => false, 'syncedLyrics' => "[00:01.50] Work it\n[00:04.00] Make it", 'plainLyrics' => "Work it\nMake it"]]),
        ]);
    }

    protected function youtubeVideo(string $id, string $title, string $channel, string $duration, bool $licensed = false): array
    {
        return ['id' => $id, 'snippet' => ['title' => $title, 'channelTitle' => $channel], 'contentDetails' => ['duration' => $duration, 'licensedContent' => $licensed], 'status' => ['embeddable' => true, 'privacyStatus' => 'public']];
    }
}
