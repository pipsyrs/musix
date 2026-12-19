<?php

namespace App\Models;

use App\Enums\AccountStatus;
use App\Enums\Role;
use App\Notifications\VerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasUuids, Notifiable;

    /** Role, status and google_id are never mass assignable: see `php artisan user:set`. */
    protected $attributes = [
        'role' => 'user',
        'status' => 'active',
    ];

    /** @var list<string> */
    protected $fillable = [
        'name',
        'email',
        'password',
    ];

    /** @var list<string> */
    protected $hidden = [
        'password',
        'remember_token',
        'google_id',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'role' => Role::class,
            'status' => AccountStatus::class,
        ];
    }

    /** Sent in the language the visitor is using right now. */
    public function sendEmailVerificationNotification(): void
    {
        $this->notify((new VerifyEmail)->locale(app()->getLocale()));
    }

    public function isSuperadmin(): bool
    {
        return $this->role === Role::Superadmin;
    }

    public function isBlocked(): bool
    {
        return $this->status === AccountStatus::Blocked;
    }

    public function savedTracks(): HasMany
    {
        return $this->hasMany(SavedTrack::class)->where('provider', 'deezer');
    }

    public function playlists(): HasMany
    {
        return $this->hasMany(UserPlaylist::class);
    }

    public function devices(): HasMany
    {
        return $this->hasMany(UserDevice::class);
    }

    /** Google-only accounts have no password until they set one. */
    public function hasPassword(): bool
    {
        return filled($this->getAuthPassword());
    }

    /** @return list<string> Deezer track ids, used by the player's save buttons */
    public function savedTrackIds(): array
    {
        return $this->savedTracks()->pluck('external_id')->all();
    }
}
