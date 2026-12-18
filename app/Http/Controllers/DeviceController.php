<?php

namespace App\Http\Controllers;

use App\Music\Devices;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

/** "Play on": the signed-in user's open devices, and moving playback between them. */
class DeviceController extends Controller
{
    private const DEVICE_ID = ['required', 'string', 'regex:/^[A-Za-z0-9-]{8,64}$/'];

    public function __construct(private readonly Devices $devices) {}

    public function heartbeat(Request $request): JsonResponse
    {
        $data = $request->validate([
            'device' => self::DEVICE_ID,
            'name' => ['required', 'string', 'max:60'],
            'kind' => ['required', Rule::in(Devices::KINDS)],
            'claim' => ['sometimes', 'boolean'],
            'state' => ['nullable', 'array'],
            'state.playing' => ['sometimes', 'boolean'],
            'state.time' => ['sometimes', 'numeric', 'between:0,86400'],
            'state.duration' => ['sometimes', 'numeric', 'between:0,86400'],
            'state.index' => ['sometimes', 'integer', 'between:0,299'],
            'state.rev' => ['nullable', 'string', 'max:40'],
            'state.track' => ['nullable', 'array'],
            ...$this->trackRules('state.track', false),
            'session' => ['nullable', 'array'],
            'session.rev' => ['required_with:session', 'string', 'max:40'],
            'session.shuffle' => ['sometimes', 'boolean'],
            'session.repeat' => ['sometimes', Rule::in(['off', 'all', 'one'])],
            'session.queue' => ['required_with:session', 'array', 'min:1', 'max:300'],
            ...$this->trackRules('session.queue.*', true),
        ]);

        // Only known keys are stored and sent to the user's other devices.
        $data['state'] = isset($data['state']) ? $this->onlyKnown($data['state'], ['playing', 'time', 'duration', 'index', 'rev', 'track']) : null;
        if (isset($data['state']['track'])) {
            $data['state']['track'] = $this->track($data['state']['track']);
        }
        if (isset($data['session'])) {
            $data['session']['queue'] = array_map(fn (array $t) => $this->track($t), $data['session']['queue']);
        }

        return response()->json($this->devices->checkIn($request->user(), $data));
    }

    public function session(Request $request, string $device): JsonResponse
    {
        $session = $this->devices->session($request->user(), $device) ?? abort(404, __('Nothing is playing yet.'));

        return response()->json($session);
    }

    public function command(Request $request): JsonResponse
    {
        $data = $request->validate([
            'device' => self::DEVICE_ID,
            'target' => self::DEVICE_ID,
            'from' => ['nullable', ...array_slice(self::DEVICE_ID, 1)],
            'action' => ['required', Rule::in(Devices::ACTIONS)],
        ]);

        $error = $this->devices->command($request->user(), $data['device'], $data['target'], $data['action'], $data['from'] ?? null);

        return $error ? response()->json(['message' => $error], 422) : response()->json(['sent' => true]);
    }

    /** Sent with navigator.sendBeacon when the tab closes. */
    public function leave(Request $request): Response
    {
        $data = $request->validate(['device' => self::DEVICE_ID]);
        $this->devices->leave($request->user(), $data['device']);

        return response()->noContent();
    }

    /** The player's track shape. */
    private function trackRules(string $prefix, bool $required): array
    {
        $needed = $required ? 'required' : 'required_with:'.$prefix;

        return [
            "{$prefix}.id" => [$needed, 'string', 'regex:/^\d{1,20}$/'],
            "{$prefix}.title" => [$needed, 'string', 'max:300'],
            "{$prefix}.artist" => ['nullable', 'string', 'max:300'],
            "{$prefix}.artwork" => ['nullable', 'string', 'max:500'],
            "{$prefix}.artworkLarge" => ['nullable', 'string', 'max:500'],
            "{$prefix}.duration" => ['nullable', 'numeric', 'between:0,86400'],
            "{$prefix}.url" => ['nullable', 'string', 'max:500'],
            "{$prefix}.artistUrl" => ['nullable', 'string', 'max:500'],
        ];
    }

    /** Known fields only. Links must stay on this site and pictures must be https, else they are dropped. */
    private function track(array $t): array
    {
        $root = rtrim(url('/'), '/').'/';
        $local = fn ($v) => is_string($v) && str_starts_with($v, $root) ? $v : null;
        $https = fn ($v) => is_string($v) && str_starts_with(strtolower($v), 'https://') && filter_var($v, FILTER_VALIDATE_URL) ? $v : null;

        $t = $this->onlyKnown($t, ['id', 'title', 'artist', 'artwork', 'artworkLarge', 'duration', 'url', 'artistUrl']);
        foreach (['artwork', 'artworkLarge'] as $key) {
            if (array_key_exists($key, $t)) {
                $t[$key] = $https($t[$key]);
            }
        }
        foreach (['url', 'artistUrl'] as $key) {
            if (array_key_exists($key, $t)) {
                $t[$key] = $local($t[$key]);
            }
        }
        if (isset($t['duration'])) {
            $t['duration'] = (int) round($t['duration']);
        }

        return $t;
    }

    private function onlyKnown(array $data, array $keys): array
    {
        return array_intersect_key($data, array_flip($keys));
    }
}
