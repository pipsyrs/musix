<?php

namespace App\Policies;

use App\Models\User;
use App\Models\UserPlaylist;
use Illuminate\Auth\Access\Response;

/** Playlists are private: only their owner sees or changes them. Others get a 404, not a hint. */
class UserPlaylistPolicy
{
    public function view(User $user, UserPlaylist $playlist): Response
    {
        return $this->owns($user, $playlist);
    }

    public function update(User $user, UserPlaylist $playlist): Response
    {
        return $this->owns($user, $playlist);
    }

    public function delete(User $user, UserPlaylist $playlist): Response
    {
        return $this->owns($user, $playlist);
    }

    private function owns(User $user, UserPlaylist $playlist): Response
    {
        return (int) $user->id === (int) $playlist->user_id ? Response::allow() : Response::denyAsNotFound();
    }
}
