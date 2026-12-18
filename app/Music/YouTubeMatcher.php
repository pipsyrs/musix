<?php

namespace App\Music;

use App\Models\YoutubeMatch;
use App\Music\Data\Track;
use DateInterval;
use DateTimeInterface;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Finds the official YouTube upload of a Deezer track so it can be played in full
 * through the YouTube embed.
 *
 * Quota: one lookup = search.list (100 units) + videos.list (1 unit), out of 10,000 a day.
 * To make it last: answers are stored (found ones for months, misses for days), and every
 * release of the same recording (same ISRC) shares one answer.
 */
class YouTubeMatcher
{
    /** Set while YouTube refuses us (quota spent or key rejected), so lookups pause. */
    private const PAUSE_FLAG = 'youtube:paused';

    private const MIN_SCORE = 40;

    /** Fallbacks for when the owner blocks embedding of the best match. */
    private const MAX_CANDIDATES = 4;

    /** Words that mark a different recording unless the Deezer title has them too. */
    private const UNWANTED = ['live', 'cover', 'karaoke', 'remix', 'sped up', 'slowed', 'reverb', 'nightcore', '8d', 'instrumental', 'acoustic', 'tutorial', 'reaction', 'lyrics',
        'lirik', 'terjemahan', 'translation', 'sub indo', 'subtitle', 'fan', 'fanmade', 'han rom eng',
        'cam', 'fancam', 'stage', 'concert', 'tour', 'performance', 'ver', 'version', 'teaser', 'behind'];

    public function enabled(): bool
    {
        return filled(config('music.youtube.api_key'));
    }

    /** @return list<string> ranked official video ids, best first; empty when none or disabled */
    public function videosFor(Track $track): array
    {
        if (! $this->enabled()) {
            return [];
        }

        $match = YoutubeMatch::find($track->id);
        if ($match?->isFresh()) {
            if ($match->isrc === null && $track->isrc) {
                $match->update(['isrc' => $track->isrc]); // older rows: lets other releases share it
            }

            return $match->videos();
        }

        // The same recording under another Deezer id (single, album, compilation) costs no quota.
        if ($shared = $this->sharedMatch($track)) {
            return $this->store($track, $shared->videos(), $shared->resolved_at)->videos();
        }

        if (Cache::has(self::PAUSE_FLAG)) {
            return $match?->videos() ?? [];
        }

        // Concurrent plays of the same new track should spend quota only once.
        return Cache::lock("youtube:match:{$track->id}", 15)->block(12, function () use ($track) {
            $match = YoutubeMatch::find($track->id);
            if ($match?->isFresh()) {
                return $match->videos();
            }

            $videos = $this->search($track);
            if ($videos === false) {
                return $match?->videos() ?? []; // API failed: keep the old answer, retry later
            }

            return $this->store($track, $videos, now())->videos();
        });
    }

    /**
     * The player reported that the embed refused this video. Refusals can depend on the viewer,
     * so the video moves to the back instead of being dropped. When it was the only one, the
     * song is searched again after the short "nothing found" period instead of the long one.
     */
    public function reject(string $trackId, string $videoId): void
    {
        $match = YoutubeMatch::find($trackId);
        $videos = $match?->videos() ?? [];
        if (! in_array($videoId, $videos, true)) {
            return;
        }

        if (count($videos) < 2) {
            $retryAt = now()->subDays(max(0, YoutubeMatch::ttlDays(true) - YoutubeMatch::ttlDays(false)));
            if ($match->resolved_at->gt($retryAt)) {
                $match->update(['resolved_at' => $retryAt]);
            }

            return;
        }

        $videos = [...array_values(array_diff($videos, [$videoId])), $videoId];
        $match->update(['video_id' => $videos[0], 'candidates' => $videos]);
    }

    /** A fresh answer for the same recording, found earlier for another Deezer id. */
    private function sharedMatch(Track $track): ?YoutubeMatch
    {
        if (! $track->isrc) {
            return null;
        }

        return YoutubeMatch::where('isrc', $track->isrc)->where('track_id', '!=', $track->id)
            ->orderByDesc('resolved_at')->limit(5)->get()
            ->filter(fn (YoutubeMatch $m) => $m->isFresh())
            ->sortByDesc(fn (YoutubeMatch $m) => $m->videos() !== []) // a found video beats "nothing found"
            ->first();
    }

    /** @param list<string> $videos */
    private function store(Track $track, array $videos, DateTimeInterface $resolvedAt): YoutubeMatch
    {
        return YoutubeMatch::updateOrCreate(['track_id' => $track->id], [
            'isrc' => $track->isrc,
            'video_id' => $videos[0] ?? null,
            'candidates' => $videos,
            'resolved_at' => $resolvedAt,
        ]);
    }

    /** @return list<string>|false ranked video ids, false when the API failed */
    private function search(Track $track): array|false
    {
        $artist = ltrim($track->artistName, '@');
        $found = $this->get('/search', [
            'part' => 'snippet',
            'type' => 'video',
            'videoEmbeddable' => 'true',
            'videoCategoryId' => 10, // Music
            'maxResults' => 10,
            'regionCode' => config('music.youtube.region'),
            'q' => "{$artist} {$track->title}",
        ]);

        if ($found === null) {
            return false;
        }

        $ids = collect($found['items'] ?? [])->pluck('id.videoId')->filter(fn ($id) => is_string($id) && preg_match('/^[\w-]{11}$/', $id))->values();
        if ($ids->isEmpty()) {
            return [];
        }

        $details = $this->get('/videos', ['part' => 'snippet,contentDetails,status', 'id' => $ids->implode(',')]);
        if ($details === null) {
            return false;
        }

        return collect($details['items'] ?? [])
            ->map(fn ($v) => ['id' => $v['id'] ?? null, 'score' => $this->score($v, $track, $artist)])
            ->filter(fn ($c) => is_string($c['id']) && $c['score'] !== null && $c['score'] >= self::MIN_SCORE)
            ->sortByDesc('score')
            ->take(self::MAX_CANDIDATES)
            ->pluck('id')
            ->values()
            ->all();
    }

    /** Higher is better; null rejects the candidate. */
    private function score(array $video, Track $track, string $artist): ?int
    {
        if (($video['status']['embeddable'] ?? true) === false || ($video['status']['privacyStatus'] ?? 'public') !== 'public') {
            return null;
        }

        $diff = abs($this->seconds($video['contentDetails']['duration'] ?? '') - $track->duration);
        if ($track->duration > 0 && $diff > config('music.youtube.max_duration_diff', 45)) {
            return null;
        }

        $title = $this->normalize($video['snippet']['title'] ?? '');
        $channel = $this->normalize($video['snippet']['channelTitle'] ?? '');
        $wanted = $this->normalize($track->title);
        $artistN = $this->normalize($artist);

        foreach (self::UNWANTED as $word) {
            if (preg_match('/\b'.preg_quote($word, '/').'\b/', $title) && ! str_contains($wanted, $word)) {
                return null;
            }
        }

        // Official only: the artist's own channel ("Artist - Topic", "ArtistVEVO"), or a label upload
        // that YouTube marks as licensed content (fan uploads are not) naming the artist.
        $compact = fn (string $t) => str_replace(' ', '', $t);
        $byArtist = str_contains($compact($channel), $compact($artistN));
        $licensed = ($video['contentDetails']['licensedContent'] ?? false) === true;
        if (! $byArtist && ! ($licensed && str_contains($title, $artistN))) {
            return null;
        }

        // Official videos from the artist's channel are preferred: labels often block
        // embedding of the auto-generated "Topic" uploads.
        $score = 60 - $diff;
        $score += str_contains($title, $this->normalize(Str::before($track->title, '('))) ? 20 : -30;
        $score += $byArtist ? 35 : 0;
        $score += str_ends_with($channel, ' topic') ? 5 : 0;
        $score += preg_match('/\bofficial\b/', $title) ? 15 : 0;
        $score -= preg_match('/\b(lyric|visualizer)\b/', $title) ? 10 : 0;

        return $score;
    }

    private function get(string $path, array $query): ?array
    {
        try {
            $response = Http::baseUrl(config('music.youtube.base_url'))
                ->acceptJson()->timeout(8)->connectTimeout(4)
                ->get($path, $query + ['key' => config('music.youtube.api_key')]);
        } catch (Throwable $e) {
            Log::warning('YouTube unreachable', ['error' => $e->getMessage()]);

            return null;
        }

        if ($response->successful()) {
            return $response->json();
        }

        $reason = $response->json('error.errors.0.reason');
        if (in_array($reason, ['quotaExceeded', 'dailyLimitExceeded', 'rateLimitExceeded'], true)) {
            Cache::put(self::PAUSE_FLAG, true, now()->addHour());
        } elseif (in_array($response->status(), [400, 403], true)) {
            // Bad, restricted or disabled key: retrying would fail the same way.
            Cache::put(self::PAUSE_FLAG, true, now()->addMinutes(10));
            Log::error('YouTube rejected YOUTUBE_API_KEY. Check that YouTube Data API v3 is enabled and the key has no website (HTTP referrer) restriction.', [
                'reason' => $reason, 'message' => $response->json('error.message'),
            ]);

            return null;
        }
        Log::warning('YouTube request failed', ['path' => $path, 'status' => $response->status(), 'reason' => $reason]);

        return null;
    }

    private function seconds(string $iso): int
    {
        try {
            $i = new DateInterval($iso);

            return $i->d * 86400 + $i->h * 3600 + $i->i * 60 + $i->s;
        } catch (Throwable) {
            return 0;
        }
    }

    private function normalize(string $text): string
    {
        $text = Str::lower(Str::ascii(html_entity_decode($text, ENT_QUOTES)));

        return trim(preg_replace('/\s+/', ' ', preg_replace('/[^a-z0-9 ]+/', ' ', $text)));
    }
}
