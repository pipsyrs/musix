<?php

namespace App\Music;

use App\Models\User;
use App\Models\UserDevice;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Devices of one account that have Musix open. Each tab checks in every few seconds; the device
 * that started playing most recently is the active one, and the others pause and offer to take over.
 */
class Devices
{
    public const KINDS = ['phone', 'tablet', 'computer'];

    public const ACTIONS = ['transfer', 'play', 'pause', 'next', 'prev'];

    /** Saves a check-in and returns the devices online, the active one and any waiting command. */
    public function checkIn(User $user, array $data): array
    {
        $device = $this->touch($user, $data);
        $rev = $data['state']['rev'] ?? null;

        // Clear only the command read here: one that arrives meanwhile waits for the next check-in.
        if ($command = $device->command) {
            $user->devices()->whereKey($device->id)->where('command->id', $command['id'])->update(['command' => null]);
        }

        $online = $user->devices()->online()->orderBy('created_at')->get();
        $active = $this->active($online);

        return [
            'active' => $active?->device_id,
            'need_session' => $rev !== null && $device->session_rev !== $rev,
            'command' => $command,
            'devices' => $online->map(fn (UserDevice $d) => $this->present($d, $device, $active))->values(),
        ];
    }

    /** The queue of one device, so another one can carry on where it is. */
    public function session(User $user, string $deviceId): ?array
    {
        $device = $user->devices()->where('device_id', $deviceId)->first();
        if (! $device?->session || empty($device->session['queue'])) {
            return null;
        }

        return [
            'session' => $device->session,
            'state' => $this->present($device, null, null) + ['index' => (int) ($device->state['index'] ?? 0)],
        ];
    }

    /** Queues a command for another device. Returns an error message, or null when sent. */
    public function command(User $user, string $senderId, string $targetId, string $action, ?string $fromId): ?string
    {
        $target = $user->devices()->online()->where('device_id', $targetId)->first();
        if (! $target) {
            return __('That device is no longer connected.');
        }

        $sender = $user->devices()->where('device_id', $senderId)->first();
        $command = ['id' => (string) Str::uuid(), 'action' => $action, 'by' => $sender?->name];

        if ($action === 'transfer') {
            $from = $user->devices()->where('device_id', $fromId ?? $senderId)->first();
            if (! $from?->session || empty($from->session['queue'])) {
                return __('Nothing is playing yet.');
            }
            if ($from->is($target)) {
                return null; // already playing there
            }
            $command['from'] = $from->device_id;
            $target->activated_ms = $this->nowMs(); // the others pause as soon as they check in
        }

        $target->command = $command;
        $target->save();

        return null;
    }

    /** The tab is closing: drop it from the list straight away. */
    public function leave(User $user, string $deviceId): void
    {
        $user->devices()->where('device_id', $deviceId)->update(['last_seen_at' => null]);
    }

    private function touch(User $user, array $data, bool $retry = true): UserDevice
    {
        $device = $user->devices()->firstOrNew(['device_id' => $data['device']]);
        if (! $device->exists) {
            $this->makeRoom($user);
        }

        $device->fill(['name' => $data['name'], 'kind' => $data['kind']]);
        $device->state = $data['state'] ?? null;
        $device->last_seen_at = now();
        if (! empty($data['claim'])) {
            $device->activated_ms = $this->nowMs();
        }
        if (! empty($data['session'])) {
            $device->session = Arr::only($data['session'], ['queue', 'shuffle', 'repeat']);
            $device->session_rev = $data['session']['rev'];
        }

        try {
            $device->save();
        } catch (UniqueConstraintViolationException $e) {
            // Two first check-ins of the same tab raced: update the row the other one made.
            if (! $retry) {
                throw $e;
            }

            return $this->touch($user, $data, false);
        }

        return $device;
    }

    /** Forgets old devices, and the least recent ones past the per-user cap. */
    private function makeRoom(User $user): void
    {
        $user->devices()->where(fn ($q) => $q->whereNull('last_seen_at')
            ->orWhere('last_seen_at', '<', now()->subHours(config('music.devices.keep_hours'))))->delete();

        $over = $user->devices()->count() - config('music.devices.max_per_user') + 1;
        if ($over > 0) {
            $user->devices()->orderBy('last_seen_at')->limit($over)->get()->each->delete();
        }
    }

    /** @param Collection<int, UserDevice> $online */
    private function active(Collection $online): ?UserDevice
    {
        return $online->whereNotNull('activated_ms')->sortByDesc('activated_ms')->first();
    }

    private function present(UserDevice $d, ?UserDevice $self, ?UserDevice $active): array
    {
        $state = $d->state ?? [];
        $playing = (bool) ($state['playing'] ?? false);
        $time = (float) ($state['time'] ?? 0);
        $duration = (float) ($state['duration'] ?? 0);
        // The time was read at the last check-in: carry it forward while the song plays.
        if ($playing && $d->last_seen_at) {
            $time += max(0, $d->last_seen_at->diffInMilliseconds(now())) / 1000;
            $time = $duration > 0 ? min($time, $duration) : $time;
        }

        return [
            'id' => $d->device_id,
            'name' => $d->name,
            'kind' => $d->kind,
            'self' => $self !== null && $d->is($self),
            'active' => $active !== null && $d->is($active),
            'playing' => $playing,
            'track' => $state['track'] ?? null,
            'time' => round($time, 2),
            'duration' => $duration,
        ];
    }

    private function nowMs(): int
    {
        return (int) floor(microtime(true) * 1000);
    }
}
