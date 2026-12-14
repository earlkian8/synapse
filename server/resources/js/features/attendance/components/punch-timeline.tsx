import {
    CameraOff,
    CloudOff,
    ImageOff,
    MapPin,
    MapPinCheck,
    MapPinX,
    StickyNote,
    Wifi,
    WifiOff,
} from 'lucide-react';
import { useState } from 'react';
import { useOrganizationTimeZone } from '@/hooks/use-organization-time-zone';
import { cn } from '@/lib/utils';
import { formatTime, PUNCH_META, sourceLabel } from '../constants';
import type { Punch } from '../types';

/**
 * The day's punch trail: every punch, and the photo taken with it.
 *
 * The photo is the whole reason the trail is auditable — it is what makes a
 * punch taken away from the office checkable — so it sits **on the row it
 * belongs to**, at a size a face can be recognised in, rather than being
 * repeated in a column beside it.
 *
 * A punch with no photo still gets a tile, saying which of the three things
 * happened: the source never takes one (a web punch), the mobile
 * app was expected to and did not, or the file has since gone. A blank space
 * says none of that, and "no evidence" and "evidence missing" are not the same
 * finding.
 */
export function PunchTimeline({
    punches,
    timeZone,
}: {
    punches: Punch[];
    /** The clock the day was judged on, when it is a site's own (ADR 0079). */
    timeZone?: string | null;
}) {
    if (punches.length === 0) {
        return (
            <p className="rounded-lg border border-dashed border-border px-3 py-5 text-center text-sm text-muted-foreground">
                No punches on this day. Anything recorded by hand will appear
                here too.
            </p>
        );
    }

    return (
        <ol className="divide-y divide-border overflow-hidden rounded-lg border border-border">
            {punches.map((punch) => (
                <PunchRow
                    key={punch.id}
                    punch={punch}
                    timeZone={timeZone ?? undefined}
                />
            ))}
        </ol>
    );
}

/** One punch: what happened and when, where it came from, and the proof. */
function PunchRow({
    punch,
    timeZone: own,
}: {
    punch: Punch;
    timeZone?: string;
}) {
    const organization = useOrganizationTimeZone();
    const timeZone = own ?? organization;
    const meta = PUNCH_META[punch.type];
    const Icon = meta.icon;
    const hasGeo = punch.latitude !== null && punch.longitude !== null;

    return (
        <li className="flex items-center gap-3 px-3 py-2.5">
            <span
                className={cn(
                    'flex size-7 shrink-0 items-center justify-center rounded-full',
                    meta.accent,
                )}
            >
                <Icon className="size-3.5" />
            </span>

            <div className="min-w-0 flex-1">
                <p className="text-sm font-medium">
                    {meta.label}
                    <span className="ml-2 text-xs font-normal text-muted-foreground tabular-nums">
                        {formatTime(punch.punched_at, timeZone)}
                    </span>
                </p>

                <div className="mt-0.5 flex flex-wrap items-center gap-x-2 gap-y-0.5 text-[11px] text-muted-foreground">
                    <span className="rounded bg-muted px-1.5 py-0.5">
                        {punch.kiosk
                            ? `${punch.kiosk} kiosk`
                            : punch.qr_station
                              ? `QR at ${punch.qr_station}`
                              : sourceLabel(punch.source)}
                    </span>
                    {hasGeo && (
                        <a
                            href={`https://www.google.com/maps?q=${punch.latitude},${punch.longitude}`}
                            target="_blank"
                            rel="noreferrer"
                            className="inline-flex items-center gap-1 hover:text-foreground"
                        >
                            <MapPin className="size-3" />
                            {punch.latitude?.toFixed(4)},{' '}
                            {punch.longitude?.toFixed(4)}
                        </a>
                    )}
                    {punch.note && (
                        <span className="inline-flex min-w-0 items-center gap-1">
                            <StickyNote className="size-3 shrink-0" />
                            <span className="truncate">{punch.note}</span>
                        </span>
                    )}
                    {punch.recorder && <span>by {punch.recorder}</span>}
                </div>

                <Capture punch={punch} timeZone={timeZone} />
            </div>

            <PunchPhoto punch={punch} />
        </li>
    );
}

/**
 * What capture learned about a punch (ADR 0040): whether it was on site — by
 * the fence, and by the office network (ADR 0119) — what sent it, and whether
 * a phone queued it offline. One quiet line, and only
 * when there is something to say — most web punches at a company without
 * locations have nothing here.
 */
function Capture({
    punch,
    timeZone: own,
}: {
    punch: Punch;
    timeZone?: string;
}) {
    const organization = useOrganizationTimeZone();
    const timeZone = own ?? organization;
    const skewMinutes =
        punch.clock_skew_seconds != null
            ? Math.round(Math.abs(punch.clock_skew_seconds) / 60)
            : 0;

    // A kiosk reports no position: it is placed at the site it stands at.
    const atKiosk = punch.source === 'kiosk';

    const place = (() => {
        if (punch.within_geofence === true && atKiosk) {
            return {
                icon: MapPinCheck,
                tone: 'text-emerald-600 dark:text-emerald-400',
                text: `On site at ${punch.location?.name ?? 'a work location'}`,
            };
        }

        if (punch.within_geofence === false && atKiosk) {
            return {
                icon: MapPinX,
                tone: 'text-rose-600 dark:text-rose-400',
                text:
                    punch.distance_meters != null && punch.location
                        ? `Off site: the kiosk is ${formatMeters(punch.distance_meters)} from ${punch.location.name}`
                        : 'Off site: the kiosk isn’t set to a site',
            };
        }

        if (punch.within_geofence === true) {
            return {
                icon: MapPinCheck,
                tone: 'text-emerald-600 dark:text-emerald-400',
                text: `On site at ${punch.location?.name ?? 'a work location'}${punch.distance_meters != null ? `, ${formatMeters(punch.distance_meters)} from its centre` : ''}`,
            };
        }

        if (punch.within_geofence === false) {
            return {
                icon: MapPinX,
                tone: 'text-rose-600 dark:text-rose-400',
                text:
                    punch.distance_meters != null && punch.location
                        ? `Off site: ${formatMeters(punch.distance_meters)} from ${punch.location.name}`
                        : 'Off site: no location was shared',
            };
        }

        return punch.location
            ? {
                  icon: MapPin,
                  tone: 'text-muted-foreground',
                  text: `At ${punch.location.name}`,
              }
            : null;
    })();

    // The network it came through (ADR 0119), when a policy looked.
    const network = (() => {
        if (punch.on_network === true) {
            return {
                icon: Wifi,
                tone: 'text-emerald-600 dark:text-emerald-400',
                text: `On the office network${punch.network_location ? ` at ${punch.network_location}` : ''}`,
            };
        }

        if (punch.on_network === false) {
            return {
                icon: WifiOff,
                tone: 'text-rose-600 dark:text-rose-400',
                text: punch.offline
                    ? 'Network not shown: sent after being offline'
                    : 'Off the office network',
            };
        }

        return null;
    })();

    if (!place && !network && !punch.offline) {
        return null;
    }

    return (
        <div className="mt-1 flex flex-wrap items-center gap-x-3 gap-y-0.5 text-[11px]">
            {place && (
                <span
                    className={cn('inline-flex items-center gap-1', place.tone)}
                >
                    <place.icon className="size-3 shrink-0" />
                    {place.text}
                </span>
            )}
            {network && (
                <span
                    className={cn(
                        'inline-flex items-center gap-1',
                        network.tone,
                    )}
                    title={
                        punch.ip_address
                            ? `Came from ${punch.ip_address}`
                            : undefined
                    }
                >
                    <network.icon className="size-3 shrink-0" />
                    {network.text}
                </span>
            )}
            {punch.offline && (
                <span
                    className="inline-flex items-center gap-1 text-muted-foreground"
                    title="The phone was offline and sent this punch when it reconnected. The time is the one the phone gave it."
                >
                    <CloudOff className="size-3 shrink-0" />
                    Sent after being offline
                    {punch.received_at &&
                        `, arrived ${formatTime(punch.received_at, timeZone)}`}
                </span>
            )}
            {skewMinutes > 0 && (
                <span className="text-amber-600 dark:text-amber-400">
                    Sender’s clock off by {skewMinutes} min
                </span>
            )}
        </div>
    );
}

/** "80 m", "1.2 km". */
function formatMeters(meters: number): string {
    return meters < 1000 ? `${meters} m` : `${(meters / 1000).toFixed(1)} km`;
}

/**
 * Why a punch has no photo, short enough to sit inside the tile. The prose form
 * ({@link sourceLabel}) stays on the row itself and in the tile's tooltip. A
 * retired source (ADR 0054) never took one.
 */
const NO_PHOTO: Record<string, string> = {
    web: 'Web punch',
    mobile: 'Not taken',
    qr: 'Not taken',
    kiosk: 'No camera',
    manual: 'By hand',
    system: 'Automatic',
};

/**
 * The proof, or the reason there is none. Every punch gets a tile so the column
 * stays a column: the trail reads down it as evenly as it reads down the times.
 */
function PunchPhoto({ punch }: { punch: Punch }) {
    const [broken, setBroken] = useState(false);
    const meta = PUNCH_META[punch.type];

    if (punch.photo && !broken) {
        return (
            <a
                href={punch.photo}
                target="_blank"
                rel="noreferrer"
                title="Open the full-size photo"
                className="shrink-0 overflow-hidden rounded-md ring-1 ring-border focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
            >
                <img
                    src={punch.photo}
                    alt={`Photo taken at ${meta.label.toLowerCase()}`}
                    loading="lazy"
                    onError={() => setBroken(true)}
                    className="size-16 bg-muted object-cover transition-opacity hover:opacity-90"
                />
            </a>
        );
    }

    const state = broken
        ? { icon: ImageOff, title: 'Photo gone', note: 'File missing' }
        : {
              icon: CameraOff,
              title: 'No photo',
              note: NO_PHOTO[punch.source] ?? sourceLabel(punch.source),
          };

    const Icon = state.icon;

    return (
        <div
            className="flex size-16 shrink-0 flex-col items-center justify-center gap-0.5 rounded-md border border-dashed border-border bg-muted/40 px-1 text-center text-muted-foreground"
            title={
                broken
                    ? 'This photo is no longer available'
                    : `No photo was taken with this punch (${sourceLabel(punch.source)})`
            }
        >
            <Icon className="size-4" />
            <span className="text-[10px] leading-tight font-medium">
                {state.title}
            </span>
            <span className="text-[9px] leading-tight">{state.note}</span>
        </div>
    );
}
