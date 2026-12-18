<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\FakesMusic;
use Tests\TestCase;

class LibraryTest extends TestCase
{
    use FakesMusic, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fakeMusic();
    }

    public function test_guests_cannot_save_or_view_library(): void
    {
        $this->postJson('/library/tracks/3135556')->assertUnauthorized();
        $this->get('/library')->assertRedirect('/login');
        $this->get('/library/favorites')->assertRedirect('/login');
    }

    public function test_user_can_save_and_unsave_a_track(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->postJson('/library/tracks/3135556')->assertOk()->assertJson(['saved' => true]);
        $this->assertDatabaseHas('saved_tracks', ['user_id' => $user->id, 'provider' => 'deezer', 'external_id' => '3135556', 'title' => 'Harder, Better, Faster, Stronger']);
        $this->actingAs($user)->get('/library')->assertOk()->assertSee('Favorites')->assertSee('1 song');
        $this->actingAs($user)->get('/library/favorites')->assertOk()->assertSee('Harder, Better, Faster, Stronger')->assertSee('Play all')->assertSee('Shuffle')->assertSee('Add all to the queue');

        $this->actingAs($user)->postJson('/library/tracks/3135556')->assertOk()->assertJson(['saved' => false]);
        $this->assertDatabaseCount('saved_tracks', 0);
    }

    public function test_saved_tracks_are_private_to_each_user(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $this->actingAs($owner)->postJson('/library/tracks/3135556')->assertOk();

        $this->actingAs($other)->get('/library/favorites')->assertOk()->assertDontSee('Harder, Better, Faster, Stronger');
        // Toggling as another user only touches their own library.
        $this->actingAs($other)->postJson('/library/tracks/3135556')->assertJson(['saved' => true]);
        $this->assertDatabaseCount('saved_tracks', 2);
    }

    public function test_unknown_tracks_are_rejected(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->postJson('/library/tracks/999')->assertNotFound();
        $this->actingAs($user)->postJson('/library/tracks/abc')->assertNotFound();
        $this->assertDatabaseCount('saved_tracks', 0);
    }

    public function test_library_size_is_capped(): void
    {
        config(['music.library.max_tracks' => 0]);
        $user = User::factory()->create();

        $this->actingAs($user)->postJson('/library/tracks/3135556')->assertStatus(422);
    }
}
