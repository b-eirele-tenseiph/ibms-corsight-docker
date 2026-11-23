<?php

namespace Tests\Feature\Admin\Corsight;

use App\Models\CorsightDevice;
use App\Models\CorsightDeviceData;
use App\Models\CorsightPersonSession;
use App\Models\Room;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Traits\Data;
use Tests\TestCase;

class CorsightDashboardDataTest extends TestCase
{
    use Data, RefreshDatabase;

    /**************************************************************************/
    /* Processing Hierarchy                                                   */
    /**************************************************************************/
    // makeSession                        (1.0) Create a person session with
    //                                          the given attributes.
    // makeDiaryRow                       (2.0) Create a diary row for a device.
    // test_returns_corsight_dashboard_payload_shape (3.0)
    // test_excludes_sessions_outside_30_day_window (4.0)
    // test_paginates_recent_events_and_reports_total (5.0)
    // test_returns_images_for_recent_events_page (6.0)
    // test_filters_today_range           (7.0)
    // test_filters_seven_day_range       (8.0)
    // test_maps_gender_values            (9.0)
    // test_maps_age_groups_to_dashboard_ranges (10.0)
    // test_direction_reflects_session_status (11.0)
    // test_groups_rooms_by_camera_location_and_counts (12.0)
    // test_computes_dwell_time_per_camera  (13.0)
    // test_filters_recent_events_and_aggregates_by_device (14.0)
    // test_filters_recent_events_and_aggregates_by_location (15.0)
    // test_requires_admin_authentication (16.0)

    /**
     * <Layer number> (1.0)
     *
     * <Processing name> makeSession
     * <Function> Create a person session with the given attributes.
     *
     * @param  \App\Models\CorsightDevice  $device
     * @param  array  $overrides
     * @return \App\Models\CorsightPersonSession
     */
    private function makeSession(CorsightDevice $device, array $overrides = []): CorsightPersonSession
    {
        static $sequence = 0;
        $sequence++;

        return CorsightPersonSession::create(array_replace([
            'device_id' => $device->id,
            'appearance_id' => "appearance-{$sequence}",
            'camera_id' => 'camera-123',
            'status' => 'in',
            'enter_at' => now(),
            'last_seen_at' => now(),
            'event_count' => 1,
        ], $overrides));
    }

    /**
     * <Layer number> (2.0)
     *
     * <Processing name> makeDiaryRow
     * <Function> Create a diary row for a device.
     *
     * @param  \App\Models\CorsightDevice  $device
     * @param  array  $overrides
     * @return \App\Models\CorsightDeviceData
     */
    private function makeDiaryRow(CorsightDevice $device, array $overrides = []): CorsightDeviceData
    {
        return CorsightDeviceData::create(array_replace([
            'event_id' => (string) \Illuminate\Support\Str::uuid(),
            'camera_id' => 'camera-123',
            'device_id' => $device->id,
            'event_type' => 'camera_status',
            'context' => ['update_data' => ['status' => 1]],
            'received_at' => now(),
        ], $overrides));
    }

    /**
     * <Layer number> (3.0)
     *
     * <Processing name> test_returns_corsight_dashboard_payload_shape
     * <Function> Check that the endpoint returns the CCTV dashboard payload
     *            shape: aggregates (kpi, demographics, foot traffic, dwell)
     *            plus a paginated recent-events list, with the room label and
     *            prefixed face crop.
     *
     * @return void
     */
    public function test_returns_corsight_dashboard_payload_shape()
    {
        $admin = $this->createAdminUser();
        $room = Room::factory()->create(['name' => 'Lobby']);
        $device = CorsightDevice::factory()->create(['room_id' => $room->id]);
        $this->makeSession($device, [
            'status' => 'exited',
            'enter_at' => now()->subMinutes(10),
            'exit_at' => now()->subMinutes(5),
            'last_seen_at' => now()->subMinutes(5),
            'dwell_seconds' => 300,
            'gender' => 'male',
            'age_group' => '30-34',
            'image' => 'ABC123',
        ]);

        $this->actingAs($admin, 'admin')
            ->get('/admin/dashboard/corsight-data')
            ->assertOk()
            ->assertJsonStructure([
                'last_updated',
                'kpi' => [
                    'entered',
                    'exited',
                    'occupancy',
                    'active_cameras',
                    'total_cameras',
                ],
                'demographics' => [
                    'total',
                    'gender' => ['female', 'male', 'unknown'],
                    'age' => [[
                        'range',
                        'count',
                    ]],
                ],
                'foot_traffic' => [
                    'daily',
                    'entered',
                    'exited',
                ],
                'dwell' => [
                    'average',
                    'items' => [[
                        'device_id',
                        'device_name',
                        'room',
                        'average_dwell_seconds',
                        'start',
                        'end',
                        'duration_seconds',
                    ]],
                ],
                'rooms' => [[
                    'name',
                    'active_cameras',
                    'total_cameras',
                    'occupancy',
                ]],
                'devices' => [[
                    'id',
                    'name',
                    'room',
                ]],
                'recent_events' => [
                    'total',
                    'page',
                    'per_page',
                    'has_more',
                    'items' => [[
                        'id',
                        'image',
                        'gender',
                        'age_range',
                        'direction',
                        'device_id',
                        'device_name',
                        'room',
                        'timestamp',
                        'exit_at',
                    ]],
                ],
            ]);

        $this->actingAs($admin, 'admin')
            ->getJson('/admin/dashboard/corsight-data')
            ->assertOk()
            ->assertJsonPath('recent_events.items.0.image', 'data:image/jpeg;base64,ABC123')
            ->assertJsonPath('recent_events.items.0.device_id', $device->id)
            ->assertJsonPath('recent_events.items.0.device_name', $device->name)
            ->assertJsonPath('recent_events.items.0.room', 'Lobby')
            ->assertJsonPath('kpi.entered', 1)
            ->assertJsonPath('kpi.exited', 1)
            ->assertJsonPath('demographics.total', 1)
            ->assertJsonPath('demographics.gender.male', 1)
            ->assertJsonPath('rooms.0.name', 'Lobby')
            ->assertJsonPath('rooms.0.total_cameras', 1)
            ->assertJsonPath('rooms.0.active_cameras', 0)
            ->assertJsonPath('rooms.0.occupancy', 0)
            ->assertJsonPath('devices.0.id', $device->id)
            ->assertJsonPath('devices.0.name', $device->name)
            ->assertJsonPath('devices.0.room', 'Lobby')
            ->assertJsonPath('dwell.items.0.device_id', $device->id);
    }

    /**
     * <Layer number> (4.0)
     *
     * <Processing name> test_excludes_sessions_outside_30_day_window
     * <Function> Check that sessions older than 30 days are excluded while
     *            recent ones are included.
     *
     * @return void
     */
    public function test_excludes_sessions_outside_30_day_window()
    {
        $admin = $this->createAdminUser();
        $device = CorsightDevice::factory()->create();

        $old = $this->makeSession($device, [
            'status' => 'exited',
            'enter_at' => now()->subDays(31),
            'exit_at' => now()->subDays(31),
            'last_seen_at' => now()->subDays(31),
        ]);
        $recent = $this->makeSession($device, [
            'status' => 'exited',
            'enter_at' => now()->subDay(),
            'exit_at' => now()->subDay()->addMinutes(5),
            'last_seen_at' => now()->subDay()->addMinutes(5),
            'dwell_seconds' => 300,
        ]);

        $this->actingAs($admin, 'admin')
            ->getJson('/admin/dashboard/corsight-data')
            ->assertOk()
            ->assertJsonPath('recent_events.items.0.id', $recent->id)
            ->assertJsonCount(1, 'recent_events.items');
    }

    /**
     * <Layer number> (5.0)
     *
     * <Processing name> test_paginates_recent_events_and_reports_total
     * <Function> Check that the recent-events list is paginated (20 per page)
     *            while the total still reflects every session in the window.
     *
     * @return void
     */
    public function test_paginates_recent_events_and_reports_total()
    {
        $admin = $this->createAdminUser();
        $device = CorsightDevice::factory()->create();

        for ($i = 0; $i < 502; $i++) {
            $this->makeSession($device, [
                'status' => 'exited',
                'enter_at' => now()->subMinutes($i),
                'exit_at' => now()->subMinutes($i)->addMinute(),
                'last_seen_at' => now()->subMinutes($i)->addMinute(),
                'dwell_seconds' => 60,
            ]);
        }

        $this->actingAs($admin, 'admin')
            ->getJson('/admin/dashboard/corsight-data')
            ->assertOk()
            ->assertJsonCount(20, 'recent_events.items')
            ->assertJsonPath('recent_events.total', 502)
            ->assertJsonPath('recent_events.per_page', 20)
            ->assertJsonPath('recent_events.has_more', true);

        // The next page is a disjoint slice, and aggregates are uncapped.
        $this->actingAs($admin, 'admin')
            ->getJson('/admin/dashboard/corsight-data?page=2')
            ->assertOk()
            ->assertJsonCount(20, 'recent_events.items')
            ->assertJsonPath('recent_events.page', 2)
            ->assertJsonPath('kpi.entered', 502);
    }

    /**
     * <Layer number> (6.0)
     *
     * <Processing name> test_returns_images_for_recent_events_page
     * <Function> Check that the face crops for the requested events page are
     *            returned with the data-URI prefix.
     *
     * @return void
     */
    public function test_returns_images_for_recent_events_page()
    {
        $admin = $this->createAdminUser();
        $device = CorsightDevice::factory()->create();

        for ($i = 24; $i >= 0; $i--) {
            $this->makeSession($device, [
                'status' => 'exited',
                'enter_at' => now()->subMinutes($i * 2),
                'exit_at' => now()->subMinutes($i * 2)->addMinute(),
                'last_seen_at' => now()->subMinutes($i * 2)->addMinute(),
                'dwell_seconds' => 60,
                'image' => "IMG-{$i}",
            ]);
        }

        $this->actingAs($admin, 'admin')
            ->getJson('/admin/dashboard/corsight-data')
            ->assertOk()
            ->assertJsonCount(20, 'recent_events.items')
            ->assertJsonPath('recent_events.items.0.image', 'data:image/jpeg;base64,IMG-0')
            ->assertJsonPath('recent_events.items.19.image', 'data:image/jpeg;base64,IMG-19')
            ->assertJsonPath('recent_events.has_more', true);
    }

    /**
     * <Layer number> (7.0)
     *
     * <Processing name> test_filters_today_range
     * <Function> Check that ?range=today returns only sessions from the
     *            current day.
     *
     * @return void
     */
    public function test_filters_today_range()
    {
        $admin = $this->createAdminUser();
        $device = CorsightDevice::factory()->create();

        $yesterday = $this->makeSession($device, [
            'status' => 'exited',
            'enter_at' => now()->subDay()->subHours(2),
            'exit_at' => now()->subDay()->subHours(2)->addMinutes(5),
            'last_seen_at' => now()->subDay()->subHours(2)->addMinutes(5),
            'dwell_seconds' => 300,
        ]);
        $today = $this->makeSession($device, [
            'status' => 'exited',
            'enter_at' => now()->subMinutes(30),
            'exit_at' => now()->subMinutes(25),
            'last_seen_at' => now()->subMinutes(25),
            'dwell_seconds' => 300,
        ]);

        $this->actingAs($admin, 'admin')
            ->getJson('/admin/dashboard/corsight-data?range=today')
            ->assertOk()
            ->assertJsonCount(1, 'recent_events.items')
            ->assertJsonPath('recent_events.items.0.id', $today->id);
    }

    /**
     * <Layer number> (8.0)
     *
     * <Processing name> test_filters_seven_day_range
     * <Function> Check that ?range=last_7_days returns sessions from the
     *            last seven days and excludes older ones.
     *
     * @return void
     */
    public function test_filters_seven_day_range()
    {
        $admin = $this->createAdminUser();
        $device = CorsightDevice::factory()->create();

        $old = $this->makeSession($device, [
            'status' => 'exited',
            'enter_at' => now()->subDays(8),
            'exit_at' => now()->subDays(8)->addMinutes(5),
            'last_seen_at' => now()->subDays(8)->addMinutes(5),
            'dwell_seconds' => 300,
        ]);
        $recent = $this->makeSession($device, [
            'status' => 'exited',
            'enter_at' => now()->subDays(3),
            'exit_at' => now()->subDays(3)->addMinutes(5),
            'last_seen_at' => now()->subDays(3)->addMinutes(5),
            'dwell_seconds' => 300,
        ]);

        $this->actingAs($admin, 'admin')
            ->getJson('/admin/dashboard/corsight-data?range=last_7_days')
            ->assertOk()
            ->assertJsonCount(1, 'recent_events.items')
            ->assertJsonPath('recent_events.items.0.id', $recent->id);
    }

    /**
     * <Layer number> (9.0)
     *
     * <Processing name> test_maps_gender_values
     * <Function> Check that raw Fortify gender outcomes map to the
     *            dashboard enum (unknown as the fallback), both in the
     *            recent events and the demographics aggregate.
     *
     * @return void
     */
    public function test_maps_gender_values()
    {
        $admin = $this->createAdminUser();
        $device = CorsightDevice::factory()->create();

        $rawValues = ['male', 'Female', 'not_determined', null];

        foreach ($rawValues as $i => $raw) {
            $this->makeSession($device, [
                'status' => 'exited',
                'enter_at' => now()->subMinutes($i),
                'exit_at' => now()->subMinutes($i)->addMinute(),
                'last_seen_at' => now()->subMinutes($i)->addMinute(),
                'dwell_seconds' => 60,
                'gender' => $raw,
            ]);
        }

        $this->actingAs($admin, 'admin')
            ->getJson('/admin/dashboard/corsight-data')
            ->assertOk()
            ->assertJsonPath('recent_events.items.0.gender', 'male')
            ->assertJsonPath('recent_events.items.1.gender', 'female')
            ->assertJsonPath('recent_events.items.2.gender', 'unknown')
            ->assertJsonPath('recent_events.items.3.gender', 'unknown')
            ->assertJsonPath('demographics.gender.male', 1)
            ->assertJsonPath('demographics.gender.female', 1)
            ->assertJsonPath('demographics.gender.unknown', 2);
    }

    /**
     * <Layer number> (10.0)
     *
     * <Processing name> test_maps_age_groups_to_dashboard_ranges
     * <Function> Check that raw Fortify age groups re-bucket into the
     *            dashboard 10-year ranges and null when not determined.
     *
     * @return void
     */
    public function test_maps_age_groups_to_dashboard_ranges()
    {
        $admin = $this->createAdminUser();
        $device = CorsightDevice::factory()->create();

        $rawValues = ['20-24', '35-39', '55+', 'not_determined'];

        foreach ($rawValues as $i => $raw) {
            $this->makeSession($device, [
                'status' => 'exited',
                'enter_at' => now()->subMinutes($i),
                'exit_at' => now()->subMinutes($i)->addMinute(),
                'last_seen_at' => now()->subMinutes($i)->addMinute(),
                'dwell_seconds' => 60,
                'age_group' => $raw,
            ]);
        }

        $this->actingAs($admin, 'admin')
            ->getJson('/admin/dashboard/corsight-data')
            ->assertOk()
            ->assertJsonPath('recent_events.items.0.age_range', '20-29')
            ->assertJsonPath('recent_events.items.1.age_range', '30-39')
            ->assertJsonPath('recent_events.items.2.age_range', '50+')
            ->assertJsonPath('recent_events.items.3.age_range', null)
            ->assertJsonPath('demographics.age.0.range', '20-29')
            ->assertJsonPath('demographics.age.0.count', 1)
            ->assertJsonPath('demographics.age.3.range', '50+')
            ->assertJsonPath('demographics.age.3.count', 1);
    }

    /**
     * <Layer number> (11.0)
     *
     * <Processing name> test_direction_reflects_session_status
     * <Function> Check that open sessions report "entered" while closed
     *            sessions (exited or abandoned) report "exited".
     *
     * @return void
     */
    public function test_direction_reflects_session_status()
    {
        $admin = $this->createAdminUser();
        $device = CorsightDevice::factory()->create();

        $open = $this->makeSession($device, [
            'status' => 'in',
            'enter_at' => now()->subMinutes(12),
            'last_seen_at' => now()->subMinutes(12),
        ]);
        $abandoned = $this->makeSession($device, [
            'status' => 'abandoned',
            'enter_at' => now()->subMinutes(8),
            'last_seen_at' => now()->subMinutes(8),
        ]);
        $exited = $this->makeSession($device, [
            'status' => 'exited',
            'enter_at' => now()->subMinutes(4),
            'exit_at' => now()->subMinutes(2),
            'last_seen_at' => now()->subMinutes(2),
            'dwell_seconds' => 120,
        ]);

        $this->actingAs($admin, 'admin')
            ->getJson('/admin/dashboard/corsight-data')
            ->assertOk()
            ->assertJsonPath('recent_events.items.0.id', $exited->id)
            ->assertJsonPath('recent_events.items.0.direction', 'exited')
            ->assertJsonPath('recent_events.items.1.direction', 'exited')
            ->assertJsonPath('recent_events.items.2.direction', 'entered');
    }

    /**
     * <Layer number> (12.0)
     *
     * <Processing name> test_groups_rooms_by_camera_location_and_counts
     * <Function> Check that rooms group cameras by room name (camera name
     *            when unassigned), count active vs total cameras by diary
     *            freshness and sum open sessions as occupancy.
     *
     * @return void
     */
    public function test_groups_rooms_by_camera_location_and_counts()
    {
        $admin = $this->createAdminUser();
        $lobby = Room::factory()->create(['name' => 'Lobby']);

        $activeDevice = CorsightDevice::factory()->create(['room_id' => $lobby->id]);
        $staleDevice = CorsightDevice::factory()->create(['room_id' => $lobby->id]);
        $unassignedDevice = CorsightDevice::factory()->create(['room_id' => null]);

        $this->makeDiaryRow($activeDevice, ['received_at' => now()->subMinutes(1)]);
        $this->makeDiaryRow($staleDevice, ['received_at' => now()->subHours(2)]);

        $this->makeSession($activeDevice, ['status' => 'in']);
        $this->makeSession($activeDevice, ['status' => 'in']);
        $this->makeSession($staleDevice, [
            'status' => 'exited',
            'enter_at' => now()->subMinutes(30),
            'exit_at' => now()->subMinutes(25),
            'last_seen_at' => now()->subMinutes(25),
            'dwell_seconds' => 300,
        ]);

        $response = $this->actingAs($admin, 'admin')
            ->getJson('/admin/dashboard/corsight-data')
            ->assertOk()
            ->json();

        $byName = collect($response['rooms'])->keyBy('name');

        $this->assertSame(1, $byName['Lobby']['active_cameras']);
        $this->assertSame(2, $byName['Lobby']['total_cameras']);
        $this->assertSame(2, $byName['Lobby']['occupancy']);
        $this->assertSame(0, $byName[$unassignedDevice->name]['active_cameras']);
        $this->assertSame(1, $byName[$unassignedDevice->name]['total_cameras']);
        $this->assertSame(0, $byName[$unassignedDevice->name]['occupancy']);
    }

    /**
     * <Layer number> (13.0)
     *
     * <Processing name> test_computes_dwell_time_per_camera
     * <Function> Check that the dwell panel averages closed-session dwell
     *            per camera (device) and anchors the latest visit's
     *            start/end.
     *
     * @return void
     */
    public function test_computes_dwell_time_per_camera()
    {
        $admin = $this->createAdminUser();
        $lobby = Room::factory()->create(['name' => 'Lobby']);
        $device = CorsightDevice::factory()->create(['room_id' => $lobby->id]);

        $first = $this->makeSession($device, [
            'status' => 'exited',
            'enter_at' => now()->subHours(3),
            'exit_at' => now()->subHours(3)->addSeconds(1800),
            'last_seen_at' => now()->subHours(3)->addSeconds(1800),
            'dwell_seconds' => 1800,
        ]);
        $latest = $this->makeSession($device, [
            'status' => 'exited',
            'enter_at' => now()->subHour(),
            'exit_at' => now()->subMinutes(55),
            'last_seen_at' => now()->subMinutes(55),
            'dwell_seconds' => 300,
        ]);

        $this->actingAs($admin, 'admin')
            ->getJson('/admin/dashboard/corsight-data')
            ->assertOk()
            ->assertJsonCount(1, 'dwell.items')
            ->assertJsonPath('dwell.items.0.room', 'Lobby')
            ->assertJsonPath('dwell.items.0.average_dwell_seconds', 1050)
            ->assertJsonPath('dwell.items.0.start', $latest->enter_at->toIso8601ZuluString())
            ->assertJsonPath('dwell.items.0.end', $latest->exit_at->toIso8601ZuluString())
            ->assertJsonPath('dwell.items.0.duration_seconds', 300)
            ->assertJsonPath('dwell.average', 1050);
    }

    /**
     * <Layer number> (14.0)
     *
     * <Processing name> test_filters_recent_events_and_aggregates_by_device
     * <Function> Check that ?device[] narrows both the recent-events list and
     *            the aggregates to the selected camera.
     *
     * @return void
     */
    public function test_filters_recent_events_and_aggregates_by_device()
    {
        $admin = $this->createAdminUser();
        $deviceA = CorsightDevice::factory()->create();
        $deviceB = CorsightDevice::factory()->create();

        $a = $this->makeSession($deviceA, [
            'status' => 'exited',
            'enter_at' => now()->subMinutes(10),
            'exit_at' => now()->subMinutes(5),
            'last_seen_at' => now()->subMinutes(5),
            'dwell_seconds' => 300,
            'gender' => 'male',
        ]);
        $this->makeSession($deviceB, [
            'status' => 'exited',
            'enter_at' => now()->subMinutes(8),
            'exit_at' => now()->subMinutes(3),
            'last_seen_at' => now()->subMinutes(3),
            'dwell_seconds' => 100,
            'gender' => 'female',
        ]);

        $this->actingAs($admin, 'admin')
            ->getJson('/admin/dashboard/corsight-data?device[]=' . $deviceA->id)
            ->assertOk()
            ->assertJsonCount(1, 'recent_events.items')
            ->assertJsonPath('recent_events.items.0.id', $a->id)
            ->assertJsonPath('kpi.entered', 1)
            ->assertJsonPath('kpi.total_cameras', 1)
            ->assertJsonPath('demographics.total', 1)
            ->assertJsonPath('demographics.gender.male', 1)
            ->assertJsonPath('demographics.gender.female', 0);
    }

    /**
     * <Layer number> (15.0)
     *
     * <Processing name> test_filters_recent_events_and_aggregates_by_location
     * <Function> Check that ?location[] narrows both the recent-events list
     *            and the aggregates to the selected room.
     *
     * @return void
     */
    public function test_filters_recent_events_and_aggregates_by_location()
    {
        $admin = $this->createAdminUser();
        $lobby = Room::factory()->create(['name' => 'Lobby']);
        $hall = Room::factory()->create(['name' => 'Hall']);
        $lobbyDevice = CorsightDevice::factory()->create(['room_id' => $lobby->id]);
        $hallDevice = CorsightDevice::factory()->create(['room_id' => $hall->id]);

        $lobbySession = $this->makeSession($lobbyDevice, [
            'status' => 'exited',
            'enter_at' => now()->subMinutes(10),
            'exit_at' => now()->subMinutes(5),
            'last_seen_at' => now()->subMinutes(5),
            'dwell_seconds' => 300,
        ]);
        $this->makeSession($hallDevice, [
            'status' => 'exited',
            'enter_at' => now()->subMinutes(8),
            'exit_at' => now()->subMinutes(3),
            'last_seen_at' => now()->subMinutes(3),
            'dwell_seconds' => 100,
        ]);

        $this->actingAs($admin, 'admin')
            ->getJson('/admin/dashboard/corsight-data?location[]=' . rawurlencode('Lobby'))
            ->assertOk()
            ->assertJsonCount(1, 'recent_events.items')
            ->assertJsonPath('recent_events.items.0.id', $lobbySession->id)
            ->assertJsonPath('kpi.total_cameras', 1)
            ->assertJsonPath('kpi.entered', 1);
    }

    /**
     * <Layer number> (16.0)
     *
     * <Processing name> test_requires_admin_authentication
     * <Function> Check that unauthenticated visitors are redirected away
     *            from the endpoint.
     *
     * @return void
     */
    public function test_requires_admin_authentication()
    {
        $this->get('/admin/dashboard/corsight-data')->assertStatus(302);
    }

    /**
     * <Layer number> (17.0)
     *
     * <Processing name> test_foot_traffic_buckets_use_asia_manila_time
     * <Function> Check that foot-traffic buckets are grouped by Asia/Manila
     *            (PHT) time, not the stored UTC time. A session at 20:30 UTC
     *            is 04:30 PHT the next day, so its daily bucket must be the
     *            PHT day, not the UTC day.
     *
     * @return void
     */
    public function test_foot_traffic_buckets_use_asia_manila_time()
    {
        $admin = $this->createAdminUser();
        $room = Room::factory()->create(['name' => 'Lobby']);
        $device = CorsightDevice::factory()->create(['room_id' => $room->id]);

        // 20:30 UTC yesterday == 04:30 PHT today.
        $enterUtc = now()->subDay()->setTime(20, 30, 0);
        $this->makeSession($device, [
            'status' => 'exited',
            'enter_at' => $enterUtc,
            'exit_at' => $enterUtc->copy()->addMinutes(5),
            'last_seen_at' => $enterUtc->copy()->addMinutes(5),
            'dwell_seconds' => 300,
        ]);

        $phtDay = $enterUtc->copy()->timezone('Asia/Manila')->toDateString();

        $this->actingAs($admin, 'admin')
            ->get('/admin/dashboard/corsight-data?range=last_7_days')
            ->assertOk()
            ->assertJsonPath('foot_traffic.daily', true)
            ->assertJsonPath("foot_traffic.entered.{$phtDay}", 1)
            ->assertJsonPath("foot_traffic.exited.{$phtDay}", 1);
    }
}
