<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as GoogleUser;
use Mockery;
use Tests\TestCase;

class GoogleAuthTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.google.client_id' => 'id', 'services.google.client_secret' => 'secret']);
    }

    private function google(string $email, bool $verified = true, string $id = 'g-123'): void
    {
        $user = (new GoogleUser)->map(['id' => $id, 'name' => 'Pips', 'email' => $email])
            ->setRaw(['email_verified' => $verified]);
        $provider = Mockery::mock();
        $provider->shouldReceive('user')->andReturn($user);
        Socialite::shouldReceive('driver')->with('google')->andReturn($provider);
    }

    public function test_hidden_when_not_configured(): void
    {
        config(['services.google.client_id' => null]);

        $this->get('/auth/google/redirect')->assertNotFound();
        $this->get('/login')->assertOk()->assertDontSee('/auth/google/redirect');
    }

    public function test_redirects_to_google(): void
    {
        $this->get('/login')->assertSee('/auth/google/redirect');
        $this->get('/auth/google/redirect')->assertRedirectContains('accounts.google.com');
    }

    public function test_creates_a_verified_account(): void
    {
        $this->google('Pips@Gmail.com');

        $this->get('/auth/google/callback')->assertRedirect(route('home'));

        $user = User::where('email', 'pips@gmail.com')->firstOrFail();
        $this->assertAuthenticatedAs($user);
        $this->assertTrue($user->hasVerifiedEmail());
        $this->assertSame('g-123', $user->google_id);
        $this->assertNull($user->password);
    }

    public function test_links_existing_account_and_drops_unverified_password(): void
    {
        // Someone registered this address first but never proved they own it.
        $squatter = User::factory()->unverified()->create(['email' => 'pips@gmail.com', 'password' => 'secret123']);
        $this->google('pips@gmail.com');

        $this->get('/auth/google/callback')->assertRedirect(route('home'));

        $squatter->refresh();
        $this->assertSame('g-123', $squatter->google_id);
        $this->assertNull($squatter->password);
        $this->assertTrue($squatter->hasVerifiedEmail());
    }

    public function test_keeps_password_of_verified_account(): void
    {
        $user = User::factory()->create(['email' => 'pips@gmail.com', 'password' => 'secret123']);
        $this->google('pips@gmail.com');

        $this->get('/auth/google/callback');

        $this->assertNotNull($user->fresh()->password);
        $this->assertAuthenticatedAs($user);
    }

    public function test_refuses_unverified_google_email_and_blocked_accounts(): void
    {
        $this->google('new@gmail.com', verified: false);
        $this->get('/auth/google/callback')->assertRedirect(route('login'));
        $this->assertGuest();
        $this->assertDatabaseMissing('users', ['email' => 'new@gmail.com']);

        User::factory()->blocked()->create(['email' => 'blocked@gmail.com']);
        $this->google('blocked@gmail.com', id: 'g-999');
        $this->get('/auth/google/callback')->assertRedirect(route('login'))->assertSessionHas('status');
        $this->assertGuest();
    }
}
