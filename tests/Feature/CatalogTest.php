<?php

namespace Tests\Feature;

use App\Music\Deezer;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\Support\FakesMusic;
use Tests\TestCase;

class CatalogTest extends TestCase
{
    use FakesMusic;

    public function test_chart_maps_tracks_and_drops_unavailable_ones(): void
    {
        $this->fakeMusic();

        $tracks = app(Deezer::class)->chart(10);

        $this->assertSame(['3135556', '222'], array_map(fn ($t) => $t->id, $tracks));
        $this->assertSame('Daft Punk', $tracks[0]->artistName);
        $this->assertSame('302127', $tracks[0]->albumId);
        $this->assertNull($tracks[1]->artwork, 'non-https artwork URLs are dropped');
    }

    public function test_album_tracks_inherit_album_cover(): void
    {
        $this->fakeMusic();

        $album = app(Deezer::class)->album('302127');

        $this->assertSame('Discovery', $album->name);
        $this->assertSame('302127', $album->tracks[0]->albumId);
        $this->assertSame('https://cdn-images.dzcdn.net/b.jpg', $album->tracks[0]->artworkLarge);
    }

    public function test_failures_return_empty_and_are_not_cached(): void
    {
        Http::fake(['*' => Http::response('down', 503)]);

        $this->assertSame([], app(Deezer::class)->chart(10));
        $this->assertFalse(Cache::has('deezer:chart:0:10'));
    }

    public function test_deezer_error_payload_is_treated_as_not_found(): void
    {
        $this->fakeMusic();

        $this->assertNull(app(Deezer::class)->track('999'));
        $this->assertNull(app(Deezer::class)->track('not-a-number'));
    }
}
