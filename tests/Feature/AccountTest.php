<?php

namespace Tests\Feature;

use App\Enums\AccountStatus;
use App\Enums\Role;
use App\Livewire\Auth\Login;
use App\Livewire\Auth\Register;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class AccountTest extends TestCase
{
    use RefreshDatabase;

    public function test_new_accounts_are_active_users(): void
    {
        Livewire::test(Register::class)
            ->set('name', 'Pips')->set('email', 'pips@example.test')
            ->set('password', 'secret123')->set('password_confirmation', 'secret123')
            ->call('register');

        $user = User::where('email', 'pips@example.test')->firstOrFail();
        $this->assertSame(Role::User, $user->role);
        $this->assertSame(AccountStatus::Active, $user->status);
    }

    public function test_role_status_and_google_id_cannot_be_mass_assigned(): void
    {
        $user = User::create(['name' => 'X', 'email' => 'x@example.test', 'password' => 'secret123',
            'role' => 'superadmin', 'status' => 'blocked', 'google_id' => '123', 'email_verified_at' => now()]);

        $user->refresh();
        $this->assertSame(Role::User, $user->role);
        $this->assertSame(AccountStatus::Active, $user->status);
        $this->assertNull($user->google_id);
        $this->assertNull($user->email_verified_at);
    }

    public function test_command_sets_role_and_status(): void
    {
        $user = User::factory()->create(['email' => 'admin@example.test']);

        $this->artisan('user:set', ['email' => 'Admin@Example.test', '--role' => 'superadmin'])
            ->expectsOutput('admin@example.test: role superadmin, status active.')
            ->assertSuccessful();
        $this->artisan('user:set', ['email' => 'admin@example.test', '--status' => 'blocked'])->assertSuccessful();

        $user->refresh();
        $this->assertTrue($user->isSuperadmin());
        $this->assertTrue($user->isBlocked());
    }

    public function test_command_rejects_bad_input(): void
    {
        User::factory()->create(['email' => 'u@example.test']);

        $this->artisan('user:set', ['email' => 'u@example.test'])->assertExitCode(2);
        $this->artisan('user:set', ['email' => 'u@example.test', '--role' => 'admin'])->assertExitCode(2);
        $this->artisan('user:set', ['email' => 'u@example.test', '--status' => 'banned'])->assertExitCode(2);
        $this->artisan('user:set', ['email' => 'missing@example.test', '--status' => 'blocked'])->assertFailed();
        $this->assertFalse(User::where('email', 'u@example.test')->first()->isBlocked());
    }

    public function test_blocked_account_cannot_sign_in(): void
    {
        User::factory()->blocked()->create(['email' => 'b@example.test', 'password' => 'secret123']);

        Livewire::test(Login::class)->set('email', 'b@example.test')->set('password', 'secret123')
            ->call('login')->assertHasErrors('email');

        $this->assertGuest();
    }

    public function test_blocked_account_is_signed_out_on_next_request(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->get('/library')->assertOk();

        $user->forceFill(['status' => AccountStatus::Blocked])->save();

        $this->get('/library')->assertRedirect(route('login'));
        $this->assertGuest();
        $this->actingAs($user->fresh())->postJson('/library/tracks/3135556')->assertForbidden();
    }
}
