<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LocaleTest extends TestCase
{
    use RefreshDatabase;

    public function test_english_is_the_default(): void
    {
        $this->get('/login')->assertOk()->assertSee('<html lang="en">', false)->assertSee('Remember me on this device');
    }

    public function test_visitor_can_switch_to_indonesian(): void
    {
        $this->from('/login')->post('/locale/id')
            ->assertRedirect('/login')
            ->assertCookie('locale', 'id');

        $this->withCookie('locale', 'id')->get('/login')
            ->assertSee('<html lang="id">', false)->assertSee('Ingat saya di perangkat ini');
    }

    public function test_unknown_locales_and_foreign_referrers_are_ignored(): void
    {
        $this->post('/locale/fr')->assertNotFound();
        $this->withCookie('locale', 'fr')->get('/login')->assertSee('<html lang="en">', false);
        $this->from('https://evil.example/phish')->post('/locale/id')->assertRedirect(route('home'));
    }

    public function test_validation_messages_follow_the_language(): void
    {
        $this->withCookie('locale', 'id')->get('/register')->assertSee('Minimal 8 karakter');
        app()->setLocale('id');
        $this->assertSame('Email ini sudah terdaftar. Silakan masuk.', __('validation.custom.email.unique'));
    }
}
