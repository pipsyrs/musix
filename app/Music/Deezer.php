<?php

namespace App\Music;

use App\Music\Data\Artist;
use App\Music\Data\Playlist;
use App\Music\Data\Track;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Official catalogue from Deezer's public API (free, keyless).
 * https://developers.deezer.com/api
 *
 * Every method returns an empty result instead of throwing when the API fails,
 * and failures are never cached, so a short outage heals on the next request.
 */
class Deezer
{
    // ---------- Charts ----------

    /** @return list<Track> */
    public function chart(int $limit, int $genreId = 0): array
    {
        return $this->remember("chart:$genreId:$limit", 'lists', fn () => $this->tracks($this->get("/chart/$genreId/tracks", ['limit' => $limit]))) ?? [];
    }

    /** @return list<Playlist> */
    public function chartPlaylists(int $limit): array
    {
        return $this->remember("chart-playlists:$limit", 'lists', fn () => $this->map($this->get('/chart/0/playlists', ['limit' => $limit]), $this->mapPlaylist(...))) ?? [];
    }

    /** @return list<Playlist> */
    public function chartAlbums(int $limit): array
    {
        return $this->remember("chart-albums:$limit", 'lists', fn () => $this->map($this->get('/chart/0/albums', ['limit' => $limit]), $this->mapAlbum(...))) ?? [];
    }

    /** @return list<Artist> */
    public function chartArtists(int $limit, int $genreId = 0): array
    {
        return $this->remember("chart-artists:$genreId:$limit", 'lists', fn () => $this->map($this->get("/chart/$genreId/artists", ['limit' => $limit]), $this->mapArtist(...))) ?? [];
    }

    // ---------- Search ----------

    /** @return list<Track> */
    public function searchTracks(string $query, int $limit): array
    {
        return $this->remember('search:'.md5("$query|$limit"), 'search', fn () => $this->tracks($this->get('/search', ['q' => $query, 'limit' => $limit]))) ?? [];
    }

    /** @return list<Artist> */
    public function searchArtists(string $query, int $limit): array
    {
        return $this->remember('search-artists:'.md5("$query|$limit"), 'search', fn () => $this->map($this->get('/search/artist', ['q' => $query, 'limit' => $limit]), $this->mapArtist(...))) ?? [];
    }

    /** @return list<Playlist> */
    public function searchAlbums(string $query, int $limit): array
    {
        return $this->remember('search-albums:'.md5("$query|$limit"), 'search', fn () => $this->map($this->get('/search/album', ['q' => $query, 'limit' => $limit]), $this->mapAlbum(...))) ?? [];
    }

    // ---------- Entities ----------

    public function track(string $id): ?Track
    {
        if (! self::validId($id)) {
            return null;
        }

        return $this->remember("track:$id", 'entity', fn () => $this->mapTrack($this->get("/track/$id")));
    }

    /** Preview URLs are signed and expire, so they are cached only briefly. */
    public function preview(string $id): ?string
    {
        if (! self::validId($id)) {
            return null;
        }

        return Cache::remember("deezer:preview:$id", 300, function () use ($id) {
            $preview = $this->get("/track/$id")['preview'] ?? null;

            return is_string($preview) && str_starts_with($preview, 'https://') ? $preview : null;
        });
    }

    public function artist(string $id): ?Artist
    {
        return self::validId($id) ? $this->remember("artist:$id", 'entity', fn () => $this->mapArtist($this->get("/artist/$id"))) : null;
    }

    /** @return list<Track> */
    public function artistTop(string $id, int $limit): array
    {
        return self::validId($id) ? ($this->remember("artist-top:$id:$limit", 'lists', fn () => $this->tracks($this->get("/artist/$id/top", ['limit' => $limit]))) ?? []) : [];
    }

    /** @return list<Playlist> */
    public function artistAlbums(string $id, int $limit): array
    {
        return self::validId($id) ? ($this->remember("artist-albums:$id:$limit", 'entity', fn () => $this->map($this->get("/artist/$id/albums", ['limit' => $limit]), $this->mapAlbum(...))) ?? []) : [];
    }

    /** @return list<Artist> */
    public function relatedArtists(string $id, int $limit): array
    {
        return self::validId($id) ? ($this->remember("artist-related:$id:$limit", 'entity', fn () => $this->map($this->get("/artist/$id/related", ['limit' => $limit]), $this->mapArtist(...))) ?? []) : [];
    }

    /** Our genre slug for a track. The genre lives on its album, cached for hours. */
    public function genreOf(Track $track): ?string
    {
        return $track->albumId ? self::genreSlug($this->album($track->albumId)?->genreId) : null;
    }

    /** Our genre slug (config music.genres) for a Deezer genre id. */
    public static function genreSlug(?int $genreId): ?string
    {
        foreach (config('music.genres', []) as $slug => [, $id]) {
            if ($id === $genreId) {
                return $slug;
            }
        }

        return null;
    }

    public function album(string $id): ?Playlist
    {
        return self::validId($id) ? $this->remember("album:$id", 'entity', function () use ($id) {
            $json = $this->get("/album/$id");
            $album = $this->mapAlbum($json);

            // Album tracks omit their own album/cover: inherit them from the album.
            return $album?->withTracks($this->map($json['tracks'] ?? null, fn ($t) => $this->mapTrack(
                is_array($t) ? $t + ['album' => ['id' => $id, 'title' => $album->name] + ($json ?? [])] : null
            )));
        }) : null;
    }

    public function playlist(string $id): ?Playlist
    {
        return self::validId($id) ? $this->remember("playlist:$id", 'lists', function () use ($id) {
            $json = $this->get("/playlist/$id");

            return $this->mapPlaylist($json)?->withTracks($this->tracks($json['tracks'] ?? null) ?? []);
        }) : null;
    }

    public static function validId(string $id): bool
    {
        return $id !== '' && strlen($id) <= 20 && ctype_digit($id);
    }

    // ---------- HTTP & cache ----------

    /** Decoded JSON, or null when the request failed (Deezer reports errors with HTTP 200). */
    private function get(string $path, array $query = []): ?array
    {
        try {
            $response = Http::baseUrl(config('music.deezer.base_url'))
                ->acceptJson()
                ->timeout((int) config('music.http.timeout', 8))
                ->connectTimeout(4)
                ->retry((int) config('music.http.retries', 1) + 1, 200, throw: false)
                ->get($path, $query);

            $json = $response->json();

            if (! $response->successful() || ! is_array($json) || isset($json['error'])) {
                if (($json['error']['code'] ?? null) !== 800) { // 800 = "no data", a normal 404
                    Log::warning('Deezer request failed', ['path' => $path, 'status' => $response->status(), 'error' => $json['error'] ?? null]);
                }

                return null;
            }

            return $json;
        } catch (Throwable $e) {
            Log::warning('Deezer unreachable', ['path' => $path, 'error' => $e->getMessage()]);

            return null;
        }
    }

    private function remember(string $key, string $ttl, callable $resolve): mixed
    {
        $key = "deezer:v2:$key"; // v2: Track gained `isrc`, older cached objects lack it

        if (Cache::has($key)) {
            return Cache::get($key);
        }

        $value = $resolve();
        if ($value !== null) {
            Cache::put($key, $value, (int) config("music.cache.{$ttl}_ttl", 900));
        }

        return $value;
    }

    // ---------- Mapping ----------

    /** @return list<Track>|null */
    private function tracks(?array $json): ?array
    {
        return $this->map($json, $this->mapTrack(...));
    }

    /** Map a {"data": [...]} list, dropping rejected items. Null when the request failed. */
    private function map(?array $json, callable $mapper): ?array
    {
        if ($json === null) {
            return null;
        }

        return array_values(array_filter(array_map($mapper, $json['data'] ?? []), fn ($v) => $v !== null));
    }

    private function mapTrack(mixed $t): ?Track
    {
        if (! is_array($t) || ! self::validId((string) ($t['id'] ?? '')) || ($t['readable'] ?? true) === false || ! $this->str($t['title'] ?? null)) {
            return null;
        }

        return new Track(
            id: (string) $t['id'],
            title: $this->str($t['title']),
            artistName: $this->str($t['artist']['name'] ?? null) ?? 'Unknown artist',
            artistId: $this->id($t['artist']['id'] ?? null),
            albumId: $this->id($t['album']['id'] ?? null),
            albumTitle: $this->str($t['album']['title'] ?? null),
            artwork: $this->url($t['album']['cover_medium'] ?? null),
            artworkLarge: $this->url($t['album']['cover_xl'] ?? $t['album']['cover_big'] ?? null),
            duration: (int) ($t['duration'] ?? 0),
            explicit: (bool) ($t['explicit_lyrics'] ?? false),
            isrc: $this->isrc($t['isrc'] ?? null),
        );
    }

    private function mapArtist(mixed $a): ?Artist
    {
        if (! is_array($a) || ! ($id = $this->id($a['id'] ?? null)) || ! ($name = $this->str($a['name'] ?? null))) {
            return null;
        }

        return new Artist(
            id: $id,
            name: $name,
            avatar: $this->url($a['picture_medium'] ?? null),
            cover: $this->url($a['picture_xl'] ?? null),
            fans: isset($a['nb_fan']) ? (int) $a['nb_fan'] : null,
            albumCount: isset($a['nb_album']) ? (int) $a['nb_album'] : null,
        );
    }

    private function mapAlbum(mixed $a): ?Playlist
    {
        if (! is_array($a) || ! ($id = $this->id($a['id'] ?? null))) {
            return null;
        }

        return new Playlist(
            type: 'album',
            id: $id,
            name: $this->str($a['title'] ?? null) ?? 'Untitled',
            owner: $this->str($a['artist']['name'] ?? null),
            artwork: $this->url($a['cover_big'] ?? $a['cover_medium'] ?? null),
            trackCount: (int) ($a['nb_tracks'] ?? 0),
            year: substr((string) ($a['release_date'] ?? ''), 0, 4) ?: null,
            ownerId: $this->id($a['artist']['id'] ?? null),
            genreId: isset($a['genre_id']) && (int) $a['genre_id'] > 0 ? (int) $a['genre_id'] : null,
            recordType: $this->str($a['record_type'] ?? null),
        );
    }

    private function mapPlaylist(mixed $p): ?Playlist
    {
        if (! is_array($p) || ! ($id = $this->id($p['id'] ?? null)) || ($p['public'] ?? true) === false) {
            return null;
        }

        return new Playlist(
            type: 'playlist',
            id: $id,
            name: $this->str($p['title'] ?? null) ?? 'Untitled',
            owner: $this->str($p['user']['name'] ?? $p['creator']['name'] ?? null),
            artwork: $this->url($p['picture_big'] ?? $p['picture_medium'] ?? null),
            trackCount: (int) ($p['nb_tracks'] ?? 0),
            description: $this->str($p['description'] ?? null),
        );
    }

    private function str(mixed $value): ?string
    {
        $value = is_scalar($value) ? trim((string) $value) : '';

        return $value === '' ? null : $value;
    }

    private function id(mixed $value): ?string
    {
        $value = is_scalar($value) ? (string) $value : '';

        return self::validId($value) ? $value : null;
    }

    private function isrc(mixed $value): ?string
    {
        $value = strtoupper($this->str($value) ?? '');

        return preg_match('/^[A-Z]{2}[A-Z0-9]{3}\d{7}$/', $value) ? $value : null;
    }

    /** Only https URLs from upstream reach our pages. */
    private function url(mixed $value): ?string
    {
        $value = $this->str($value);

        return $value && str_starts_with($value, 'https://') ? $value : null;
    }
}
