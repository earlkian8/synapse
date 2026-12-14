import type { TimezoneOption } from '@/components/timezone-select';

/** A work location (ADR 0040): a site, its fence, and what its people default to. */
export type WorkLocation = {
    id: number;
    hashid: string;
    name: string;
    address: string | null;
    latitude: number;
    longitude: number;
    radius_meters: number;
    /** A circle, or a shape drawn corner by corner (ADR 0079). */
    fence_type: 'circle' | 'polygon';
    /** The shape's corners; null for a circle. */
    polygon: Corner[] | null;
    /** "150 m circle", "Shape · 6 corners · 1.2 ha". */
    fence_label: string;
    /** The clock the site keeps; null = the company's. */
    timezone: string | null;
    default_work_schedule_id: number | null;
    attendance_policy_id: number | null;
    schedule_name?: string | null;
    policy_name?: string | null;
    /** Learns its office network's address from its kiosks and QR screens (ADR 0119). */
    learn_network_from_devices: boolean;
    /** …and from two people punching from one address inside the fence. */
    learn_network_from_punches: boolean;
    /** Its office network — the active listing only. */
    networks?: OfficeNetwork[];
    is_active: boolean;
    is_archived: boolean;
    employees_count: number;
    /** Who is based here — the active listing only. */
    people?: { id: number; is_primary: boolean }[];
};

/**
 * One internet connection a site's people punch through (ADR 0119): an
 * address or range given by hand, a dynamic DNS name, or an address the site
 * learned.
 */
export type OfficeNetwork = {
    id: number;
    kind: 'address' | 'hostname' | 'learned';
    value: string;
    label: string | null;
    learned_from: 'kiosk' | 'qr_station' | 'punches' | null;
    last_seen_at: string | null;
    /** A learned address seen recently enough to count; always true otherwise. */
    trusted: boolean;
    /** Where a dynamic DNS name points now. */
    resolves_to: string[] | null;
};

/** The connection the Locations page was opened on (ADR 0119). */
export type Connection = {
    ip: string | null;
    /** What "Add this connection" adds: the address, or an IPv6 one's /64. */
    network: string | null;
    /** False for a local address: SYNAPSE runs inside the network, or behind a proxy it doesn't trust. */
    is_public: boolean;
    /** The site whose office network it already is. */
    site: string | null;
};

export type LocationEmployee = {
    id: number;
    full_name: string;
    initials: string;
    employee_no: string;
    department_id: number | null;
    photo: string | null;
};

export type Ref = { id: number; name: string };

/** A shape's corner: `[latitude, longitude]`. */
export type Corner = [number, number];

/** A fence being drawn: where, and how wide. */
export type Fence = {
    latitude: number;
    longitude: number;
    radius_meters: number;
};

export type LocationsPageProps = {
    locations: WorkLocation[];
    archivedLocations: WorkLocation[];
    options: {
        schedules: Ref[];
        policies: Ref[];
        departments: Ref[];
        employees: LocationEmployee[];
        /** The zones a site may keep (ADR 0079). */
        timezones: TimezoneOption[];
        /** The company's own zone, which a site keeps unless told otherwise. */
        organizationTimezone: string;
    };
    /** Policies that check where people punch. */
    checkingPolicies: { name: string; mode: 'flag' | 'block' }[];
    /** Policies that want the office network (ADR 0119); `web` asks it only of web punches. */
    networkPolicies: { name: string; mode: 'flag' | 'block' | 'web' }[];
    connection: Connection;
    can: { manage: boolean };
};
