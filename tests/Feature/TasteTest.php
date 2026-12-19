<?php

namespace Tests\Feature;

use App\Models\TasteSignal;
use App\Models\TrackStat;
use App\Models\User;
use App\Music\Data\Artist;
use App\Music\Deezer;
use App\Music\Recommender;
use App\Music\Taste;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Lottery;
use Tests\Support\FakesMusic;
use Tests\TestCase;

class TasteTest extends TestCase
{
    use FakesMusic, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['music.youtube.api_key' => null]);
        $this->fakeMusic();
        $this->withoutDefer();
    }

    private function signal(User $user, string $type, string $ref): ?TasteSignal
    {
        return TasteSignal::where(['user_id' => $user->id, 'type' => $type, 'ref' => $ref])->first();
    }

    public function test_playing_a_song_learns_its_track_artist_album_and_genre(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->getJson('/play/3135556')->assertOk();

        $this->assertSame(3.0, $this->signal($user, 'track', '3135556')->score);
        $this->assertSame('Daft Punk', $this->signal($user, 'artist', '27')->data['name']);
        $this->assertSame('Discovery', $this->signal($user, 'album', '302127')->data['name']);
        $this->assertNotNull($this->signal($user, 'genre', 'dance'), 'genre comes from the album (Deezer 113 = dance)');
    }

    public function test_guests_are_not_tracked(): void
    {
        $this->getJson('/play/3135556')->assertOk();
        $this->get('/artist/27')->assertOk();

        $this->assertSame(0, TasteSignal::count());
    }

    public function test_saving_weighs_more_than_playing(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->postJson('/library/tracks/3135556')->assertOk();

        $this->assertSame(5.0, $this->signal($user, 'track', '3135556')->score);
        $this->assertSame(4.0, $this->signal($user, 'artist', '27')->score);
    }

    public function test_old_habits_fade(): void
    {
        $user = User::factory()->create();
        TasteSignal::create(['user_id' => $user->id, 'type' => 'artist', 'ref' => '27', 'score' => 8, 'last_at' => now()->subDays(42)]);

        $strength = app(Taste::class)->top($user, 'artist', 5)->first()->strength;
        $this->assertEqualsWithDelta(2.0, $strength, 0.01, 'two half-lives of 21 days');

        // A new play adds to the faded score, not the old one.
        $this->actingAs($user)->getJson('/play/3135556');
        $this->assertEqualsWithDelta(4.0, $this->signal($user, 'artist', '27')->score, 0.01);
    }

    public function test_search_counts_the_artist_once_while_typing(): void
    {
        $user = User::factory()->create();

        foreach (['daf', 'daft', 'daft punk'] as $q) {
            $this->actingAs($user)->get('/search?q='.urlencode($q))->assertOk();
        }

        $this->assertSame(2.0, $this->signal($user, 'artist', '27')->score);
    }

    public function test_page_visits_count_once_per_half_hour(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get('/album/302127')->assertOk();
        $this->actingAs($user)->get('/album/302127')->assertOk();
        $this->actingAs($user)->get('/genre/pop')->assertOk();

        $this->assertSame(1.0, $this->signal($user, 'album', '302127')->score);
        $this->assertSame(1.0, $this->signal($user, 'artist', '27')->score);
        $this->assertSame(1.0, $this->signal($user, 'genre', 'dance')->score);
        $this->assertSame(1.0, $this->signal($user, 'genre', 'pop')->score);
    }

    public function test_home_shows_shelves_from_the_users_own_taste(): void
    {
        $fan = User::factory()->create();
        $other = User::factory()->create();
        $this->actingAs($fan)->getJson('/play/3135556');
        $this->actingAs($fan)->getJson('/play/3135556');

        $this->actingAs($fan)->get('/')->assertOk()
            ->assertSee('Made for you')->assertSee('Because you listen to Daft Punk')
            ->assertSee('One More Time')           // the artist's top songs
            ->assertSee('Justice')                 // related artist
            ->assertSee('Albums you keep coming back to');

        $this->actingAs($other)->get('/')->assertOk()->assertDontSee('Made for you');
        $this->assertNull(app(Recommender::class)->forUser($other));
    }

    public function test_similar_artists_skip_ones_the_user_already_plays(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->getJson('/play/3135556');

        $reco = app(Recommender::class)->forUser($user);

        $this->assertSame(['4050'], array_map(fn ($a) => $a->id, $reco['artists']));
    }

    public function test_on_repeat_needs_more_than_one_play(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->getJson('/play/3135556');
        $this->assertSame([], app(Recommender::class)->forUser($user)['onRepeat']);

        Cache::flush();
        $this->actingAs($user)->getJson('/play/3135556');
        $this->assertSame('3135556', app(Recommender::class)->forUser($user)['onRepeat'][0]->id);
    }

    public function test_songs_after_the_queue_follow_the_listeners_taste(): void
    {
        $top = fn (int $artist, array $ids) => Http::response(['data' => array_map(fn ($id) => $this->deezerTrack(
            ['id' => $id, 'title' => "Song $id", 'artist' => ['id' => $artist, 'name' => "Artist $artist"]]), $ids)]);
        $this->fakeMusic([
            'api.deezer.com/artist/4050/top*' => $top(4050, [501, 502, 503, 504, 505]),
            'api.deezer.com/artist/77/top*' => $top(77, [701]),
            'api.deezer.com/artist/*/related*' => Http::response(['data' => [['id' => 4050, 'name' => 'Justice']]]),
        ]);
        $user = User::factory()->create();
        TasteSignal::create(['user_id' => $user->id, 'type' => 'artist', 'ref' => '77', 'score' => 50, 'last_at' => now()]);

        $ids = collect($this->actingAs($user)->getJson('/play/3135556/more')->assertOk()->json('tracks'))->pluck('id');

        $this->assertContains('701', $ids, 'their favourite artist');
        $this->assertNotContains('3135556', $ids, 'not the song that just ended');
        $this->assertSame($ids->unique()->count(), $ids->count());
        $this->assertSame(3, $ids->intersect(['501', '502', '503', '504', '505'])->count(), 'close to the last song, three per artist');
    }

    public function test_guests_get_songs_after_the_queue_too(): void
    {
        $this->assertNotEmpty($this->getJson('/play/3135556/more')->assertOk()->json('tracks'));
        $this->assertNotEmpty($this->getJson('/play/999/more')->assertOk()->json('tracks'), 'unknown song: the chart');
        $this->getJson('/play/abc/more')->assertNotFound();
    }

    public function test_songs_picked_by_autoplay_do_not_count_as_taste(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->getJson('/play/3135556?auto=1')->assertOk()->assertJsonStructure(['videos', 'preview']);

        $this->assertSame(0, TasteSignal::count());
        $this->assertSame(0, TrackStat::count());
    }

    public function test_search_page_puts_favourite_genres_first(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->getJson('/play/3135556'); // dance

        $html = $this->actingAs($user)->get('/search')->assertOk()->getContent();
        $html = substr($html, strpos($html, '<main')); // the sidebar keeps a fixed order

        $this->assertLessThan(strpos($html, '/genre/pop'), strpos($html, '/genre/dance'));
    }

    public function test_signals_are_capped_per_type(): void
    {
        config(['music.taste.max_per_type' => 3]);
        $user = User::factory()->create();
        foreach (range(1, 6) as $i) {
            TasteSignal::create(['user_id' => $user->id, 'type' => 'artist', 'ref' => (string) $i, 'score' => $i, 'last_at' => now()]);
        }

        Lottery::alwaysWin();
        app(Taste::class)->visitArtist($user, new Artist('99', 'New', null));
        Lottery::determineResultNormally();

        $this->assertSame(['6', '5', '4'], TasteSignal::where('user_id', $user->id)->orderByDesc('score')->pluck('ref')->all());
        $this->assertSame(Deezer::genreSlug(113), 'dance');
    }
}
