<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use App\Support\Files\Uploads;
use Database\Factories\AttendancePunchFactory;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

/**
 * A single punch event on an {@see AttendanceRecord} (clock in/out or break),
 * carrying its capture context — source, GPS coordinates, the address it came
 * from and an optional selfie — so a mobile DTR app's punches are fully
 * auditable.
 *
 * A punch HR's edit replaces is never erased: it is soft-deleted, so what the
 * day said before survives.
 */
class AttendancePunch extends Model
{
    /** @use HasFactory<AttendancePunchFactory> */
    use BelongsToOrganization, HasFactory, SoftDeletes;

    /**
     * The kinds of punch, in their natural daily order.
     *
     * @var list<string>
     */
    public const TYPES = ['clock_in', 'break_start', 'break_end', 'clock_out'];

    /**
     * Where a punch can be captured — the sources an attendance policy chooses
     * among (ADR 0038). The kiosk is back for people with no phone (ADR 0092),
     * paired and PIN-protected; biometric scanners stay gone (ADR 0054), and a
     * punch one recorded keeps its `source`, which is history. `qr` is a phone
     * scanning the code a QR station shows (ADR 0103): the person is where the
     * screen is, at the moment it showed that code.
     *
     * @var list<string>
     */
    public const CAPTURE_SOURCES = ['web', 'mobile', 'qr', 'kiosk', 'manual'];

    /**
     * Where a punch originated: a capture source, or the end-of-day job closing
     * a forgotten clock-out (ADR 0041), which no policy can switch off.
     *
     * @var list<string>
     */
    public const SOURCES = [...self::CAPTURE_SOURCES, 'system'];

    /**
     * Sources whose punch is checked against a work location's fence: the ones
     * that report where the person was. A QR scan reports the phone's position
     * at the scan. A kiosk is placed at its site instead; HR's entry reports
     * nowhere.
     *
     * @var list<string>
     */
    public const LOCATED_SOURCES = ['web', 'mobile', 'qr'];

    protected $fillable = [
        'organization_id',
        'attendance_record_id',
        'employee_id',
        'type',
        'punched_at',
        'source',
        'attendance_kiosk_id',
        'attendance_qr_station_id',
        'device_hash',
        'latitude',
        'longitude',
        'accuracy',
        'work_location_id',
        'distance_meters',
        'within_geofence',
        'ip_address',
        'ip_network',
        'on_network',
        'network_location_id',
        'external_id',
        'device_punched_at',
        'received_at',
        'clock_skew_seconds',
        'photo',
        'note',
        'recorded_by',
    ];

    /** The phone's install id is kept to tell phones apart, never shown. */
    protected $hidden = ['device_hash'];

    protected function casts(): array
    {
        return [
            'punched_at' => 'datetime',
            'latitude' => 'decimal:7',
            'longitude' => 'decimal:7',
            'accuracy' => 'decimal:2',
            'distance_meters' => 'integer',
            'within_geofence' => 'boolean',
            'on_network' => 'boolean',
            'device_punched_at' => 'datetime',
            'received_at' => 'datetime',
            'clock_skew_seconds' => 'integer',
        ];
    }

    // ── Relationships ────────────────────────────────────────────────────────

    /**
     * @return BelongsTo<AttendanceRecord, $this>
     */
    public function record(): BelongsTo
    {
        return $this->belongsTo(AttendanceRecord::class, 'attendance_record_id');
    }

    /**
     * @return BelongsTo<Employee, $this>
     */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    /**
     * The user who recorded the punch (null when self-punched).
     *
     * @return BelongsTo<User, $this>
     */
    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    /**
     * The site the punch was nearest, when it was checked against one (ADR 0040).
     *
     * @return BelongsTo<WorkLocation, $this>
     */
    public function location(): BelongsTo
    {
        return $this->belongsTo(WorkLocation::class, 'work_location_id')->withTrashed();
    }

    /**
     * The site whose office network the punch came through (ADR 0119) — an
     * archived one included.
     *
     * @return BelongsTo<WorkLocation, $this>
     */
    public function networkLocation(): BelongsTo
    {
        return $this->belongsTo(WorkLocation::class, 'network_location_id')->withTrashed();
    }

    /**
     * The kiosk the punch was made at (ADR 0092) — a removed one included, so
     * the punch keeps saying where it came from.
     *
     * @return BelongsTo<AttendanceKiosk, $this>
     */
    public function kiosk(): BelongsTo
    {
        return $this->belongsTo(AttendanceKiosk::class, 'attendance_kiosk_id')->withTrashed();
    }

    /**
     * The QR station whose code the punch was scanned from (ADR 0103) — a
     * removed one included.
     *
     * @return BelongsTo<AttendanceQrStation, $this>
     */
    public function qrStation(): BelongsTo
    {
        return $this->belongsTo(AttendanceQrStation::class, 'attendance_qr_station_id')->withTrashed();
    }

    // ── Accessors ────────────────────────────────────────────────────────────

    /**
     * The selfie as a servable URL: an absolute URL is passed through as-is,
     * otherwise a link to the stored file through the app (ADR 0087). Null when unset.
     *
     * @return Attribute<string|null, never>
     */
    protected function photoUrl(): Attribute
    {
        return Attribute::make(
            get: function (): ?string {
                if (! $this->photo) {
                    return null;
                }

                return Str::startsWith($this->photo, ['http://', 'https://'])
                    ? $this->photo
                    : Uploads::url($this->photo);
            },
        );
    }
}
