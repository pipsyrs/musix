<?php

namespace Tests\Feature;

use App\Livewire\Auth\VerifyEmail as VerifyEmailPage;
use App\Models\User;
use App\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;
use Tests\Support\FakesMusic;
use Tests\TestCase;

class VerificationTest extends TestCase
{
    use FakesMusic, RefreshDatabase;

    private function link(User $user, ?string $email = null): string
    {
        return URL::temporarySignedRoute('verification.verify', now()->addHour(),
            ['id' => $user->id, 'hash' => sha1($email ?? $user->email)]);
    }

    public function test_unverified_users_cannot_use_the_library(): void
    {
        $user = User::factory()->unverified()->create();

        $this->actingAs($user)->get('/library')->assertRedirect(route('verification.notice'));
        $this->actingAs($user)->postJson('/library/tracks/3135556')->assertForbidden();
        $this->actingAs($user)->get('/email/verify')->assertOk()->assertSee($user->email);
    }

    public function test_signed_link_verifies_the_email(): void
    {
        $user = User::factory()->unverified()->create();

        $this->actingAs($user)->get($this->link($user))->assertRedirect(route('home'));
        $this->assertTrue($user->fresh()->hasVerifiedEmail());
    }

    public function test_tampered_or_foreign_links_are_rejected(): void
    {
        $user = User::factory()->unverified()->create();
        $other = User::factory()->unverified()->create();

        $this->actingAs($user)->get($this->link($user).'x')->assertForbidden();
        $this->actingAs($user)->get($this->link($user, 'other@example.test'))->assertForbidden();
        $this->actingAs($user)->get($this->link($other))->assertForbidden();
        $this->assertFalse($user->fresh()->hasVerifiedEmail());
    }

    public function test_resend_is_rate_limited(): void
    {
        Notification::fake();
        $user = User::factory()->unverified()->create();

        $page = Livewire::actingAs($user)->test(VerifyEmailPage::class);
        foreach (range(1, 3) as $i) {
            $page->call('resend')->assertHasNoErrors()->assertSet('sent', true);
        }
        $page->call('resend')->assertHasErrors('resend');

        Notification::assertSentToTimes($user, VerifyEmail::class, 3);
    }

    public function test_verification_email_uses_the_branded_template_and_language(): void
    {
        $user = User::factory()->unverified()->create(['name' => 'Pips']);

        app()->setLocale('id');
        $mail = (new VerifyEmail)->toMail($user);
        $html = (string) $mail->render();

        $this->assertSame('Konfirmasi email kamu untuk Musix', $mail->subject);
        $this->assertStringContainsString('Hai Pips', $html);
        $this->assertStringContainsString('#ece5d3', $html); // musix theme inlined
        $this->assertStringContainsString('/email/verify/'.$user->id.'/', $html);
    }
}
