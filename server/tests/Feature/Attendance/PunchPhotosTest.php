<?php

use App\Models\AttendancePunch;
use App\Models\AttendanceRecord;
use App\Support\Attendance\AttendancePolicySettings;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;

/*
| ADR 0116 — a punch's photo can't hold the punch up. A photo the server can't
| take is refused on the `photo` field alone, in words, so the app can send the
| punch again without it; a refused punch keeps no photo.
|
| "Today" is Friday 2026-09-18, 08:05 in Manila.
*/

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-09-18 08:05', 'Asia/Manila'));
    testOrganization();
});

/** Somebody signed in to the app, on the day shift, under these capture settings. */
function photoWorker(array $capture = []): void
{
    $user = actingAsUserWith(['attendance.clock']);
    dayShiftWorker($user, ['capture' => [...AttendancePolicySettings::fallback()->toArray()['capture'], ...$capture]]);
    Sanctum::actingAs($user);
}

/** Storage that refuses every file, as a bucket that is full or misconfigured does. */
function refusingUploads(): void
{
    $disk = Mockery::mock(Storage::fake('uploads'))->makePartial();
    $disk->shouldReceive('putFileAs')->andReturn(false);
    Storage::set('uploads', $disk);
}

test('a photo the storage refuses is turned away on its own, and the punch goes without it', function () {
    photoWorker();
    refusingUploads();

    $this->post('/api/attendance/punch', ['type' => 'clock_in', 'photo' => UploadedFile::fake()->image('me.jpg')], ['Accept' => 'application/json'])
        ->assertStatus(422)
        ->assertJsonPath('errors.photo.0', 'The photo couldn’t be saved on the server.')
        ->assertJsonMissingPath('errors.type');

    expect(AttendancePunch::count())->toBe(0);

    // What the app does next with a queued punch: send it without the photo.
    $this->postJson('/api/attendance/punch', ['type' => 'clock_in'])->assertOk();

    expect(AttendancePunch::sole()->photo)->toBeNull();
});

test('a photo too large for the server says so, rather than that it failed', function () {
    photoWorker();
    Storage::fake('uploads');

    $tooLarge = new UploadedFile(UploadedFile::fake()->image('me.jpg')->getPathname(), 'me.jpg', 'image/jpeg', UPLOAD_ERR_INI_SIZE, true);

    $this->post('/api/attendance/punch', ['type' => 'clock_in', 'photo' => $tooLarge], ['Accept' => 'application/json'])
        ->assertStatus(422)
        ->assertJsonPath('errors.photo.0', 'The photo didn’t upload. It may be too large.');

    expect(AttendanceRecord::count())->toBe(0);
});

test('a punch the policy refuses keeps no photo', function () {
    photoWorker();
    Storage::fake('uploads');

    // Not clocked in, so clocking out is out of order.
    $this->post('/api/attendance/punch', ['type' => 'clock_out', 'photo' => UploadedFile::fake()->image('me.jpg')], ['Accept' => 'application/json'])
        ->assertStatus(422);

    expect(Storage::disk('uploads')->allFiles('attendance/punches'))->toBe([]);
});

test('a punch with its photo keeps it', function () {
    photoWorker(['selfie_required' => true]);
    Storage::fake('uploads');

    $this->post('/api/attendance/punch', ['type' => 'clock_in', 'photo' => UploadedFile::fake()->image('me.jpg')], ['Accept' => 'application/json'])
        ->assertOk();

    $photo = AttendancePunch::sole()->photo;

    expect($photo)->toStartWith('attendance/punches/');
    Storage::disk('uploads')->assertExists($photo);
});
