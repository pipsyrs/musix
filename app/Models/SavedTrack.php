<?php

namespace App\Models;

use App\Music\Data\Track;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SavedTrack extends Model
{
    protected $fillable = ['external_id', 'title', 'artist_name', 'snapshot'];

    protected $attributes = ['provider' => 'deezer'];

    protected function casts(): array
    {
        return ['snapshot' => 'array'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function toTrack(): Track
    {
        return Track::fromSnapshot(['id' => $this->external_id] + $this->snapshot);
    }
}
