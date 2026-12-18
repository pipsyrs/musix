<?php

namespace Tests\Feature;

use App\Models\YoutubeMatch;
use App\Music\Deezer;
use App\Music\YouTubeMatcher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\Support\FakesMusic;
use Tests\TestCase;

class YouTubeMatcherTest extends TestCase
{
    use FakesMusic, RefreshDatabase;

    private function fakeYoutube(array $videos): void
    {
        $this->fakeMusic([
            'www.googleapis.com/youtube/v3/search*' => Http::response(['items' => array_map(fn ($v) => ['id' => ['videoId' => $v['id']]], $videos)]),
            'www.googleapis.com/youtube/v3/videos*' => Http::response(['items' => $videos]),
        ]);
    }

    public function test_disabled_without_api_key(): void
    {
        config(['music.youtube.api_key' => null]);
        $this->fakeMusic();

        $this->assertSame([], app(YouTubeMatcher::class)->videosFor(app(Deezer::class)->track('3135556')));
        Http::assertNotSent(fn ($r) => str_contains($r->url(), 'googleapis'));
    }

    public function test_ranks_official_uploads_by_the_artist_and_stores_them(): void
    {
        config(['music.youtube.api_key' => 'test-key']);
        $this->fakeYoutube([
            $this->youtubeVideo('liveVersion', 'Daft Punk - Harder Better Faster Stronger (Live)', 'Fan uploads', 'PT3M44S'),
            $this->youtubeVideo('musicVideo1', 'Daft Punk - Harder, Better, Faster, Stronger (Official Video)', 'Daft Punk', 'PT3M46S'),
            $this->youtubeVideo('topicAudio1', 'Harder, Better, Faster, Stronger', 'Daft Punk - Topic', 'PT3M44S'),
            $this->youtubeVideo('wrongSong11', 'Daft Punk - One More Time', 'Daft Punk', 'PT5M20S'),
            $this->youtubeVideo('otherArtist', 'Harder, Better, Faster, Stronger (Official Video)', 'Someone ElseVEVO', 'PT3M44S'),
            $this->youtubeVideo('fanLyrics01', 'Daft Punk - Harder Better Faster Stronger | Lirik dan Terjemahan', 'daftfan', 'PT3M44S'),
            $this->youtubeVideo('fanUpload01', 'Daft Punk - Harder, Better, Faster, Stronger', 'random uploads', 'PT3M44S'),
            $this->youtubeVideo('labelVideo1', 'Daft Punk - Harder, Better, Faster, Stronger', 'Parlophone Records', 'PT3M45S', licensed: true),
        ]);
        $track = app(Deezer::class)->track('3135556');

        $this->assertSame(['musicVideo1', 'topicAudio1', 'labelVideo1'], app(YouTubeMatcher::class)->videosFor($track));
        $this->assertDatabaseHas('youtube_matches', ['track_id' => '3135556', 'video_id' => 'musicVideo1']);

        // Second call is served from the database: no new quota spent.
        app(YouTubeMatcher::class)->videosFor($track);
        Http::assertSentCount(3); // deezer track + search + videos
    }

    public function test_stores_no_match_when_nothing_fits(): void
    {
        config(['music.youtube.api_key' => 'test-key']);
        $this->fakeYoutube([$this->youtubeVideo('karaoke1234', 'Harder Better Faster Stronger Karaoke', 'Sing King', 'PT3M44S')]);

        $this->assertSame([], app(YouTubeMatcher::class)->videosFor(app(Deezer::class)->track('3135556')));
        $this->assertDatabaseHas('youtube_matches', ['track_id' => '3135556', 'video_id' => null]);
    }

    public function test_quota_errors_are_not_stored_and_pause_lookups(): void
    {
        config(['music.youtube.api_key' => 'test-key']);
        $this->fakeMusic([
            'www.googleapis.com/*' => Http::response(['error' => ['errors' => [['reason' => 'quotaExceeded']]]], 403),
        ]);
        $track = app(Deezer::class)->track('3135556');

        $this->assertSame([], app(YouTubeMatcher::class)->videosFor($track));
        $this->assertSame(0, YoutubeMatch::count());

        app(YouTubeMatcher::class)->videosFor($track);
        Http::assertSentCount(2); // second call skipped YouTube entirely
    }

    public function test_rejected_key_pauses_lookups(): void
    {
        config(['music.youtube.api_key' => 'restricted-key']);
        $this->fakeMusic([
            'www.googleapis.com/*' => Http::response(['error' => ['message' => 'Permission denied on the service.', 'errors' => [['reason' => 'forbidden']]]], 403),
        ]);
        $track = app(Deezer::class)->track('3135556');

        $this->assertSame([], app(YouTubeMatcher::class)->videosFor($track));
        app(YouTubeMatcher::class)->videosFor($track);
        Http::assertSentCount(2);
        $this->assertSame(0, YoutubeMatch::count());
    }

    public function test_player_can_reject_a_video_the_embed_refuses(): void
    {
        YoutubeMatch::create(['track_id' => '3135556', 'video_id' => 'topicAudio1', 'candidates' => ['topicAudio1', 'musicVideo1'], 'resolved_at' => now()]);

        $this->postJson('/play/3135556/rejected', ['video' => 'notListed01'])->assertNoContent();
        $this->postJson('/play/3135556/rejected', ['video' => '<script>'])->assertUnprocessable();
        $this->assertSame(['topicAudio1', 'musicVideo1'], YoutubeMatch::find('3135556')->videos());

        $this->postJson('/play/3135556/rejected', ['video' => 'topicAudio1'])->assertNoContent();
        $match = YoutubeMatch::find('3135556');
        $this->assertSame(['musicVideo1', 'topicAudio1'], $match->videos(), 'rejected video moves to the back');
        $this->assertSame('musicVideo1', $match->video_id);
    }
}
