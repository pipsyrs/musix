<?php

namespace App\Music\Data;

final readonly class Track
{
    public function __construct(
        public string $id,
        public string $title,
        public string $artistName,
        public ?string $artistId,
        public ?string $albumId,
        public ?string $albumTitle,
        public ?string $artwork,
        public ?string $artworkLarge,
        public int $duration,
        public bool $explicit = false,
        public ?string $isrc = null, // recording code, shared by every release of the same recording
    ) {}

    public function url(): string
    {
        return route('track.show', $this->id);
    }

    public function artistUrl(): ?string
    {
        return $this->artistId ? route('artist.show', $this->artistId) : null;
    }

    public function albumUrl(): ?string
    {
        return $this->albumId ? route('album.show', $this->albumId) : null;
    }

    /** Shape consumed by the client-side player. */
    public function toPlayer(): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'artist' => $this->artistName,
            'artwork' => $this->artwork,
            'artworkLarge' => $this->artworkLarge ?? $this->artwork,
            'duration' => $this->duration,
            'url' => $this->url(),
            'artistUrl' => $this->artistUrl(),
        ];
    }

    /** Compact snapshot stored with a user's saved track. */
    public function toSnapshot(): array
    {
        return get_object_vars($this);
    }

    public static function fromSnapshot(array $s): self
    {
        return new self(
            id: (string) $s['id'],
            title: (string) ($s['title'] ?? ''),
            artistName: (string) ($s['artistName'] ?? ''),
            artistId: $s['artistId'] ?? null,
            albumId: $s['albumId'] ?? null,
            albumTitle: $s['albumTitle'] ?? null,
            artwork: $s['artwork'] ?? null,
            artworkLarge: $s['artworkLarge'] ?? null,
            duration: (int) ($s['duration'] ?? 0),
            explicit: (bool) ($s['explicit'] ?? false),
            isrc: isset($s['isrc']) && is_string($s['isrc']) ? $s['isrc'] : null,
        );
    }
}
