<?php

namespace Tests\Feature;

use App\Models\TrackStat;
use App\Models\User;
use App\Music\Data\Track;
use App\Music\Trending;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\FakesMusic;
use Tests\TestCase;

class TrendingTest extends TestCase
{
    use FakesMusic, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['music.youtube.api_key' => null]);
        $this->fakeMusic();
        $this->withoutDefer();
    }

    private function stat(string $id, string $title, float $score, ?string $genre = 'dance'): TrackStat
    {
        return TrackStat::create(['track_id' => $id, 'genre' => $genre, 'score' => $score, 'snapshot' => ['title' => $title, 'artistName' => 'Someone'], 'last_at' => now()]);
    }

    public function test_plays_searches_and_opens_count_for_every_visitor_once(): void
    {
        $this->getJson('/play/3135556')->assertOk();
        $this->getJson('/play/3135556')->assertOk(); // same visitor, same window
        $this->get('/track/3135556')->assertOk();
        $this->get('/search?q=harder')->assertOk();
        $this->actingAs(User::factory()->create())->getJson('/play/3135556')->assertOk();

        $stat = TrackStat::findOrFail('3135556');
        $this->assertSame([2, 1, 1], [$stat->plays, $stat->clicks, $stat->searches]);
        $this->assertEqualsWithDelta(3 + 3 + 2 + 1, $stat->score, 0.01);
        $this->assertSame('dance', $stat->genre, 'from the album (Deezer 113)');
        $this->assertSame('Harder, Better, Faster, Stronger', $stat->toTrack()->title);
    }

    public function test_spotlight_changes_and_favours_popular_songs(): void
    {
        $this->stat('1', 'Big hit', 500);
        $this->stat('2', 'Small hit', 5);
        $trending = app(Trending::class);

        $picks = collect(range(1, 300))->map(fn () => $trending->spotlight(null, [])['track']->id)->countBy();

        $this->assertGreaterThan($picks->get('2', 0), $picks->get('1', 0));
        $this->assertGreaterThan(0, $picks->get('2', 0) + $picks->except(['1', '2'])->sum(), 'not always the same song');
    }

    public function test_chart_songs_join_while_there_is_little_history(): void
    {
        $chart = [new Track('77', 'Chart song', 'Artist', null, null, null, null, null, 200)];

        $spot = app(Trending::class)->spotlight(null, $chart);
        $this->assertSame('77', $spot['track']->id);
        $this->assertFalse($spot['popular']);

        $this->assertNull(app(Trending::class)->spotlight(null, []));
    }

    public function test_genre_spotlight_only_uses_that_genre(): void
    {
        $this->stat('1', 'Dance hit', 50, 'dance');
        $this->stat('2', 'Rock hit', 500, 'rock');

        foreach (range(1, 20) as $_) {
            $this->assertSame('1', app(Trending::class)->spotlight('dance', [])['track']->id);
        }
        $this->assertSame(['rock', 'dance'], app(Trending::class)->genres());
    }

    public function test_home_and_genre_pages_show_a_popular_song(): void
    {
        $this->stat('3135556', 'Harder, Better, Faster, Stronger', 100, 'pop');

        $this->get('/')->assertOk()->assertSee('Often played on');
        $this->get('/genre/pop')->assertOk()->assertSee('Often played Pop songs on');
    }
}
