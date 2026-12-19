<?php

namespace Tests\Feature;

use App\Livewire\Pages\Library;
use App\Livewire\Pages\MyPlaylist;
use App\Models\User;
use App\Models\UserPlaylist;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\Support\FakesMusic;
use Tests\TestCase;

class PlaylistTest extends TestCase
{
    use FakesMusic, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['music.youtube.api_key' => null]);
        $this->fakeMusic();
    }

    public function test_guests_and_unverified_users_cannot_use_playlists(): void
    {
        $this->getJson('/library/playlists')->assertUnauthorized();
        $this->postJson('/library/playlists', ['name' => 'Mix'])->assertUnauthorized();

        $unverified = User::factory()->unverified()->create();
        $this->actingAs($unverified)->postJson('/library/playlists', ['name' => 'Mix'])->assertForbidden();
    }

    public function test_user_creates_a_playlist_with_a_first_song_and_lists_it(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->postJson('/library/playlists', ['name' => '  Road   trip ', 'track' => '3135556'])
            ->assertCreated()
            ->assertJsonPath('playlist.name', 'Road trip')
            ->assertJsonPath('playlist.count', 1)
            ->assertJsonPath('playlist.contains', true);

        $playlist = UserPlaylist::firstOrFail();
        $this->assertSame('Harder, Better, Faster, Stronger', $playlist->tracks()->first()->title);
        $this->assertSame(['https://cdn-images.dzcdn.net/images/cover/x/250x250.jpg'], $playlist->covers);

        $this->actingAs($user)->getJson('/library/playlists?track=3135556')->assertOk()
            ->assertJsonPath('playlists.0.contains', true)
            ->assertJsonPath('playlists.0.count', 1);
        $this->actingAs($user)->get('/library')->assertOk()->assertSee('Road trip')->assertDontSee('Play all');
        $this->actingAs($user)->get($playlist->url())->assertOk()->assertSee('Road trip')->assertSee('Harder, Better, Faster, Stronger')->assertSee('Play all');
    }

    public function test_adding_and_removing_songs(): void
    {
        $user = User::factory()->create();
        $playlist = $user->playlists()->create(['name' => 'Mix']);
        $url = "/library/playlists/{$playlist->id}/tracks/3135556";

        $this->actingAs($user)->postJson($url)->assertOk()->assertJson(['added' => true, 'count' => 1]);
        $this->actingAs($user)->postJson($url)->assertOk()->assertJson(['added' => false, 'count' => 1], 'no duplicates');
        $this->actingAs($user)->postJson("/library/playlists/{$playlist->id}/tracks/999")->assertNotFound();

        $this->actingAs($user)->deleteJson($url)->assertOk()->assertJson(['removed' => true, 'count' => 0]);
        $this->assertNull($playlist->fresh()->covers, 'covers follow the songs left');
    }

    public function test_ids_are_uuids_and_old_numeric_links_are_gone(): void
    {
        $user = User::factory()->create();
        $playlist = $user->playlists()->create(['name' => 'Mix']);

        $this->assertTrue(Str::isUuid($user->id, 7) && Str::isUuid($playlist->id, 7));
        $this->assertStringEndsWith("/library/playlists/{$playlist->id}", $playlist->url());
        $this->actingAs($user)->get('/library/playlists/1')->assertNotFound();
        $this->actingAs($user)->get('/library/playlists/'.Str::uuid7())->assertNotFound();
    }

    public function test_playlists_are_private(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $playlist = $owner->playlists()->create(['name' => 'Secret mix']);

        $this->actingAs($other)->get($playlist->url())->assertNotFound();
        $this->actingAs($other)->postJson("/library/playlists/{$playlist->id}/tracks/3135556")->assertNotFound();
        $this->actingAs($other)->deleteJson("/library/playlists/{$playlist->id}/tracks/3135556")->assertNotFound();
        $this->actingAs($other)->getJson('/library/playlists')->assertOk()->assertJsonCount(0, 'playlists');
        $this->actingAs($other)->get('/library')->assertOk()->assertDontSee('Secret mix');
        $this->assertSame(0, $playlist->tracks()->count());
    }

    public function test_validation_and_limits(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->postJson('/library/playlists', ['name' => ''])->assertUnprocessable()->assertJsonValidationErrors('name');
        $this->actingAs($user)->postJson('/library/playlists', ['name' => str_repeat('a', 81)])->assertUnprocessable();
        $this->actingAs($user)->postJson('/library/playlists', ['name' => 'Mix', 'track' => '<script>'])->assertUnprocessable()->assertJsonValidationErrors('track');

        config(['music.playlists.max_per_user' => 1]);
        $this->actingAs($user)->postJson('/library/playlists', ['name' => 'One'])->assertCreated();
        $this->actingAs($user)->postJson('/library/playlists', ['name' => 'Two'])->assertUnprocessable();

        config(['music.playlists.max_tracks' => 0]);
        $playlist = $user->playlists()->first();
        $this->actingAs($user)->postJson("/library/playlists/{$playlist->id}/tracks/3135556")->assertUnprocessable();
    }

    public function test_playlist_page_renames_removes_songs_and_deletes(): void
    {
        $user = User::factory()->create();
        $playlist = $user->playlists()->create(['name' => 'Mix']);
        $this->actingAs($user)->postJson("/library/playlists/{$playlist->id}/tracks/3135556")->assertOk();

        Livewire::actingAs($user)->test(MyPlaylist::class, ['playlist' => $playlist])
            ->call('edit')->set('name', 'Sunday')->set('description', 'Slow songs')->call('save')
            ->assertHasNoErrors()->assertSet('editing', false)
            ->call('removeTrack', '3135556');
        $this->assertSame(['Sunday', 'Slow songs'], [$playlist->fresh()->name, $playlist->fresh()->description]);
        $this->assertSame(0, $playlist->tracks()->count());

        Livewire::actingAs($user)->test(MyPlaylist::class, ['playlist' => $playlist])
            ->call('edit')->set('name', '')->call('save')->assertHasErrors('name');

        Livewire::actingAs($user)->test(MyPlaylist::class, ['playlist' => $playlist])
            ->call('delete')->assertRedirect(route('library'));
        $this->assertModelMissing($playlist);
    }

    public function test_others_cannot_open_or_change_a_playlist_through_the_page(): void
    {
        $playlist = User::factory()->create()->playlists()->create(['name' => 'Mine']);

        Livewire::actingAs(User::factory()->create())->test(MyPlaylist::class, ['playlist' => $playlist])->assertNotFound();
        $this->assertModelExists($playlist);
    }

    public function test_library_creates_a_playlist(): void
    {
        $user = User::factory()->create();

        Livewire::actingAs($user)->test(Library::class)->set('name', 'Fresh')->call('createPlaylist')->assertHasNoErrors();
        $playlist = $user->playlists()->firstOrFail();

        $this->assertSame('Fresh', $playlist->name);
    }

    public function test_library_cover_is_split_by_the_number_of_song_covers_up_to_four(): void
    {
        $user = User::factory()->create();
        $covers = array_map(fn ($i) => "https://cdn-images.dzcdn.net/images/cover/c$i/250x250.jpg", range(1, 6));
        $ids = [];
        foreach ([1, 2, 3, 6] as $n) {
            $playlist = $user->playlists()->create(['name' => "List $n"]);
            $playlist->forceFill(['covers' => array_slice($covers, 0, $n)])->save();
            $ids[] = $playlist->id;
        }

        $html = $this->actingAs($user)->get('/library')->assertOk()->getContent();
        $images = function (string $id) use ($html) {
            $card = substr($html, strpos($html, "/library/playlists/$id\""));

            return substr_count(substr($card, 0, strpos($card, '</a>')), '<img');
        };

        $this->assertSame([1, 2, 3, 4], array_map($images, $ids));
    }
}
