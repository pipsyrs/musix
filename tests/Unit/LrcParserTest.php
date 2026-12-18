<?php

namespace Tests\Unit;

use App\Music\LyricsService;
use PHPUnit\Framework\TestCase;

class LrcParserTest extends TestCase
{
    public function test_parses_and_sorts_timestamps(): void
    {
        $lines = LyricsService::parseLrc("[ar:Someone]\n[00:12.50]Second\n[00:01.00][01:00.00]Chorus\n[00:05]Plain\n");

        $this->assertSame([[1.0, 'Chorus'], [5.0, 'Plain'], [12.5, 'Second'], [60.0, 'Chorus']], $lines);
    }
}
