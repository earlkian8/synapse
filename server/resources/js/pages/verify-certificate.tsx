import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { BadgeCheck, CircleSlash, Clock3, SearchX } from 'lucide-react';
import AppLogoIcon from '@/components/app-logo-icon';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { cn } from '@/lib/utils';

type VerificationResult = {
    status: 'valid' | 'expired' | 'withdrawn';
    /** "training certificate", "award certificate", "Certificate of Employment". */
    kind: string;
    code: string;
    company: { name: string; logo: string | null };
    holder: string | null;
    title: string | null;
    facts: { label: string; value: string }[];
};

type VerifyPageProps = {
    code: string | null;
    result: VerificationResult | null;
};

const STATUS = {
    valid: {
        icon: BadgeCheck,
        label: 'Genuine',
        tone: 'text-emerald-700 bg-emerald-50 ring-emerald-600/20 dark:text-emerald-300 dark:bg-emerald-950/50 dark:ring-emerald-400/30',
    },
    expired: {
        icon: Clock3,
        label: 'Genuine, but expired',
        tone: 'text-amber-800 bg-amber-50 ring-amber-600/20 dark:text-amber-300 dark:bg-amber-950/50 dark:ring-amber-400/30',
    },
    withdrawn: {
        icon: CircleSlash,
        label: 'Withdrawn',
        tone: 'text-red-700 bg-red-50 ring-red-600/20 dark:text-red-300 dark:bg-red-950/50 dark:ring-red-400/30',
    },
} as const;

/**
 * Checking a certificate (ADR 0111), for anyone who is handed one — no
 * account needed. The QR code on a certificate opens its own address here;
 * the code printed beside it can be typed in. It says whether a company using
 * this app issued it, to whom and for what, and whether it still stands —
 * nothing more than the certificate itself says.
 */
export default function VerifyCertificate() {
    const { code, result } = usePage<VerifyPageProps>().props;
    const form = useForm({ code: code ?? '' });

    const submit = (event: React.FormEvent) => {
        event.preventDefault();
        form.post('/verify');
    };

    return (
        <>
            <Head
                title={
                    result
                        ? `Certificate ${result.code}`
                        : 'Check a certificate'
                }
            >
                <meta name="robots" content="noindex" />
            </Head>

            <div className="flex min-h-screen flex-col bg-muted/40 text-foreground dark:bg-background">
                <header className="mx-auto flex w-full max-w-xl items-center justify-between px-5 py-6">
                    <Link
                        href="/verify"
                        className="flex items-center gap-2"
                        aria-label="Check a certificate"
                    >
                        <AppLogoIcon className="h-6 w-auto" />
                        <span className="text-sm font-semibold">
                            Certificate check
                        </span>
                    </Link>
                </header>

                <main className="mx-auto flex w-full max-w-xl flex-1 flex-col gap-6 px-5 pb-16">
                    {code !== null && (
                        <section aria-live="polite">
                            {result ? (
                                <Result result={result} />
                            ) : (
                                <NotFound code={code} />
                            )}
                        </section>
                    )}

                    <section
                        className={cn(
                            'flex flex-col gap-4',
                            code === null && 'pt-6 sm:pt-16',
                        )}
                    >
                        <div className="flex flex-col gap-1.5">
                            <h1
                                className={cn(
                                    'font-semibold tracking-tight',
                                    code === null ? 'text-2xl' : 'text-base',
                                )}
                            >
                                {code === null
                                    ? 'Check a certificate'
                                    : 'Check another'}
                            </h1>
                            <p className="text-sm text-muted-foreground">
                                Type the code printed under the certificate’s QR
                                code, or scan the QR code with your phone’s
                                camera.
                            </p>
                        </div>

                        <form onSubmit={submit} className="flex flex-col gap-2">
                            <div className="flex gap-2">
                                <label htmlFor="code" className="sr-only">
                                    Certificate code
                                </label>
                                <input
                                    id="code"
                                    value={form.data.code}
                                    onChange={(e) =>
                                        form.setData(
                                            'code',
                                            e.target.value.toUpperCase(),
                                        )
                                    }
                                    placeholder="XXXXX-XXXXX"
                                    autoComplete="off"
                                    autoCapitalize="characters"
                                    spellCheck={false}
                                    maxLength={24}
                                    required
                                    className="h-11 min-w-0 flex-1 rounded-lg border border-input bg-background px-3.5 font-mono text-base tracking-[0.12em] uppercase shadow-xs outline-none placeholder:tracking-[0.12em] placeholder:text-muted-foreground/60 focus-visible:border-ring focus-visible:ring-2 focus-visible:ring-ring/40"
                                />
                                <Button
                                    type="submit"
                                    className="h-11 px-5"
                                    disabled={form.processing}
                                >
                                    {form.processing && <Spinner />}
                                    Check
                                </Button>
                            </div>
                            <InputError message={form.errors.code} />
                        </form>
                    </section>
                </main>
            </div>
        </>
    );
}

function Result({ result }: { result: VerificationResult }) {
    const status = STATUS[result.status];
    const Icon = status.icon;

    return (
        <article className="overflow-hidden rounded-2xl bg-background shadow-sm ring-1 ring-border">
            <div className="flex items-center gap-3 border-b border-border px-5 py-4">
                {result.company.logo ? (
                    <img
                        src={result.company.logo}
                        alt=""
                        className="size-10 shrink-0 rounded-md object-contain"
                    />
                ) : (
                    <span className="flex size-10 shrink-0 items-center justify-center rounded-md bg-muted text-sm font-semibold">
                        {result.company.name.slice(0, 1)}
                    </span>
                )}
                <div className="min-w-0">
                    <p className="truncate text-sm font-medium">
                        {result.company.name}
                    </p>
                    <p className="text-xs text-muted-foreground">
                        Issued this {result.kind}
                    </p>
                </div>
            </div>

            <div className="flex flex-col gap-5 px-5 py-6">
                <span
                    className={cn(
                        'inline-flex w-fit items-center gap-1.5 rounded-full px-2.5 py-1 text-sm font-medium ring-1',
                        status.tone,
                    )}
                >
                    <Icon className="size-4" />
                    {status.label}
                </span>

                {result.status === 'withdrawn' ? (
                    <p className="text-sm leading-relaxed text-muted-foreground">
                        {result.company.name} issued a certificate with this
                        code, but it has since been withdrawn. It no longer
                        stands. Ask {result.company.name} if you need to know
                        more.
                    </p>
                ) : (
                    <div className="flex flex-col gap-1">
                        <p className="text-sm text-muted-foreground">
                            Awarded to
                        </p>
                        <p className="text-2xl font-semibold tracking-tight">
                            {result.holder ?? 'A former employee'}
                        </p>
                        {result.title && (
                            <p className="text-base">{result.title}</p>
                        )}
                    </div>
                )}

                {result.facts.length > 0 && (
                    <dl className="grid grid-cols-1 gap-x-6 gap-y-3 border-t border-border pt-5 sm:grid-cols-2">
                        {result.facts.map((fact) => (
                            <div
                                key={fact.label}
                                className="flex flex-col gap-0.5"
                            >
                                <dt className="text-xs text-muted-foreground">
                                    {fact.label}
                                </dt>
                                <dd className="text-sm font-medium">
                                    {fact.value}
                                </dd>
                            </div>
                        ))}
                    </dl>
                )}

                <p className="text-xs text-muted-foreground">
                    Code{' '}
                    <span className="font-mono tracking-wider text-foreground">
                        {result.code}
                    </span>
                    . What this page says comes from {result.company.name}’s own
                    records today — compare it with the certificate you were
                    given.
                </p>
            </div>
        </article>
    );
}

function NotFound({ code }: { code: string }) {
    return (
        <div className="flex items-start gap-3 rounded-2xl bg-background px-5 py-5 shadow-sm ring-1 ring-border">
            <SearchX className="mt-0.5 size-5 shrink-0 text-muted-foreground" />
            <div className="flex flex-col gap-1">
                <p className="text-sm font-medium">
                    No certificate has the code{' '}
                    <span className="font-mono tracking-wider">{code}</span>
                </p>
                <p className="text-sm text-muted-foreground">
                    Check it against the certificate — the letters O and I and
                    the numbers 0 and 1 are never used. If it still isn’t found,
                    the certificate wasn’t issued here.
                </p>
            </div>
        </div>
    );
}
