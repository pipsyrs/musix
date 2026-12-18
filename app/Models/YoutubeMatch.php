<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class YoutubeMatch extends Model
{
    protected $primaryKey = 'track_id';

    protected $keyType = 'string';

    public $incrementing = false;

    public $timestamps = false;

    protected $fillable = ['track_id', 'isrc', 'video_id', 'candidates', 'resolved_at'];

    protected function casts(): array
    {
        return ['candidates' => 'array', 'resolved_at' => 'datetime'];
    }

    /** Ranked official uploads, best first. */
    public function videos(): array
    {
        return $this->candidates ?? array_filter([$this->video_id]);
    }

    /**
     * A found video rarely changes, so it is kept long. "Nothing found" is checked again
     * sooner: the official upload of a new release often appears later.
     */
    public function isFresh(): bool
    {
        return $this->resolved_at->gt(now()->subDays(self::ttlDays($this->videos() !== [])));
    }

    public static function ttlDays(bool $found): int
    {
        return max(1, (int) config($found ? 'music.youtube.match_ttl_days' : 'music.youtube.miss_ttl_days', $found ? 180 : 7));
    }
}
