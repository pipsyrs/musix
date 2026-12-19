<?php

namespace App\Music\Data;

/** An album or a playlist: a named, ordered list of tracks. */
final readonly class Playlist
{
    /** @param  list<Track>  $tracks */
    public function __construct(
        public string $type, // album | playlist
        public string $id,
        public string $name,
        public ?string $owner,
        public ?string $artwork,
        public int $trackCount = 0,
        public ?string $description = null,
        public ?string $year = null,
        public ?string $ownerId = null,
        public array $tracks = [],
        public ?int $genreId = null, // Deezer genre, albums only
        public ?string $recordType = null, // album | single | ep, albums only
    ) {}

    public function url(): string
    {
        return route($this->type === 'album' ? 'album.show' : 'playlist.show', $this->id);
    }

    public function withTracks(array $tracks): self
    {
        return new self($this->type, $this->id, $this->name, $this->owner, $this->artwork,
            max($this->trackCount, count($tracks)), $this->description, $this->year, $this->ownerId, $tracks, $this->genreId ?? null, $this->recordType ?? null);
    }

    /** "Single" or "EP"; null for full albums and playlists. */
    public function recordLabel(): ?string
    {
        // `??`: objects cached before this field existed lack it.
        return ['single' => 'Single', 'ep' => 'EP'][$this->recordType ?? ''] ?? null;
    }

    public function ownerUrl(): ?string
    {
        return $this->type === 'album' && $this->ownerId ? route('artist.show', $this->ownerId) : null;
    }
}
