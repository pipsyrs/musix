<?php

namespace Tests\Feature;

use App\Livewire\Auth\Login;
use App\Livewire\Auth\Register;
use App\Models\User;
use App\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_register_and_must_verify_email(): void
    {
        Notification::fake();

        Livewire::test(Register::class)
            ->set('name', 'Pips')->set('email', 'Pips@Example.test')
            ->set('password', 'secret123')->set('password_confirmation', 'secret123')
            ->call('register')
            ->assertHasNoErrors()->assertRedirect(route('verification.notice'));

        $user = User::where('email', 'pips@example.test')->firstOrFail();
        $this->assertAuthenticatedAs($user);
        $this->assertFalse($user->hasVerifiedEmail());
        Notification::assertSentTo($user, VerifyEmail::class);
    }

    public function test_register_validates_password(): void
    {
        Livewire::test(Register::class)
            ->set('name', 'Pips')->set('email', 'pips@example.test')
            ->set('password', 'short')->set('password_confirmation', 'short')
            ->call('register')
            ->assertHasErrors('password');

        $this->assertGuest();
    }

    public function test_login_and_wrong_password(): void
    {
        User::factory()->create(['email' => 'a@example.test', 'password' => 'secret123']);

        Livewire::test(Login::class)->set('email', 'a@example.test')->set('password', 'nope')
            ->call('login')->assertHasErrors('email')->assertSet('password', '');
        $this->assertGuest();

        Livewire::test(Login::class)->set('email', 'a@example.test')->set('password', 'secret123')
            ->call('login')->assertRedirect(route('home'));
        $this->assertAuthenticated();
    }

    public function test_login_is_rate_limited(): void
    {
        User::factory()->create(['email' => 'a@example.test', 'password' => 'secret123']);

        for ($i = 0; $i < 5; $i++) {
            Livewire::test(Login::class)->set('email', 'a@example.test')->set('password', 'wrong')->call('login');
        }

        Livewire::test(Login::class)->set('email', 'a@example.test')->set('password', 'secret123')
            ->call('login')->assertHasErrors('email');
        $this->assertGuest();
    }

    public function test_logout_requires_post_and_signs_out(): void
    {
        $this->actingAs(User::factory()->create());

        $this->get('/logout')->assertMethodNotAllowed();
        $this->post('/logout')->assertRedirect(route('home'));
        $this->assertGuest();
    }
}
