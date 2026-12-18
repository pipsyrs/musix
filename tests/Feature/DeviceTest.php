<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\UserDevice;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DeviceTest extends TestCase
{
    use RefreshDatabase;

    private const PHONE = 'phone-0000-1111';

    private const LAPTOP = 'laptop-2222-3333';

    private function track(array $overrides = []): array
    {
        return $overrides + [
            'id' => '3135556',
            'title' => 'Harder, Better, Faster, Stronger',
            'artist' => 'Daft Punk',
            'artwork' => 'https://cdn-images.dzcdn.net/images/cover/x/250x250.jpg',
            'artworkLarge' => 'https://cdn-images.dzcdn.net/images/cover/x/1000x1000.jpg',
            'duration' => 224,
            'url' => url('/track/3135556'),
            'artistUrl' => url('/artist/27'),
        ];
    }

    private function beat(User $user, string $device, array $extra = [])
    {
        return $this->actingAs($user)->postJson('/devices/heartbeat', $extra + [
            'device' => $device,
            'name' => $device === self::PHONE ? 'Safari · iPhone' : 'Chrome · Windows',
            'kind' => $device === self::PHONE ? 'phone' : 'computer',
        ]);
    }

    public function test_guests_cannot_use_devices(): void
    {
        $this->postJson('/devices/heartbeat', ['device' => self::PHONE])->assertUnauthorized();
        $this->postJson('/devices/command', [])->assertUnauthorized();
        $this->getJson('/devices/'.self::PHONE.'/session')->assertUnauthorized();
    }

    public function test_devices_of_one_account_see_each_other_by_name(): void
    {
        $user = User::factory()->create();
        $this->beat($user, self::PHONE)->assertOk();

        $this->beat($user, self::LAPTOP)->assertOk()
            ->assertJsonCount(2, 'devices')
            ->assertJsonPath('devices.0.name', 'Safari · iPhone')
            ->assertJsonPath('devices.0.self', false)
            ->assertJsonPath('devices.1.name', 'Chrome · Windows')
            ->assertJsonPath('devices.1.self', true);

        // Another account never sees them.
        $this->beat(User::factory()->create(), self::PHONE)->assertOk()->assertJsonCount(1, 'devices');
    }

    public function test_latest_device_to_play_is_active_and_offline_devices_drop_out(): void
    {
        $user = User::factory()->create();
        $this->beat($user, self::PHONE, ['claim' => true])->assertJsonPath('active', self::PHONE);
        $this->beat($user, self::LAPTOP, ['claim' => true])->assertJsonPath('active', self::LAPTOP);
        $this->beat($user, self::PHONE)->assertJsonPath('active', self::LAPTOP); // the phone pauses

        $this->travel(config('music.devices.online_seconds') + 5)->seconds();
        $this->beat($user, self::PHONE)->assertJsonCount(1, 'devices')->assertJsonPath('active', self::PHONE);
    }

    public function test_playback_moves_to_the_picked_device_with_its_queue(): void
    {
        $user = User::factory()->create();
        $queue = [$this->track(), $this->track(['id' => '42', 'title' => 'One More Time'])];

        $this->beat($user, self::LAPTOP);
        $this->beat($user, self::PHONE, [
            'claim' => true,
            'state' => ['playing' => false, 'time' => 61.5, 'duration' => 224, 'index' => 1, 'rev' => 'abc', 'track' => $this->track(['id' => '42', 'title' => 'One More Time'])],
        ])->assertJsonPath('need_session', true);
        $this->beat($user, self::PHONE, [
            'state' => ['playing' => false, 'time' => 61.5, 'index' => 1, 'rev' => 'abc'],
            'session' => ['rev' => 'abc', 'shuffle' => false, 'repeat' => 'all', 'queue' => $queue],
        ])->assertJsonPath('need_session', false);

        $this->actingAs($user)->postJson('/devices/command', ['device' => self::PHONE, 'target' => self::LAPTOP, 'action' => 'transfer'])
            ->assertOk();

        // The laptop gets the command once, and is now the active device.
        $this->beat($user, self::LAPTOP)->assertJsonPath('command.action', 'transfer')
            ->assertJsonPath('command.from', self::PHONE)
            ->assertJsonPath('active', self::LAPTOP);
        $this->beat($user, self::LAPTOP)->assertJsonPath('command', null);

        $this->actingAs($user)->getJson('/devices/'.self::PHONE.'/session')->assertOk()
            ->assertJsonPath('state.index', 1)
            ->assertJsonPath('state.time', 61.5)
            ->assertJsonPath('session.repeat', 'all')
            ->assertJsonCount(2, 'session.queue');
    }

    public function test_remote_buttons_reach_the_playing_device(): void
    {
        $user = User::factory()->create();
        $this->beat($user, self::PHONE, ['claim' => true]);
        $this->beat($user, self::LAPTOP);

        $this->actingAs($user)->postJson('/devices/command', ['device' => self::LAPTOP, 'target' => self::PHONE, 'action' => 'pause'])->assertOk();
        $this->beat($user, self::PHONE)->assertJsonPath('command.action', 'pause')->assertJsonPath('command.by', 'Chrome · Windows');

        $this->actingAs($user)->postJson('/devices/command', ['device' => self::LAPTOP, 'target' => self::PHONE, 'action' => 'rm -rf'])->assertUnprocessable();
    }

    public function test_commands_never_reach_another_accounts_device(): void
    {
        $owner = User::factory()->create();
        $intruder = User::factory()->create();
        $this->beat($owner, self::PHONE, ['state' => ['rev' => 'x'], 'session' => ['rev' => 'x', 'queue' => [$this->track()]]]);
        $this->beat($intruder, self::LAPTOP);

        $this->actingAs($intruder)->postJson('/devices/command', ['device' => self::LAPTOP, 'target' => self::PHONE, 'action' => 'pause'])->assertUnprocessable();
        $this->actingAs($intruder)->getJson('/devices/'.self::PHONE.'/session')->assertNotFound();
        $this->assertNull(UserDevice::where('device_id', self::PHONE)->first()->command);
    }

    public function test_foreign_links_and_pictures_are_dropped(): void
    {
        $user = User::factory()->create();
        $evil = $this->track(['artistUrl' => 'javascript:alert(1)', 'url' => 'https://evil.test/track/1', 'artwork' => 'http://plain.test/a.jpg', 'extra' => 'x']);

        $this->beat($user, self::PHONE, ['state' => ['rev' => 'r', 'track' => $evil], 'session' => ['rev' => 'r', 'queue' => [$evil]]])->assertOk();

        $device = UserDevice::where('device_id', self::PHONE)->first();
        $stored = $device->session['queue'][0];
        $this->assertNull($stored['artistUrl']);
        $this->assertNull($stored['url']);
        $this->assertNull($stored['artwork']);
        $this->assertArrayNotHasKey('extra', $stored);
        $this->assertNull($device->state['track']['artistUrl']);
    }

    public function test_input_is_validated(): void
    {
        $user = User::factory()->create();
        $this->beat($user, 'bad id!')->assertUnprocessable();
        $this->beat($user, self::PHONE, ['kind' => 'toaster'])->assertUnprocessable();
        $this->beat($user, self::PHONE, ['session' => ['rev' => 'r', 'queue' => array_fill(0, 301, $this->track())]])->assertUnprocessable();
    }

    public function test_device_count_per_account_is_capped(): void
    {
        config(['music.devices.max_per_user' => 3]);
        $user = User::factory()->create();
        foreach (range(1, 5) as $i) {
            $this->beat($user, "device-000{$i}")->assertOk();
        }

        $this->assertSame(3, $user->devices()->count());
    }
}
