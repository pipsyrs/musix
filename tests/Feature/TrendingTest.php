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

    private function played(string $id, float $score, array $snapshot, array $attributes = []): void
    {
        TrackStat::create($attributes + ['track_id' => $id, 'score' => $score, 'plays' => 1, 'last_at' => now(),
            'snapshot' => $snapshot + ['title' => "Song $id", 'artistName' => 'Someone']]);
    }

    public function test_popular_ranks_songs_artists_and_albums_by_what_listeners_play(): void
    {
        $a = ['artistId' => '1', 'artistName' => 'Artist A', 'albumId' => '10', 'albumTitle' => 'Album A', 'artwork' => 'https://x/a.jpg'];
        $b = ['artistId' => '2', 'artistName' => 'Artist B', 'albumId' => '20', 'albumTitle' => 'Single B', 'albumType' => 'single', 'artistAvatar' => 'https://x/b.jpg'];
        $this->played('1', 7, $a);
        $this->played('2', 6, $a);
        $this->played('3', 10, $b + ['isrc' => 'GBDUW0000059']);
        $this->played('4', 1, ['isrc' => 'GBDUW0000059']); // same recording as 3
        $this->played('5', 60, $b, ['last_at' => now()->subDays(50)]); // an old hit has faded
        $this->played('6', 900, $b, ['plays' => 0, 'searches' => 300]); // searched, never played

        $popular = app(Trending::class)->popular();

        $this->assertSame(['3', '1', '2'], array_column($popular['tracks'], 'id'));
        $this->assertSame(['1', '2'], array_column($popular['artists'], 'id'), 'two songs at 7 and 6 beat one at 10');
        $this->assertSame(['https://x/a.jpg', 'https://x/b.jpg'], array_column($popular['artists'], 'avatar'));
        $this->assertSame(['10', '20'], array_column($popular['albums'], 'id'));
        $this->assertSame([null, 'Single'], array_map(fn ($p) => $p->recordLabel(), $popular['albums']));
    }

    public function test_home_shows_popular_shelves_only_once_something_was_played(): void
    {
        $this->get('/')->assertOk()->assertDontSee('Trending songs')->assertDontSee('Popular artists')->assertDontSee('Popular albums and singles');

        $this->getJson('/play/3135556')->assertOk();
        $this->assertSame('2001', TrackStat::findOrFail('3135556')->snapshot['albumYear']);
        $this->travel(6)->minutes(); // past the cache

        $this->get('/')->assertOk()->assertSeeInOrder(['Trending songs', 'Popular artists', 'Popular albums and singles']);
    }

    public function test_home_and_genre_pages_show_a_popular_song(): void
    {
        foreach (range(1, 8) as $i) { // enough history: no chart songs in the draw
            $this->stat((string) $i, "Hit $i", 100, 'pop');
        }

        $this->get('/')->assertOk()->assertSee('Often played on');
        $this->get('/genre/pop')->assertOk()->assertSee('Often played Pop songs on');
    }
}
