<?php

namespace App\Music;

use App\Music\Data\Track;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Lyrics from LRCLIB (free, keyless). https://lrclib.net/docs */
class LyricsService
{
    /** @return array{synced: list<array{0: float, 1: string}>|null, plain: string|null} */
    public function forTrack(Track $track): array
    {
        $empty = ['synced' => null, 'plain' => null];

        if (! config('music.lyrics.enabled')) {
            return $empty;
        }

        $key = 'lyrics:'.$track->id;
        if (Cache::has($key)) {
            return Cache::get($key);
        }

        $found = $this->lookup($track);
        if ($found === null) {
            return $empty; // upstream failed: do not cache
        }

        // "Not found" is cached for a shorter time than a hit.
        $ttl = (int) config('music.lyrics.ttl', 86400);
        Cache::put($key, $found, $found['synced'] || $found['plain'] ? $ttl : intdiv($ttl, 4));

        return $found;
    }

    /** Parse "[mm:ss.xx] line" LRC text into [seconds, text] pairs. */
    public static function parseLrc(string $lrc): array
    {
        $lines = [];
        foreach (preg_split('/\R/', $lrc) as $row) {
            if (preg_match_all('/\[(\d{1,3}):(\d{2}(?:[.:]\d{1,3})?)\]/', $row, $m)) {
                $text = trim(preg_replace('/\[[^\]]*\]/', '', $row));
                foreach ($m[1] as $i => $min) {
                    $lines[] = [round((int) $min * 60 + (float) str_replace(':', '.', $m[2][$i]), 2), $text];
                }
            }
        }
        usort($lines, fn ($a, $b) => $a[0] <=> $b[0]);

        return $lines;
    }

    private function lookup(Track $track): ?array
    {
        $artist = ltrim($track->artistName, '@');
        $title = trim(preg_replace('/\s*[\(\[][^\)\]]*(remix|mix|edit|version|feat\.?)[^\)\]]*[\)\]]/i', '', $track->title)) ?: $track->title;

        try {
            $response = Http::baseUrl(config('music.lyrics.base_url'))
                ->withUserAgent(config('music.lyrics.user_agent'))
                ->acceptJson()->timeout(8)->connectTimeout(4)
                ->get('/search', ['track_name' => $title, 'artist_name' => $artist]);
        } catch (Throwable $e) {
            Log::warning('Lyrics lookup failed', ['error' => $e->getMessage()]);

            return null;
        }

        if (! $response->successful()) {
            return $response->status() === 404 ? ['synced' => null, 'plain' => null] : null;
        }

        $best = $this->pickBest((array) $response->json(), $track->duration);

        return [
            'synced' => ($s = $best['syncedLyrics'] ?? null) ? self::parseLrc((string) $s) : null,
            'plain' => is_string($best['plainLyrics'] ?? null) ? mb_substr($best['plainLyrics'], 0, 20000) : null,
        ];
    }

    /** Closest duration wins; reject matches more than 8 seconds off. */
    private function pickBest(array $results, int $duration): ?array
    {
        $best = null;
        $bestDiff = PHP_INT_MAX;

        foreach ($results as $r) {
            if (! is_array($r) || ($r['instrumental'] ?? false)) {
                continue;
            }
            $diff = $duration > 0 ? abs((float) ($r['duration'] ?? 0) - $duration) : 0;
            if ($diff <= 8 && $diff < $bestDiff) {
                [$best, $bestDiff] = [$r, $diff];
            }
        }

        return $best;
    }
}
