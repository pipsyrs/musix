<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\FakesMusic;
use Tests\TestCase;

class PagesTest extends TestCase
{
    use FakesMusic, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['music.youtube.api_key' => null]);
        $this->fakeMusic();
    }

    public function test_public_pages_render(): void
    {
        $this->get('/')->assertOk()->assertSee('Harder, Better, Faster, Stronger')->assertSee('Top Indonesia')->assertSee('Discovery');
        $this->get('/search?q=daft')->assertOk()->assertSee('Harder, Better, Faster, Stronger')->assertSee('Daft Punk');
        $this->get('/genre/pop')->assertOk()->assertSee('Pop');
        $this->get('/track/3135556')->assertOk()->assertSee('Discovery')->assertSee('MusicRecording', false);
        $this->get('/artist/27')->assertOk()->assertSee('One More Time');
        $this->get('/album/302127')->assertOk()->assertSee('Discovery')->assertSee('MusicAlbum', false);
        $this->get('/playlist/1116188761')->assertOk()->assertSee('Top Indonesia');
    }

    public function test_untrusted_metadata_is_escaped(): void
    {
        $this->get('/')->assertOk()
            ->assertDontSee('<script>alert(1)</script>', false)
            ->assertDontSee('javascript:alert(1)', false);
    }

    public function test_unknown_things_return_404(): void
    {
        $this->get('/genre/not-a-genre')->assertNotFound();
        $this->get('/track/999')->assertNotFound();
        $this->get('/track/abc')->assertNotFound();
        $this->get('/play/999')->assertNotFound();
    }

    public function test_play_falls_back_to_preview_without_youtube(): void
    {
        $this->getJson('/play/3135556')->assertOk()
            ->assertJson(['videos' => []])
            ->assertJsonPath('preview', fn ($url) => str_starts_with($url, 'https://cdnt-preview.dzcdn.net/'));
    }

    public function test_security_headers_are_sent(): void
    {
        $csp = $this->get('/login')
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->headers->get('Content-Security-Policy');

        $this->assertStringContainsString("frame-ancestors 'none'", $csp);
        $this->assertStringContainsString('frame-src https://www.youtube-nocookie.com', $csp);
        $this->assertMatchesRegularExpression("/script-src 'self' 'nonce-[A-Za-z0-9]+'/", $csp);
    }

    public function test_lyrics_endpoint_and_sitemap(): void
    {
        $this->getJson('/lyrics/3135556')->assertOk()
            ->assertJsonPath('synced.0', [1.5, 'Work it'])
            ->assertJsonPath('plain', "Work it\nMake it");

        $this->get('/sitemap.xml')->assertOk()
            ->assertHeader('Content-Type', 'application/xml; charset=UTF-8')
            ->assertSee('/track/3135556', false)
            ->assertSee('/album/302127', false);
    }
}
