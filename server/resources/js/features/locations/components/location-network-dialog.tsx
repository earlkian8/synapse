import { router } from '@inertiajs/react';
import {
    Check,
    Globe,
    Network,
    Plus,
    Radar,
    TriangleAlert,
    Undo2,
    Wifi,
    X,
} from 'lucide-react';
import { useState } from 'react';
import InputError from '@/components/input-error';
import {
    Modal,
    ModalBody,
    ModalContent,
    ModalFooter,
    ModalHeader,
    ModalIcon,
} from '@/components/modal';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { Switch } from '@/components/ui/switch';
import { ago } from '@/features/kiosks/format';
import { cn } from '@/lib/utils';
import { locationRoutes } from '../routes';
import type { Connection, OfficeNetwork, WorkLocation } from '../types';

type Props = {
    location: WorkLocation | null;
    open: boolean;
    onOpenChange: (open: boolean) => void;
    connection: Connection;
};

/** How a learned address was learned, as the row says it. */
const LEARNED_FROM: Record<string, string> = {
    kiosk: 'From a kiosk here',
    qr_station: 'From a QR station screen here',
    punches: 'From people punching inside the fence',
};

/** How long a learned address keeps counting unseen — `OfficeNetworks::LEARNED_TRUST_HOURS`. */
const TRUST_DAYS = 3;

/**
 * A site's office network (ADR 0119): the internet connections its people
 * punch through, so a punch can be shown to be on site by the connection it
 * came through as well as by where the phone was.
 *
 * Three ways in, for three kinds of office: an address typed (or taken from
 * this browser's connection) for an office whose address never changes; a
 * dynamic DNS name its router keeps pointed at itself; and learning — the
 * site's own kiosk and QR screen, or two people punching inside the fence —
 * for an office whose provider changes its address and nobody can say to what.
 */
export function LocationNetworkDialog({
    location,
    open,
    onOpenChange,
    connection,
}: Props) {
    return (
        <Modal open={open} onOpenChange={onOpenChange}>
            <ModalContent size="lg">
                <ModalHeader
                    icon={
                        <ModalIcon>
                            <Wifi />
                        </ModalIcon>
                    }
                    title={
                        location
                            ? `${location.name} office network`
                            : 'Office network'
                    }
                    description="A punch that comes through one of these connections counts as made here, when a policy checks the office network."
                />

                {open && location && (
                    <Body
                        key={location.id}
                        location={location}
                        connection={connection}
                        onDone={() => onOpenChange(false)}
                    />
                )}
            </ModalContent>
        </Modal>
    );
}

/** A row being edited: what was typed, its note, and the saved row it was. */
type Draft = {
    key: string;
    value: string;
    label: string;
    saved: OfficeNetwork | null;
};

function Body({
    location,
    connection,
    onDone,
}: {
    location: WorkLocation;
    connection: Connection;
    onDone: () => void;
}) {
    const networks = location.networks ?? [];
    const learned = networks.filter((network) => network.kind === 'learned');

    const [rows, setRows] = useState<Draft[]>(() =>
        networks
            .filter((network) => network.kind !== 'learned')
            .map((network) => ({
                key: `saved-${network.id}`,
                value: network.value,
                label: network.label ?? '',
                saved: network,
            })),
    );
    const [forget, setForget] = useState<Set<number>>(() => new Set());
    const [fromDevices, setFromDevices] = useState(
        location.learn_network_from_devices,
    );
    const [fromPunches, setFromPunches] = useState(
        location.learn_network_from_punches,
    );
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [saving, setSaving] = useState(false);

    const filled = rows.filter((row) => row.value.trim() !== '');
    // Validation errors name the rows sent, which skip the blank ones.
    const rowError = (row: Draft) => {
        const index = filled.indexOf(row);

        return index === -1
            ? undefined
            : (errors[`networks.${index}.value`] ??
                  errors[`networks.${index}.label`]);
    };

    const hereAlready =
        connection.network !== null &&
        rows.some(
            (row) =>
                row.value.trim().toLowerCase() ===
                connection.network?.toLowerCase(),
        );

    const add = (value = '', label = '') =>
        setRows((current) => [
            ...current,
            { key: crypto.randomUUID(), value, label, saved: null },
        ]);

    const change = (key: string, patch: Partial<Draft>) =>
        setRows((current) =>
            current.map((row) =>
                row.key === key ? { ...row, ...patch } : row,
            ),
        );

    const remove = (key: string) =>
        setRows((current) => current.filter((row) => row.key !== key));

    const toggleForget = (id: number) =>
        setForget((current) => {
            const next = new Set(current);

            if (next.has(id)) {
                next.delete(id);
            } else {
                next.add(id);
            }

            return next;
        });

    const save = () =>
        router.put(
            locationRoutes.network(location.hashid),
            {
                networks: filled.map((row) => ({
                    value: row.value.trim(),
                    label: row.label.trim() || null,
                })),
                forget: [...forget],
                learn_network_from_devices: fromDevices,
                learn_network_from_punches: fromPunches,
            },
            {
                preserveScroll: true,
                onStart: () => setSaving(true),
                onFinish: () => setSaving(false),
                onError: (bag) => setErrors(bag as Record<string, string>),
                onSuccess: onDone,
            },
        );

    return (
        <>
            <ModalBody className="flex flex-col gap-5">
                <ThisConnection
                    connection={connection}
                    site={location.name}
                    listed={hereAlready}
                    onAdd={() =>
                        connection.network &&
                        add(connection.network, 'Added from this browser')
                    }
                />

                {/* What the site is given by hand. */}
                <section className="flex flex-col gap-2">
                    <div>
                        <h3 className="text-sm font-medium">
                            Addresses and names
                        </h3>
                        <p className="text-xs text-muted-foreground">
                            An address (203.0.113.10), a range (203.0.113.0/28),
                            or a dynamic DNS name your router keeps up to date
                            (office.example.ddns.net). Ask whoever set up your
                            internet, or look in the router’s settings.
                        </p>
                    </div>

                    {rows.length > 0 && (
                        <ul className="divide-y divide-border rounded-lg border border-border">
                            {rows.map((row) => (
                                <EnteredRow
                                    key={row.key}
                                    row={row}
                                    error={rowError(row)}
                                    onChange={(patch) => change(row.key, patch)}
                                    onRemove={() => remove(row.key)}
                                />
                            ))}
                        </ul>
                    )}

                    <div className="flex flex-wrap items-center gap-2">
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            onClick={() => add()}
                        >
                            <Plus className="size-4" />
                            Add an address or name
                        </Button>
                        <InputError message={errors.networks} />
                    </div>
                </section>

                {/* What the site learned, and how it learns. */}
                <section className="flex flex-col gap-2">
                    <div>
                        <h3 className="text-sm font-medium">
                            Learned addresses
                        </h3>
                        <p className="text-xs text-muted-foreground">
                            For an office whose internet provider changes its
                            address. A learned address stops counting after{' '}
                            {TRUST_DAYS} days unseen: the provider will have
                            given it to someone else.
                        </p>
                    </div>

                    {learned.length === 0 ? (
                        <p className="rounded-lg border border-dashed border-border px-3 py-3 text-sm text-muted-foreground">
                            {fromDevices || fromPunches
                                ? 'Nothing learned yet. An address appears here once this site’s kiosk or QR screen reaches SYNAPSE, or people agree on one.'
                                : 'Nothing learned. Turn on learning below to follow a changing address.'}
                        </p>
                    ) : (
                        <ul className="divide-y divide-border rounded-lg border border-border">
                            {learned.map((network) => (
                                <LearnedRow
                                    key={network.id}
                                    network={network}
                                    forgotten={forget.has(network.id)}
                                    onToggle={() => toggleForget(network.id)}
                                />
                            ))}
                        </ul>
                    )}

                    <div className="flex flex-col divide-y divide-border rounded-lg border border-border">
                        <Toggle
                            id={`learn-devices-${location.id}`}
                            checked={fromDevices}
                            onCheckedChange={setFromDevices}
                            title="Learn from this site’s kiosks and QR screens"
                            hint="They stand on the site, so the address they reach SYNAPSE from is the office’s. A changed address is followed within minutes."
                        />
                        <Toggle
                            id={`learn-punches-${location.id}`}
                            checked={fromPunches}
                            onCheckedChange={setFromPunches}
                            title="Learn from people punching here"
                            hint="An address counts once two different people punch from it on the same day, each inside the fence with a sure location. One person alone can’t teach it."
                        />
                    </div>
                </section>
            </ModalBody>

            <ModalFooter>
                <Button type="button" variant="ghost" onClick={onDone}>
                    Cancel
                </Button>
                <Button type="button" onClick={save} disabled={saving}>
                    {saving && <Spinner />}
                    Save network
                </Button>
            </ModalFooter>
        </>
    );
}

/**
 * The address SYNAPSE sees this browser on — the quickest way to give a site
 * its network is to open this page from the office. A local address means the
 * addresses SYNAPSE sees aren't the office's public one, and says why.
 */
function ThisConnection({
    connection,
    site,
    listed,
    onAdd,
}: {
    connection: Connection;
    site: string;
    listed: boolean;
    onAdd: () => void;
}) {
    if (connection.ip === null) {
        return null;
    }

    if (!connection.is_public) {
        return (
            <div className="flex items-start gap-3 rounded-lg border border-amber-500/30 bg-amber-500/10 px-3 py-2.5 text-sm">
                <TriangleAlert className="mt-0.5 size-4 shrink-0 text-amber-600 dark:text-amber-400" />
                <p>
                    SYNAPSE sees this browser on a local address,{' '}
                    <span className="font-mono text-xs">{connection.ip}</span>.
                    That is right when SYNAPSE runs inside your office network:
                    add your network’s range, such as{' '}
                    <span className="font-mono text-xs">192.168.1.0/24</span>.
                    Otherwise the server isn’t passing people’s real addresses
                    on; ask whoever runs SYNAPSE to set its trusted proxies.
                </p>
            </div>
        );
    }

    const here = connection.site === site;

    return (
        <div
            className={cn(
                'flex flex-wrap items-center gap-x-3 gap-y-2 rounded-lg border px-3 py-2.5',
                here
                    ? 'border-[#0ABFBF]/40 bg-[#0ABFBF]/[0.06]'
                    : 'border-border bg-muted/40',
            )}
        >
            <span
                className={cn(
                    'flex size-8 shrink-0 items-center justify-center rounded-full',
                    here
                        ? 'bg-[#0ABFBF]/15 text-[#0a8b91] dark:text-[#0ABFBF]'
                        : 'bg-background text-muted-foreground',
                )}
            >
                {here ? (
                    <Check className="size-4" />
                ) : (
                    <Wifi className="size-4" />
                )}
            </span>
            <div className="min-w-0 flex-1">
                <p className="text-sm">
                    {here
                        ? 'You’re on this site’s office network.'
                        : connection.site
                          ? `You’re on ${connection.site}’s office network.`
                          : 'Your connection right now'}
                </p>
                <p className="font-mono text-xs text-muted-foreground">
                    {connection.ip}
                    {connection.network !== connection.ip &&
                        ` · network ${connection.network}`}
                </p>
            </div>
            {!here && (
                <Button
                    type="button"
                    size="sm"
                    variant="outline"
                    disabled={listed}
                    onClick={onAdd}
                    title="Add it if you’re at this site now"
                >
                    {listed ? (
                        <>
                            <Check className="size-4" />
                            Added
                        </>
                    ) : (
                        <>
                            <Plus className="size-4" />
                            Add this connection
                        </>
                    )}
                </Button>
            )}
        </div>
    );
}

/** Whether what was typed reads as a name rather than an address. */
function looksLikeName(value: string): boolean {
    const text = value.trim();

    return /[g-z]/i.test(text) || (/[a-z]/i.test(text) && !text.includes(':'));
}

/** An address or name given by hand, with its note. */
function EnteredRow({
    row,
    error,
    onChange,
    onRemove,
}: {
    row: Draft;
    error?: string;
    onChange: (patch: Partial<Draft>) => void;
    onRemove: () => void;
}) {
    const isName = row.value.trim() !== '' && looksLikeName(row.value);
    const Icon = isName ? Globe : Network;
    // Where a saved name points now — not for one being retyped.
    const resolved =
        row.saved?.kind === 'hostname' && row.saved.value === row.value.trim()
            ? row.saved.resolves_to
            : null;

    return (
        <li className="flex flex-col gap-1.5 px-3 py-2.5">
            <div className="flex items-center gap-2">
                <Icon
                    className="size-4 shrink-0 text-muted-foreground"
                    aria-hidden
                />
                <Input
                    value={row.value}
                    onChange={(event) =>
                        onChange({ value: event.target.value })
                    }
                    placeholder="203.0.113.10 or office.example.net"
                    aria-label="Address, range or name"
                    aria-invalid={Boolean(error)}
                    spellCheck={false}
                    autoCapitalize="off"
                    className="h-8 min-w-0 flex-[3] font-mono text-xs"
                />
                <Input
                    value={row.label}
                    onChange={(event) =>
                        onChange({ label: event.target.value })
                    }
                    placeholder="Note, e.g. Main line"
                    aria-label="Note"
                    maxLength={120}
                    className="hidden h-8 min-w-0 flex-[2] text-xs sm:block"
                />
                <Button
                    type="button"
                    variant="ghost"
                    size="icon"
                    className="size-8 shrink-0 text-muted-foreground hover:text-destructive"
                    aria-label={`Remove ${row.value || 'this row'}`}
                    onClick={onRemove}
                >
                    <X className="size-4" />
                </Button>
            </div>
            {resolved !== null && (
                <p className="pl-6 text-xs text-muted-foreground">
                    {resolved.length > 0 ? (
                        <>
                            Points to{' '}
                            <span className="font-mono">
                                {resolved.join(', ')}
                            </span>{' '}
                            now
                        </>
                    ) : (
                        <span className="text-amber-700 dark:text-amber-300">
                            Doesn’t answer right now. Check the name, and that
                            the router keeps it up to date.
                        </span>
                    )}
                </p>
            )}
            {error && <InputError message={error} className="pl-6" />}
        </li>
    );
}

/** An address the site learned, and whether it still counts. */
function LearnedRow({
    network,
    forgotten,
    onToggle,
}: {
    network: OfficeNetwork;
    forgotten: boolean;
    onToggle: () => void;
}) {
    return (
        <li className="flex items-center gap-3 px-3 py-2.5">
            <Radar
                className={cn(
                    'size-4 shrink-0',
                    network.trusted && !forgotten
                        ? 'text-[#0a8b91] dark:text-[#0ABFBF]'
                        : 'text-muted-foreground',
                )}
                aria-hidden
            />
            <div className="min-w-0 flex-1">
                <p
                    className={cn(
                        'truncate font-mono text-xs',
                        forgotten && 'text-muted-foreground line-through',
                    )}
                >
                    {network.value}
                </p>
                <p className="text-xs text-muted-foreground">
                    {forgotten
                        ? 'Forgotten when you save'
                        : [
                              LEARNED_FROM[network.learned_from ?? ''] ??
                                  'Learned',
                              network.trusted
                                  ? `seen ${ago(network.last_seen_at)}`
                                  : `no longer counts, last seen ${ago(network.last_seen_at)}`,
                          ].join(' · ')}
                </p>
            </div>
            <Button
                type="button"
                variant="ghost"
                size="sm"
                onClick={onToggle}
                className="shrink-0"
            >
                {forgotten ? (
                    <>
                        <Undo2 className="size-4" />
                        Keep
                    </>
                ) : (
                    'Forget'
                )}
            </Button>
        </li>
    );
}

function Toggle({
    id,
    checked,
    onCheckedChange,
    title,
    hint,
}: {
    id: string;
    checked: boolean;
    onCheckedChange: (checked: boolean) => void;
    title: string;
    hint: string;
}) {
    return (
        <div className="flex items-start justify-between gap-4 px-3 py-2.5">
            <label htmlFor={id} className="min-w-0 cursor-pointer">
                <span className="block text-sm">{title}</span>
                <span className="mt-0.5 block text-xs text-muted-foreground">
                    {hint}
                </span>
            </label>
            <Switch
                id={id}
                checked={checked}
                onCheckedChange={onCheckedChange}
            />
        </div>
    );
}
