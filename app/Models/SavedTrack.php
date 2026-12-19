<?php

namespace App\Models;

use App\Models\Concerns\StoresTrack;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A favourite song. */
class SavedTrack extends Model
{
    use HasUuids, StoresTrack;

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
}
