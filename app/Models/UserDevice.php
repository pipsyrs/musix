<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A browser tab where a signed-in user has Musix open. See App\Music\Devices. */
class UserDevice extends Model
{
    use HasUuids;

    protected $fillable = ['device_id', 'name', 'kind'];

    protected function casts(): array
    {
        return [
            'state' => 'array',
            'session' => 'array',
            'command' => 'array',
            'activated_ms' => 'integer',
            'last_seen_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function scopeOnline(Builder $query): void
    {
        $query->where('last_seen_at', '>=', now()->subSeconds(config('music.devices.online_seconds')));
    }
}
