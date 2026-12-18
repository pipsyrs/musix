<?php

namespace App\Music\Data;

final readonly class Artist
{
    public function __construct(
        public string $id,
        public string $name,
        public ?string $avatar,
        public ?string $cover = null,
        public ?int $fans = null,
        public ?int $albumCount = null,
    ) {}

    public function url(): string
    {
        return route('artist.show', $this->id);
    }
}
