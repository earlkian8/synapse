<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use App\Support\Attendance\OfficeNetworks;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One internet connection a site's people punch through (ADR 0119): how a punch
 * is shown to be on site by its network rather than its position
 * ({@see OfficeNetworks}).
 *
 * `kind` says how SYNAPSE knows it:
 *
 *  - `address` — an address or range somebody typed, or took from the
 *    connection they were on. For an office whose address never changes.
 *  - `hostname` — a dynamic DNS name the office's router keeps pointed at
 *    itself, looked up when a punch is judged. For an office whose address
 *    changes and whose router can say so.
 *  - `learned` — an address SYNAPSE saw the site's own kiosk or QR screen on,
 *    or two people punch from inside its fence. For an office whose address
 *    changes and nobody can say to what. Trusted only while it keeps being
 *    seen ({@see OfficeNetworks::LEARNED_TRUST_HOURS}).
 */
class WorkLocationNetwork extends Model
{
    use BelongsToOrganization;

    /** @var list<string> */
    public const KINDS = ['address', 'hostname', 'learned'];

    /** The kinds somebody enters; `learned` is only ever SYNAPSE's. */
    public const ENTERED_KINDS = ['address', 'hostname'];

    /** @var list<string> */
    public const LEARNED_FROM = ['kiosk', 'qr_station', 'punches'];

    /** The most addresses and names a site may be given by hand. */
    public const MAX_ENTERED = 50;

    protected $fillable = [
        'organization_id',
        'work_location_id',
        'kind',
        'value',
        'label',
        'learned_from',
        'last_seen_at',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'last_seen_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<WorkLocation, $this>
     */
    public function location(): BelongsTo
    {
        return $this->belongsTo(WorkLocation::class, 'work_location_id');
    }

    /**
     * Whether a learned address still counts: seen within the trust window.
     * An entered one always does.
     */
    public function isTrusted(): bool
    {
        if ($this->kind !== 'learned') {
            return true;
        }

        return $this->last_seen_at !== null
            && $this->last_seen_at->gte(now()->subHours(OfficeNetworks::LEARNED_TRUST_HOURS));
    }

    /**
     * Only what a punch can be matched against now: every entered network,
     * and the learned ones seen recently enough.
     *
     * @param  Builder<WorkLocationNetwork>  $query
     */
    public function scopeTrusted(Builder $query): void
    {
        $query->where(fn (Builder $query) => $query
            ->where('kind', '!=', 'learned')
            ->orWhere('last_seen_at', '>=', now()->subHours(OfficeNetworks::LEARNED_TRUST_HOURS)));
    }
}
