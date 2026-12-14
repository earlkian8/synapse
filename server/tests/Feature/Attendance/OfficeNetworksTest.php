<?php

use App\Http\Middleware\AuthenticateKiosk;
use App\Models\ActivityLog;
use App\Models\AttendanceKiosk;
use App\Models\AttendancePolicy;
use App\Models\AttendancePunch;
use App\Models\AttendanceQrStation;
use App\Models\AttendanceRecord;
use App\Models\Employee;
use App\Models\User;
use App\Models\WorkLocation;
use App\Models\WorkLocationNetwork;
use App\Models\WorkSchedule;
use App\Support\Attendance\AttendancePolicySettings;
use App\Support\Attendance\HostResolver;
use App\Support\Attendance\OfficeNetworks;
use App\Support\Attendance\ScheduleAssigner;
use App\Support\Tenancy;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Sanctum\Sanctum;

/*
| ADR 0119 — office networks: a punch can be shown to be on site by the
| internet connection it came through. A site is given its addresses, a dynamic
| DNS name its router keeps up to date, or learns its address from its own
| kiosk and QR screen, or from two people punching inside its fence. The policy
| says whether the fence, the network or both show it, and whether either is
| enough.
|
| "Today" is Friday 2026-09-18, 08:05 in Manila. The office sits at 14.5547 N,
| 121.0244 E with a 100 m fence; its connection is 203.0.113.0/24. Somebody on
| mobile data, or at home, comes from 198.51.100.7.
*/

const NET_OFFICE_RANGE = '203.0.113.0/24';
const NET_AT_OFFICE = '203.0.113.20';
const NET_ELSEWHERE = '198.51.100.7';

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-09-18 08:05', 'Asia/Manila'));
    testOrganization();
});

/** The office, a 100 m fence — with its office network, unless told otherwise. */
function netOffice(bool $withNetwork = true, array $attributes = []): WorkLocation
{
    $office = WorkLocation::create([
        'name' => 'Makati Office',
        'latitude' => 14.5547,
        'longitude' => 121.0244,
        'radius_meters' => 100,
        ...$attributes,
    ]);

    if ($withNetwork) {
        $office->networks()->create(['kind' => 'address', 'value' => NET_OFFICE_RANGE]);
    }

    return $office;
}

/** A position this many metres due north of the office, as a phone sends it. */
function netAt(float $meters, float $accuracy = 8): array
{
    return ['latitude' => 14.5547 + $meters / 111_195, 'longitude' => 121.0244, 'accuracy' => $accuracy];
}

/** The capture settings of a policy: the fallback's, with these. */
function netCapture(array $capture): array
{
    return ['capture' => [...AttendancePolicySettings::fallback()->toArray()['capture'], ...$capture]];
}

/**
 * Somebody on the day shift judged by these capture rules, signed in on the
 * app. One schedule is shared, so a second person joins the first.
 */
function netWorker(array $capture = []): Employee
{
    $user = User::factory()->create();
    $user->roles()->attach(makeRole('net-staff-'.$user->id, ['attendance.clock']));

    $schedule = WorkSchedule::query()->where('name', 'Day Shift')->first();

    if ($schedule === null) {
        $employee = dayShiftWorker($user, netCapture($capture));
    } else {
        $employee = Employee::factory()->create(['work_schedule_id' => null, 'user_id' => $user->id]);
        app(ScheduleAssigner::class)->assign($employee, $schedule, '2026-09-01');
    }

    Sanctum::actingAs($user);

    return $employee->refresh();
}

/** A punch from the app, from this address. */
function netPunch(string $ip, array $body = [], string $type = 'clock_in')
{
    return test()->withServerVariables(['REMOTE_ADDR' => $ip])
        ->postJson('/api/attendance/punch', ['type' => $type, ...$body]);
}

/** DNS, answered here instead of by the network. */
function netDns(array $answers): void
{
    app()->instance(HostResolver::class, new class($answers) extends HostResolver
    {
        public function __construct(private readonly array $answers) {}

        protected function lookUp(string $host): array
        {
            return $this->answers[$host] ?? [];
        }
    });
}

// ── Addresses ────────────────────────────────────────────────────────────────

test('an address is matched by its network: IPv4 whole, IPv6 by its /64', function () {
    expect(OfficeNetworks::key('203.0.113.9'))->toBe('203.0.113.9')
        ->and(OfficeNetworks::key('::ffff:203.0.113.9'))->toBe('203.0.113.9')
        ->and(OfficeNetworks::key('2001:db8:1:2:aaaa:bbbb:cccc:dddd'))->toBe('2001:db8:1:2::/64')
        ->and(OfficeNetworks::key('not an address'))->toBeNull()
        ->and(OfficeNetworks::isPublic('203.0.113.9'))->toBeTrue()
        ->and(OfficeNetworks::isPublic('192.168.1.20'))->toBeFalse()
        ->and(OfficeNetworks::isPublic('100.64.3.2'))->toBeFalse()
        ->and(OfficeNetworks::isPublic('fe80::1'))->toBeFalse();
});

test('what somebody types is read as an address, a range or a name', function (string $typed, ?array $read) {
    expect(OfficeNetworks::parse($typed))->toBe($read);
})->with([
    'an address' => [' 203.0.113.10 ', ['kind' => 'address', 'value' => '203.0.113.10']],
    'a range' => ['203.0.113.0/28', ['kind' => 'address', 'value' => '203.0.113.0/28']],
    'IPv6, written long' => ['2001:0DB8:0001:0002::/64', ['kind' => 'address', 'value' => '2001:db8:1:2::/64']],
    'a name' => ['Office.Example.DDNS.net', ['kind' => 'hostname', 'value' => 'office.example.ddns.net']],
    'a name pasted as a link' => ['https://office.example.net/', ['kind' => 'hostname', 'value' => 'office.example.net']],
    'a range wider than an office' => ['0.0.0.0/0', null],
    'nothing of the kind' => ['the office wifi', null],
]);

// ── Judging a punch ──────────────────────────────────────────────────────────

test('a phone on the office network is on site, and the punch keeps whose network it came through', function () {
    $office = netOffice();
    netWorker(['geofence' => 'block', 'on_site_checks' => ['network']]);

    netPunch(NET_AT_OFFICE)->assertOk();

    $punch = AttendancePunch::sole();

    expect($punch->on_network)->toBeTrue()
        ->and($punch->network_location_id)->toBe($office->id)
        ->and($punch->ip_address)->toBe(NET_AT_OFFICE)
        ->and($punch->ip_network)->toBe(NET_AT_OFFICE)
        // The fence was not asked, and no position was given.
        ->and($punch->within_geofence)->toBeNull();
});

test('a phone off the office network is refused, saying so, and nothing is written', function () {
    netOffice();
    netWorker(['geofence' => 'block', 'on_site_checks' => ['network']]);

    netPunch(NET_ELSEWHERE)
        ->assertStatus(422)
        ->assertJsonPath('message', 'You aren’t connected to the office network at Makati Office. Connect to the office Wi-Fi and try again.');

    expect(AttendanceRecord::count())->toBe(0);
});

test('with either check, mobile data inside the fence is on site; with both, it is flagged', function (string $match, array $flags, ?string $approval) {
    netOffice();
    netWorker(['geofence' => 'flag', 'on_site_checks' => ['location', 'network'], 'on_site_match' => $match]);

    netPunch(NET_ELSEWHERE, netAt(20))->assertOk();

    $record = AttendanceRecord::sole();

    expect(array_values(array_intersect($record->flags ?? [], ['outside_geofence', 'off_network'])))->toBe($flags)
        ->and($record->approval_status)->toBe($approval);
})->with([
    'either is enough' => ['any', [], null],
    'both must agree' => ['all', ['off_network'], 'pending'],
]);

test('on the office Wi-Fi with no position, either check is enough', function () {
    netOffice();
    netWorker(['geofence' => 'block', 'on_site_checks' => ['location', 'network'], 'on_site_match' => 'any']);

    netPunch(NET_AT_OFFICE)->assertOk();

    expect(AttendancePunch::sole())
        ->within_geofence->toBeFalse()
        ->on_network->toBeTrue();
});

test('a punch that misses the fence and the network is refused naming both', function () {
    netOffice();
    netWorker(['geofence' => 'block', 'on_site_checks' => ['location', 'network']]);

    netPunch(NET_ELSEWHERE, netAt(900))
        ->assertStatus(422)
        ->assertJsonPath('message', 'You are 900 m from Makati Office and not connected to the office network at Makati Office. Punches have to be made on site.');

    netPunch(NET_ELSEWHERE)
        ->assertStatus(422)
        ->assertJsonPath('message', 'Your attendance policy needs to know you are on site. Connect to the office network at Makati Office, or turn on location, and try again.');
});

test('flagged, a punch that missed both carries both flags and waits for sign-off', function () {
    netOffice();
    netWorker(['geofence' => 'flag', 'on_site_checks' => ['location', 'network']]);

    netPunch(NET_ELSEWHERE, netAt(900))->assertOk();

    $record = AttendanceRecord::sole();

    expect($record->flags)->toContain('outside_geofence')->toContain('off_network')
        ->and($record->approval_status)->toBe('pending');
});

test('a site with no office network is not judged by one', function () {
    netOffice(withNetwork: false);
    netWorker(['geofence' => 'block', 'on_site_checks' => ['network']]);

    netPunch(NET_ELSEWHERE)->assertOk();

    expect(AttendancePunch::sole()->on_network)->toBeNull()
        ->and(AttendancePunch::sole()->ip_address)->toBe(NET_ELSEWHERE);
});

test('a punch the phone queued offline is not shown to be on the office network', function () {
    netOffice();
    netWorker(['geofence' => 'flag', 'on_site_checks' => ['network']]);

    netPunch(NET_AT_OFFICE, [
        'client_id' => 'queued-1',
        'punched_at' => now()->subMinutes(20)->toIso8601String(),
        'sent_at' => now()->toIso8601String(),
    ])->assertOk();

    expect(AttendancePunch::sole()->on_network)->toBeFalse()
        ->and(AttendanceRecord::sole()->flags)->toContain('off_network');
});

test('a policy that does not look at the network records the address and judges nothing by it', function () {
    netOffice();
    netWorker(['geofence' => 'flag']);

    netPunch(NET_ELSEWHERE, netAt(20))->assertOk();

    expect(AttendancePunch::sole())
        ->ip_address->toBe(NET_ELSEWHERE)
        ->on_network->toBeFalse()
        ->and(AttendanceRecord::sole()->flags ?? [])->not->toContain('off_network');
});

// ── The web ──────────────────────────────────────────────────────────────────

test('a web punch that needs the office network is refused while no site has one', function () {
    $user = actingAsUserWith(['attendance.clock']);
    netOffice(withNetwork: false);
    dayShiftWorker($user, netCapture(['web_requires_network' => true]));

    $this->withServerVariables(['REMOTE_ADDR' => NET_AT_OFFICE])
        ->post(route('attendance.me.punch'), ['type' => 'clock_in']);

    assertToast('warning', 'none is set up for your site yet');
    expect(AttendanceRecord::count())->toBe(0);
});

test('the web clock says whether this browser is on the office network', function () {
    $user = actingAsUserWith(['attendance.view-own', 'attendance.clock']);
    netOffice();
    dayShiftWorker($user, netCapture(['web_requires_network' => true]));

    $this->withServerVariables(['REMOTE_ADDR' => NET_AT_OFFICE])->get(route('attendance.me'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('network.on_network', true)
            ->where('network.site', 'Makati Office'));

    $this->withServerVariables(['REMOTE_ADDR' => NET_ELSEWHERE])->get(route('attendance.me'))
        ->assertInertia(fn (Assert $page) => $page->where('network.on_network', false));
});

test('a policy saved before office networks reads its address list as needing one on the web', function () {
    expect(AttendancePolicySettings::fromArray(['capture' => ['web_ip_allowlist' => ['203.0.113.0/24']]])->webRequiresNetwork)->toBeTrue()
        ->and(AttendancePolicySettings::fromArray(['capture' => ['web_ip_allowlist' => ['  ']]])->webRequiresNetwork)->toBeFalse()
        ->and(AttendancePolicySettings::fromArray(['capture' => ['web_ip_allowlist' => ['203.0.113.0/24'], 'web_requires_network' => false]])->webRequiresNetwork)->toBeFalse()
        ->and(AttendancePolicySettings::fromArray(['capture' => ['on_site_checks' => []]])->onSiteChecks)->toBe(['location'])
        ->and(AttendancePolicySettings::fallback()->toArray()['capture'])->not->toHaveKey('web_ip_allowlist');
});

// ── The phone, before it punches ─────────────────────────────────────────────

test('the app is told whether it is on the office network, only when its policy looks', function () {
    netOffice();
    netWorker(['geofence' => 'flag', 'on_site_checks' => ['network']]);

    $this->withServerVariables(['REMOTE_ADDR' => NET_AT_OFFICE])->getJson('/api/attendance/today')
        ->assertJsonPath('capture.network.on_network', true)
        ->assertJsonPath('capture.network.site', 'Makati Office');

    $this->withServerVariables(['REMOTE_ADDR' => NET_ELSEWHERE])->getJson('/api/attendance/today')
        ->assertJsonPath('capture.network.on_network', false);

    AttendancePolicy::query()->update(['settings' => netCapture(['geofence' => 'flag'])]);
    AttendanceRecord::query()->delete();

    $this->getJson('/api/attendance/today')->assertJsonPath('capture.network', null);
});

// ── Dynamic DNS ──────────────────────────────────────────────────────────────

test('a dynamic DNS name follows the address the router keeps it pointed at, IPv6 by its /64', function () {
    netDns(['office.example.net' => ['203.0.113.50', '2001:db8:aa:bb::1']]);
    $office = netOffice(withNetwork: false);
    $office->networks()->create(['kind' => 'hostname', 'value' => 'office.example.net']);
    netWorker(['geofence' => 'block', 'on_site_checks' => ['network']]);

    netPunch('203.0.113.50')->assertOk();
    netPunch('2001:db8:aa:bb:1234:5678:9abc:def0', [], 'clock_out')->assertOk();

    $networks = app(OfficeNetworks::class);

    expect(AttendancePunch::query()->pluck('on_network')->all())->toBe([true, true])
        ->and($networks->check(WorkLocation::query()->get(), '203.0.113.51')->onNetwork)->toBeFalse()
        ->and($networks->check(WorkLocation::query()->get(), '2001:db8:aa:cc::1')->onNetwork)->toBeFalse();
});

// ── Learning from the site's devices ─────────────────────────────────────────

test('a kiosk teaches its site the address it comes from, and keeps it fresh', function () {
    $office = netOffice(withNetwork: false);
    $kiosk = AttendanceKiosk::create(['name' => 'Front gate', 'work_location_id' => $office->id]);
    $token = $kiosk->pair('Chrome on Android');

    $fromKiosk = function () use ($token) {
        app('auth')->forgetGuards();
        app(Tenancy::class)->forget();

        return test()->withCredentials()
            ->withCookie(AuthenticateKiosk::COOKIE, $token)
            ->withServerVariables(['REMOTE_ADDR' => '203.0.113.77'])
            ->getJson('/kiosk/state');
    };

    $this->travel(2)->minutes();
    $fromKiosk()->assertOk();

    $learned = WorkLocationNetwork::query()->withoutGlobalScopes()->sole();
    $seen = $learned->last_seen_at;

    expect($learned->kind)->toBe('learned')
        ->and($learned->value)->toBe('203.0.113.77')
        ->and($learned->learned_from)->toBe('kiosk')
        ->and(ActivityLog::query()->withoutGlobalScopes()->where('description', 'Learned an office network for "Makati Office" from its kiosk “Front gate”')->exists())->toBeTrue();

    // Seen again within minutes: not written again.
    $this->travel(2)->minutes();
    $fromKiosk()->assertOk();
    expect($learned->refresh()->last_seen_at->equalTo($seen))->toBeTrue();

    // Seen later: kept fresh, and logged only the first time.
    $this->travel(10)->minutes();
    $fromKiosk()->assertOk();
    expect($learned->refresh()->last_seen_at->gt($seen))->toBeTrue()
        ->and(ActivityLog::query()->withoutGlobalScopes()->where('description', 'like', 'Learned an office network%')->count())->toBe(1);
});

test('a QR station screen teaches its site the address it asks from', function () {
    actingAsUserWith(['attendance.qr.display']);
    $office = netOffice(withNetwork: false);
    $station = AttendanceQrStation::create(['name' => 'Lobby', 'work_location_id' => $office->id, 'rotate_seconds' => 15]);

    $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.88'])
        ->getJson(route('attendance.qr.code', $station))
        ->assertOk();

    $learned = WorkLocationNetwork::sole();

    expect($learned->value)->toBe('203.0.113.88')
        ->and($learned->learned_from)->toBe('qr_station');
});

test('a site that does not learn from its devices, or a local address, teaches nothing', function () {
    $office = netOffice(withNetwork: false);
    $networks = app(OfficeNetworks::class);

    $networks->learnFromDevice($office, '192.168.1.5', 'kiosk', 'Front gate');
    $networks->learnFromDevice($office, '100.64.0.9', 'kiosk', 'Front gate');

    $office->update(['learn_network_from_devices' => false]);
    $networks->learnFromDevice($office->refresh(), '203.0.113.9', 'kiosk', 'Front gate');

    expect(WorkLocationNetwork::count())->toBe(0);
});

test('an address the site was already given is not learned again', function () {
    $office = netOffice();

    app(OfficeNetworks::class)->learnFromDevice($office, NET_AT_OFFICE, 'kiosk', 'Front gate');

    expect(WorkLocationNetwork::query()->where('kind', 'learned')->count())->toBe(0);
});

test('a learned address stops counting after three days unseen, and is forgotten after thirty', function () {
    $office = netOffice(withNetwork: false);
    $networks = app(OfficeNetworks::class);

    $networks->learnFromDevice($office, '203.0.113.9', 'kiosk', 'Front gate');

    expect($networks->check(WorkLocation::query()->get(), '203.0.113.9')->onNetwork)->toBeTrue();

    $this->travel(73)->hours();

    // Nothing trusted is left, so nothing is checked.
    expect(WorkLocationNetwork::sole()->isTrusted())->toBeFalse()
        ->and($networks->check(WorkLocation::query()->get(), '203.0.113.9'))->toBeNull();

    $this->travel(30)->days();
    $networks->learnFromDevice($office, '203.0.113.10', 'kiosk', 'Front gate');

    expect(WorkLocationNetwork::query()->pluck('value')->all())->toBe(['203.0.113.10']);
});

// ── Learning from agreeing punches ───────────────────────────────────────────

test('two people punching from one address inside the fence teach the site that address', function () {
    $office = netOffice(withNetwork: false, attributes: ['learn_network_from_punches' => true]);

    netWorker();
    netPunch('203.0.113.30', netAt(20))->assertOk();

    expect(WorkLocationNetwork::count())->toBe(0);

    netWorker();
    netPunch('203.0.113.30', netAt(40))->assertOk();

    $learned = WorkLocationNetwork::sole();

    expect($learned->work_location_id)->toBe($office->id)
        ->and($learned->value)->toBe('203.0.113.30')
        ->and($learned->learned_from)->toBe('punches')
        ->and(ActivityLog::query()->where('description', 'Learned an office network for "Makati Office" from 2 people punching inside its fence')->exists())->toBeTrue();
});

test('an unsure position, a punch outside the fence or one sent after being offline teaches nothing', function () {
    netOffice(withNetwork: false, attributes: ['learn_network_from_punches' => true]);

    netWorker();
    netPunch('203.0.113.30', netAt(20))->assertOk();

    netWorker();
    netPunch('203.0.113.30', netAt(20, accuracy: 120))->assertOk();

    netWorker();
    netPunch('203.0.113.30', netAt(900))->assertOk();

    netWorker();
    netPunch('203.0.113.30', [...netAt(20), 'client_id' => 'q-1', 'punched_at' => now()->subMinutes(5)->toIso8601String(), 'sent_at' => now()->toIso8601String()])->assertOk();

    expect(WorkLocationNetwork::count())->toBe(0);
});

test('a site that does not learn from punches learns nothing from them', function () {
    netOffice(withNetwork: false);

    netWorker();
    netPunch('203.0.113.30', netAt(20))->assertOk();
    netWorker();
    netPunch('203.0.113.30', netAt(20))->assertOk();

    expect(WorkLocationNetwork::count())->toBe(0);
});

// ── Company Setup → Locations ────────────────────────────────────────────────

test('HR sets a site’s office network whole: entries read as stored, learned ones forgotten, learning chosen', function () {
    actingAsUserWith(['setup.locations.view', 'setup.locations.manage']);
    $office = netOffice(withNetwork: false);
    $office->networks()->create(['kind' => 'address', 'value' => '198.51.100.1', 'label' => 'Old line']);
    $learned = $office->networks()->create(['kind' => 'learned', 'value' => '203.0.113.99', 'learned_from' => 'kiosk', 'last_seen_at' => now()]);

    $this->put(route('setup.locations.network', $office->hashid), [
        'networks' => [
            ['value' => ' 203.0.113.0/28 ', 'label' => 'Main line'],
            ['value' => 'https://Office.Example.net/', 'label' => null],
            ['value' => '203.0.113.0/28', 'label' => 'The same again'],
        ],
        'forget' => [$learned->id],
        'learn_network_from_devices' => false,
        'learn_network_from_punches' => true,
    ])->assertSessionHasNoErrors();

    assertToast('success', 'Office network saved');

    expect($office->networks()->orderBy('id')->get(['kind', 'value', 'label'])->toArray())->toBe([
        ['kind' => 'address', 'value' => '203.0.113.0/28', 'label' => 'Main line'],
        ['kind' => 'hostname', 'value' => 'office.example.net', 'label' => null],
    ])
        ->and($office->refresh()->learn_network_from_devices)->toBeFalse()
        ->and($office->learn_network_from_punches)->toBeTrue()
        ->and(ActivityLog::query()->where('description', 'Set the office network of "Makati Office" (1 address, 1 name; learning from agreeing punches)')->exists())->toBeTrue();
});

test('an entry that is not an address, a range or a name is refused, and so is a range wider than an office', function () {
    actingAsUserWith(['setup.locations.view', 'setup.locations.manage']);
    $office = netOffice(withNetwork: false);

    $this->put(route('setup.locations.network', $office->hashid), [
        'networks' => [['value' => 'the office wifi'], ['value' => '10.0.0.0/8']],
        'forget' => [],
        'learn_network_from_devices' => true,
        'learn_network_from_punches' => false,
    ])->assertSessionHasErrors(['networks.0.value', 'networks.1.value']);

    expect(session('errors')->first('networks.1.value'))->toContain('covers far more than one office')
        ->and(WorkLocationNetwork::count())->toBe(0);
});

test('only somebody who manages locations sets a network', function () {
    actingAsUserWith(['setup.locations.view']);
    $office = netOffice(withNetwork: false);

    $this->put(route('setup.locations.network', $office->hashid), [
        'networks' => [['value' => '203.0.113.10']],
        'forget' => [],
        'learn_network_from_devices' => true,
        'learn_network_from_punches' => false,
    ])->assertForbidden();
});

test('the Locations screen names the address it sees, whose network it is, and a policy left without one', function () {
    actingAsUserWith(['setup.locations.view', 'setup.locations.manage']);
    netDns(['office.example.net' => ['203.0.113.50']]);
    $office = netOffice();
    $office->networks()->create(['kind' => 'hostname', 'value' => 'office.example.net']);
    AttendancePolicy::create(['name' => 'Web in the office', 'settings' => netCapture(['web_requires_network' => true])]);

    $this->withServerVariables(['REMOTE_ADDR' => NET_AT_OFFICE])->get(route('setup.locations.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('connection.ip', NET_AT_OFFICE)
            ->where('connection.is_public', true)
            ->where('connection.site', 'Makati Office')
            ->where('locations.0.networks.0.value', NET_OFFICE_RANGE)
            ->where('locations.0.networks.1.resolves_to', ['203.0.113.50'])
            ->where('networkPolicies.0.name', 'Web in the office')
            ->where('networkPolicies.0.mode', 'web'));

    $this->withServerVariables(['REMOTE_ADDR' => '192.168.1.5'])->get(route('setup.locations.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('connection.is_public', false)
            ->where('connection.site', null));
});

// ── Moving the old address lists ─────────────────────────────────────────────

test('the addresses a policy listed move to every live site, and the policy keeps needing them on the web', function () {
    $office = netOffice(withNetwork: false);
    $plant = WorkLocation::create(['name' => 'Laguna Plant', 'latitude' => 14.2, 'longitude' => 121.1, 'radius_meters' => 300]);
    $closed = WorkLocation::create(['name' => 'Old Branch', 'latitude' => 14.6, 'longitude' => 121.0, 'radius_meters' => 100]);
    $closed->delete();

    $listed = AttendancePolicy::create(['name' => 'Office', 'settings' => ['capture' => ['geofence' => 'flag', 'web_ip_allowlist' => ['203.0.113.0/24', ' ', '198.51.100.9']]]]);
    $empty = AttendancePolicy::create(['name' => 'Anywhere', 'settings' => ['capture' => ['web_ip_allowlist' => []]]]);

    (require database_path('migrations/2026_12_14_010000_move_policy_networks_to_sites.php'))->up();

    foreach ([$office, $plant] as $site) {
        expect($site->networks()->orderBy('value')->pluck('value')->all())->toBe(['198.51.100.9', '203.0.113.0/24'])
            ->and($site->networks()->first()->label)->toBe('From the “Office” policy');
    }

    expect(WorkLocationNetwork::query()->where('work_location_id', $closed->id)->count())->toBe(0)
        ->and($listed->refresh()->settings['capture'])->not->toHaveKey('web_ip_allowlist')
        ->and($listed->settings()->webRequiresNetwork)->toBeTrue()
        ->and($listed->settings()->geofence)->toBe('flag')
        ->and($empty->refresh()->settings()->webRequiresNetwork)->toBeFalse();
});
