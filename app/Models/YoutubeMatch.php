<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class YoutubeMatch extends Model
{
    protected $primaryKey = 'track_id';

    protected $keyType = 'string';

    public $incrementing = false;

    public $timestamps = false;

    protected $fillable = ['track_id', 'video_id', 'candidates', 'resolved_at'];

    protected function casts(): array
    {
        return ['candidates' => 'array', 'resolved_at' => 'datetime'];
    }

    /** Ranked official uploads, best first. */
    public function videos(): array
    {
        return $this->candidates ?? array_filter([$this->video_id]);
    }
}
