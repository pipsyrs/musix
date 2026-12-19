<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** How much a user likes one artist, album, genre or track. */
class TasteSignal extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $fillable = ['user_id', 'type', 'ref', 'score', 'data', 'last_at'];

    protected function casts(): array
    {
        return ['score' => 'float', 'data' => 'array', 'last_at' => 'datetime'];
    }
}
