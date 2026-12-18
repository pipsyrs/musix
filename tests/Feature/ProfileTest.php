<?php

namespace Tests\Feature;

use App\Livewire\Pages\Profile;
use App\Models\User;
use App\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_sent_to_login(): void
    {
        $this->get('/profile')->assertRedirect('/login');
    }

    public function test_profile_page_shows_the_account(): void
    {
        $user = User::factory()->create(['name' => 'Rani']);

        $this->actingAs($user)->get('/profile')->assertOk()->assertSee('Rani')->assertSee($user->email)->assertSee('Favorites');
    }

    public function test_user_changes_name_without_a_password(): void
    {
        $user = User::factory()->create();

        Livewire::actingAs($user)->test(Profile::class)->set('name', '  Dewi ')->call('saveProfile')->assertHasNoErrors();

        $this->assertSame('Dewi', $user->fresh()->name);
    }

    public function test_changing_email_needs_the_password_and_a_new_verification(): void
    {
        Notification::fake();
        $user = User::factory()->create(['password' => 'secret-pass1']);

        Livewire::actingAs($user)->test(Profile::class)->set('email', 'new@example.com')->set('email_password', 'wrong-pass1')
            ->call('saveProfile')->assertHasErrors('email_password');
        $this->assertNotSame('new@example.com', $user->fresh()->email);

        Livewire::actingAs($user)->test(Profile::class)->set('email', 'New@Example.com')->set('email_password', 'secret-pass1')
            ->call('saveProfile')->assertHasNoErrors();

        $user->refresh();
        $this->assertSame('new@example.com', $user->email);
        $this->assertNull($user->email_verified_at);
        Notification::assertSentTo($user, VerifyEmail::class);
    }

    public function test_email_must_be_unique(): void
    {
        User::factory()->create(['email' => 'taken@example.com']);
        $user = User::factory()->create(['password' => 'secret-pass1']);

        Livewire::actingAs($user)->test(Profile::class)->set('email', 'taken@example.com')->set('email_password', 'secret-pass1')
            ->call('saveProfile')->assertHasErrors('email');
    }

    public function test_google_only_accounts_cannot_change_email_but_can_set_a_password(): void
    {
        $user = User::factory()->create(['password' => null]);

        Livewire::actingAs($user)->test(Profile::class)->set('email', 'other@example.com')->call('saveProfile')->assertHasErrors('email');

        Livewire::actingAs($user)->test(Profile::class)->set('password', 'brand-new1')->set('password_confirmation', 'brand-new1')
            ->call('savePassword')->assertHasNoErrors();
        $this->assertTrue(Hash::check('brand-new1', $user->fresh()->password));
    }

    public function test_changing_password_checks_the_old_one_and_signs_out_other_devices(): void
    {
        config(['session.driver' => 'database']);
        $user = User::factory()->create(['password' => 'secret-pass1']);
        DB::table('sessions')->insert(['id' => 'other-device', 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()]);

        Livewire::actingAs($user)->test(Profile::class)->set('current_password', 'wrong-pass1')
            ->set('password', 'brand-new1')->set('password_confirmation', 'brand-new1')
            ->call('savePassword')->assertHasErrors('current_password');
        $this->assertDatabaseHas('sessions', ['id' => 'other-device']);

        Livewire::actingAs($user)->test(Profile::class)->set('current_password', 'secret-pass1')
            ->set('password', 'brand-new1')->set('password_confirmation', 'brand-new1')
            ->call('savePassword')->assertHasNoErrors();
        $this->assertTrue(Hash::check('brand-new1', $user->fresh()->password));
        $this->assertDatabaseMissing('sessions', ['id' => 'other-device']);
    }

    public function test_password_guesses_are_limited(): void
    {
        $user = User::factory()->create(['password' => 'secret-pass1']);
        $page = Livewire::actingAs($user)->test(Profile::class)->set('password', 'brand-new1')->set('password_confirmation', 'brand-new1');

        foreach (range(1, 6) as $i) {
            $page->set('current_password', "wrong-$i")->call('savePassword');
        }
        $page->set('current_password', 'secret-pass1')->call('savePassword')->assertHasErrors('current_password');

        $this->assertFalse(Hash::check('brand-new1', $user->fresh()->password));
    }
}
