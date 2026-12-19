<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A playlist a user made. Private: see App\Policies\UserPlaylistPolicy. */
class UserPlaylist extends Model
{
    use HasUuids;

    /** Distinct song covers kept per playlist; the library shows a random few. */
    public const MAX_COVERS = 12;

    protected $fillable = ['name', 'description'];

    protected function casts(): array
    {
        return ['covers' => 'array'];
    }

    /** Validation for name and description, shared by the JSON API and the Livewire pages. */
    public static function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:80'],
            'description' => ['nullable', 'string', 'max:300'],
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function tracks(): HasMany
    {
        return $this->hasMany(UserPlaylistTrack::class)->orderBy('position')->orderBy('id');
    }

    public function url(): string
    {
        return route('library.playlist', $this);
    }
}
