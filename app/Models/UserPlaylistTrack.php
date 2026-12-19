<?php

namespace App\Models;

use App\Models\Concerns\StoresTrack;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UserPlaylistTrack extends Model
{
    use HasUuids, StoresTrack;

    protected $fillable = ['external_id', 'title', 'artist_name', 'snapshot', 'position'];

    protected function casts(): array
    {
        return ['snapshot' => 'array', 'position' => 'integer'];
    }

    public function playlist(): BelongsTo
    {
        return $this->belongsTo(UserPlaylist::class, 'user_playlist_id');
    }
}
