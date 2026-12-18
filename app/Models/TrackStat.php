<?php

namespace App\Models;

use App\Music\Data\Track;
use Illuminate\Database\Eloquent\Model;

/** How popular a song is on this site, across every visitor. See App\Music\Trending. */
class TrackStat extends Model
{
    protected $primaryKey = 'track_id';

    protected $keyType = 'string';

    public $incrementing = false;

    public $timestamps = false;

    protected $fillable = ['track_id', 'genre', 'score', 'plays', 'searches', 'clicks', 'snapshot', 'last_at'];

    protected $attributes = ['plays' => 0, 'searches' => 0, 'clicks' => 0];

    protected function casts(): array
    {
        return ['score' => 'float', 'snapshot' => 'array', 'last_at' => 'datetime'];
    }

    public function toTrack(): Track
    {
        return Track::fromSnapshot(['id' => $this->track_id] + ($this->snapshot ?? []));
    }
}
