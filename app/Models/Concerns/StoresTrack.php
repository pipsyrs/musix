<?php

namespace App\Models\Concerns;

use App\Music\Data\Track;

/** A row that keeps a Deezer track snapshot, so lists render without API calls. */
trait StoresTrack
{
    public function toTrack(): Track
    {
        return Track::fromSnapshot(['id' => $this->external_id] + ($this->snapshot ?? []));
    }

    /** Columns for a new row. Metadata always comes from Deezer, never from the client. */
    public static function attributesFor(Track $track): array
    {
        return [
            'external_id' => $track->id,
            'title' => mb_substr($track->title, 0, 255),
            'artist_name' => mb_substr($track->artistName, 0, 255),
            'snapshot' => $track->toSnapshot(),
        ];
    }
}
