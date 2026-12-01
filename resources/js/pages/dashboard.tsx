import { Form, Head, Link, usePage } from '@inertiajs/react';
import { ArrowUpRight, PackageCheck, Printer, Truck } from 'lucide-react';
import {
    pdf,
    store,
} from '@/actions/App/Http/Controllers/ShippingLabelController';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { dashboard } from '@/routes';

type ShippingLabel = {
    id: number;
    recipient: string;
    service: string;
    amount: string;
    currency: string;
    trackingCode: string | null;
    status: 'purchased' | 'ready';
    createdAt: string;
};

type PaginatedLabels = {
    data: ShippingLabel[];
    current_page: number;
    last_page: number;
    total: number;
    prev_page_url: string | null;
    next_page_url: string | null;
};

type PageProps = {
    labels: PaginatedLabels;
    flash?: { success?: string };
    errors: Record<string, string>;
};

const labelAttemptStorageKey = 'usps-label-attempt';

function idempotencyKeyFor(data: Record<string, unknown>): string {
    const payload = JSON.stringify(data);
    const stored = sessionStorage.getItem(labelAttemptStorageKey);

    if (stored) {
        try {
            const previous = JSON.parse(stored) as {
                key?: string;
                payload?: string;
            };

            if (previous.payload === payload && previous.key) {
                return previous.key;
            }
        } catch {
            // An invalid browser entry is replaced with a fresh attempt.
        }
    }

    const key = crypto.randomUUID();
    sessionStorage.setItem(
        labelAttemptStorageKey,
        JSON.stringify({ key, payload }),
    );

    return key;
}

function AddressFields({
    title,
    prefix,
    errors,
}: {
    title: string;
    prefix: 'from' | 'to';
    errors: Record<string, string>;
}) {
    const fields = [
        ['name', 'Full name', 'text'],
        ['street1', 'Street address', 'text'],
        ['street2', 'Apartment or suite (optional)', 'text'],
        ['city', 'City', 'text'],
        ['state', 'State', 'text'],
        ['zip', 'ZIP code', 'text'],
    ] as const;

    return (
        <fieldset className="grid gap-4">
            <legend className="mb-4 text-base font-semibold">{title}</legend>
            {fields.map(([name, label, type]) => (
                <div key={name} className="grid gap-2">
                    <Label htmlFor={`${prefix}-${name}`}>{label}</Label>
                    <Input
                        id={`${prefix}-${name}`}
                        name={`${prefix}[${name}]`}
                        type={type}
                        required={name !== 'street2'}
                        maxLength={name === 'state' ? 2 : undefined}
                        placeholder={
                            name === 'state'
                                ? 'CA'
                                : name === 'zip'
                                  ? '94105'
                                  : undefined
                        }
                    />
                    <InputError message={errors[`${prefix}.${name}`]} />
                </div>
            ))}
        </fieldset>
    );
}

export default function Dashboard({ labels }: { labels: PaginatedLabels }) {
    const { flash, errors: pageErrors } = usePage<PageProps>().props;

    return (
        <>
            <Head title="USPS labels" />
            <main className="mx-auto flex w-full max-w-6xl flex-col gap-8 p-4 pb-12 sm:p-6 lg:p-10">
                <header className="flex flex-col gap-3 border-b border-border pb-6 sm:flex-row sm:items-end sm:justify-between">
                    <div className="space-y-2">
                        <p className="text-xs font-semibold tracking-widest text-muted-foreground uppercase">
                            Shipping workspace
                        </p>
                        <h1 className="text-3xl font-semibold tracking-tight sm:text-4xl">
                            USPS labels
                        </h1>
                        <p className="max-w-2xl text-sm text-muted-foreground">
                            Create a test shipment and print its label. The
                            lowest-priced available USPS service is selected
                            automatically.
                        </p>
                    </div>
                    <span className="inline-flex w-fit items-center gap-2 rounded-full border border-border bg-muted px-3 py-1.5 text-xs font-medium text-muted-foreground">
                        <span className="size-2 rounded-full bg-amber-500" />{' '}
                        Test labels only
                    </span>
                </header>

                {flash?.success && (
                    <div
                        role="status"
                        className="rounded-lg border border-emerald-300 bg-emerald-50 px-4 py-3 text-sm text-emerald-900 dark:border-emerald-900 dark:bg-emerald-950 dark:text-emerald-200"
                    >
                        {flash.success}
                    </div>
                )}
                {pageErrors.shipping_label && (
                    <div
                        role="alert"
                        className="rounded-lg border border-destructive/30 bg-destructive/5 px-4 py-3 text-sm text-destructive"
                    >
                        {pageErrors.shipping_label}
                    </div>
                )}

                <div className="grid items-start gap-8 xl:grid-cols-[minmax(0,1.45fr)_minmax(320px,1fr)]">
                    <section
                        className="rounded-xl border border-border bg-card p-5 shadow-sm sm:p-7"
                        aria-labelledby="create-heading"
                    >
                        <div className="mb-6 flex items-start gap-3">
                            <div className="rounded-lg bg-primary/10 p-2 text-primary">
                                <Truck className="size-5" />
                            </div>
                            <div>
                                <h2
                                    id="create-heading"
                                    className="text-lg font-semibold"
                                >
                                    Create a label
                                </h2>
                                <p className="text-sm text-muted-foreground">
                                    US addresses only. Weight in ounces;
                                    dimensions in inches.
                                </p>
                            </div>
                        </div>
                        <Form
                            {...store.form()}
                            transform={(data) => ({
                                ...data,
                                idempotency_key: idempotencyKeyFor(data),
                            })}
                            onSuccess={() => {
                                sessionStorage.removeItem(
                                    labelAttemptStorageKey,
                                );
                            }}
                            resetOnSuccess
                            className="space-y-7"
                        >
                            {({ errors, processing }) => (
                                <>
                                    <div className="grid gap-7 border-b border-border pb-7 md:grid-cols-2">
                                        <AddressFields
                                            title="From"
                                            prefix="from"
                                            errors={errors}
                                        />
                                        <AddressFields
                                            title="Destination"
                                            prefix="to"
                                            errors={errors}
                                        />
                                    </div>
                                    <fieldset>
                                        <legend className="mb-4 text-base font-semibold">
                                            Package
                                        </legend>
                                        <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                                            {(
                                                [
                                                    ['weight', 'Weight', 'oz'],
                                                    ['length', 'Length', 'in'],
                                                    ['width', 'Width', 'in'],
                                                    ['height', 'Height', 'in'],
                                                ] as const
                                            ).map(([name, title, unit]) => (
                                                <div
                                                    key={name}
                                                    className="grid gap-2"
                                                >
                                                    <Label
                                                        htmlFor={`parcel-${name}`}
                                                    >
                                                        {title}{' '}
                                                        <span className="font-normal text-muted-foreground">
                                                            ({unit})
                                                        </span>
                                                    </Label>
                                                    <Input
                                                        id={`parcel-${name}`}
                                                        name={`parcel[${name}]`}
                                                        type="number"
                                                        min="0.01"
                                                        step="any"
                                                        required
                                                    />
                                                    <InputError
                                                        message={
                                                            errors[
                                                                `parcel.${name}`
                                                            ]
                                                        }
                                                    />
                                                </div>
                                            ))}
                                        </div>
                                    </fieldset>
                                    {errors.shipping_label && (
                                        <p
                                            role="alert"
                                            className="text-sm text-destructive"
                                        >
                                            {errors.shipping_label}
                                        </p>
                                    )}
                                    <div className="flex flex-col gap-3 border-t border-border pt-6 sm:flex-row sm:items-center sm:justify-between">
                                        <p className="max-w-sm text-xs leading-relaxed text-muted-foreground">
                                            This creates a void test label. No
                                            real postage is charged.
                                        </p>
                                        <Button
                                            type="submit"
                                            size="lg"
                                            disabled={processing}
                                            className="sm:min-w-44"
                                        >
                                            {processing
                                                ? 'Creating label…'
                                                : 'Generate test label'}
                                            {!processing && (
                                                <ArrowUpRight className="size-4" />
                                            )}
                                        </Button>
                                    </div>
                                </>
                            )}
                        </Form>
                    </section>

                    <section
                        className="rounded-xl border border-border bg-card p-5 shadow-sm sm:p-7"
                        aria-labelledby="history-heading"
                    >
                        <div className="mb-6 flex items-start gap-3">
                            <div className="rounded-lg bg-primary/10 p-2 text-primary">
                                <PackageCheck className="size-5" />
                            </div>
                            <div>
                                <h2
                                    id="history-heading"
                                    className="text-lg font-semibold"
                                >
                                    Your labels
                                </h2>
                                <p className="text-sm text-muted-foreground">
                                    Saved privately for later printing.
                                </p>
                            </div>
                        </div>
                        {labels.data.length === 0 ? (
                            <div className="rounded-lg border border-dashed border-border px-5 py-10 text-center">
                                <PackageCheck className="mx-auto mb-3 size-7 text-muted-foreground" />
                                <p className="font-medium">No labels yet</p>
                                <p className="mt-1 text-sm text-muted-foreground">
                                    Your first test label will appear here.
                                </p>
                            </div>
                        ) : (
                            <ol className="space-y-3">
                                {labels.data.map((label) => (
                                    <li
                                        key={label.id}
                                        className="rounded-lg border border-border p-4"
                                    >
                                        <div className="flex items-start justify-between gap-3">
                                            <div className="min-w-0">
                                                <p className="truncate font-semibold">
                                                    {label.recipient}
                                                </p>
                                                <p className="mt-1 text-xs text-muted-foreground">
                                                    {new Date(
                                                        label.createdAt,
                                                    ).toLocaleString('en-US', {
                                                        dateStyle: 'medium',
                                                        timeStyle: 'short',
                                                    })}
                                                </p>
                                            </div>
                                            <span className="shrink-0 rounded-md bg-muted px-2 py-1 text-xs font-medium">
                                                {label.status === 'ready'
                                                    ? 'Ready'
                                                    : 'PDF pending'}
                                            </span>
                                        </div>
                                        <div className="mt-4 flex items-center justify-between gap-3 border-t border-border pt-3 text-sm">
                                            <span className="text-muted-foreground">
                                                {label.service}
                                            </span>
                                            <strong>
                                                {new Intl.NumberFormat(
                                                    'en-US',
                                                    {
                                                        style: 'currency',
                                                        currency:
                                                            label.currency,
                                                    },
                                                ).format(Number(label.amount))}
                                            </strong>
                                        </div>
                                        {label.trackingCode && (
                                            <p className="mt-2 text-xs break-all text-muted-foreground">
                                                Tracking: {label.trackingCode}
                                            </p>
                                        )}
                                        {label.status === 'purchased' && (
                                            <p className="mt-2 text-xs text-muted-foreground">
                                                The PDF download can be retried
                                                below.
                                            </p>
                                        )}
                                        <a
                                            href={pdf.url(label.id)}
                                            target="_blank"
                                            rel="noopener noreferrer"
                                            className="mt-4 inline-flex items-center gap-2 text-sm font-medium text-primary underline-offset-4 hover:underline"
                                        >
                                            <Printer className="size-4" />{' '}
                                            {label.status === 'ready'
                                                ? 'Open PDF'
                                                : 'Retry PDF download'}
                                        </a>
                                    </li>
                                ))}
                            </ol>
                        )}
                        {labels.last_page > 1 && (
                            <nav
                                aria-label="Label history pages"
                                className="mt-6 flex items-center justify-between gap-3 border-t border-border pt-4 text-sm"
                            >
                                {labels.prev_page_url ? (
                                    <Link
                                        href={labels.prev_page_url}
                                        preserveScroll
                                        preserveState
                                        className="font-medium text-primary hover:underline"
                                    >
                                        Previous
                                    </Link>
                                ) : (
                                    <span />
                                )}
                                <span className="text-muted-foreground">
                                    Page {labels.current_page} of{' '}
                                    {labels.last_page}
                                </span>
                                {labels.next_page_url ? (
                                    <Link
                                        href={labels.next_page_url}
                                        preserveScroll
                                        preserveState
                                        className="font-medium text-primary hover:underline"
                                    >
                                        Next
                                    </Link>
                                ) : (
                                    <span />
                                )}
                            </nav>
                        )}
                    </section>
                </div>
            </main>
        </>
    );
}

Dashboard.layout = {
    breadcrumbs: [{ title: 'USPS labels', href: dashboard() }],
};
