import { Head, Link, router, useForm } from '@inertiajs/react';
import {
    Archive,
    ArrowLeft,
    Check,
    CircleAlert,
    Landmark,
    Pencil,
    Plus,
    RefreshCw,
    Trash2,
    Users,
    X,
} from 'lucide-react';
import { useState } from 'react';
import InputError from '@/components/input-error';
import { Select, Textarea } from '@/components/finance/form-controls';
import { StatCard } from '@/components/finance/stat-card';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { formatMoney, today } from '@/lib/format';
import { cn } from '@/lib/utils';
import { all, archive, index, update } from '@/routes/assets';
import {
    destroy as destroyAssignment,
    store as storeAssignment,
} from '@/routes/assets/assignments';
import {
    destroy as destroyOwnership,
    store as storeOwnership,
} from '@/routes/assets/ownerships';
import {
    approve,
    reject,
    store as storeValuation,
} from '@/routes/assets/valuations';

type AssetRow = {
    id: number;
    name: string;
    category: string;
    category_label: string;
    subtype: string | null;
    subtype_label: string | null;
    scope: string;
    scope_label: string;
    status: string;
    status_label: string;
    location: string | null;
    currency_code: string;
    valuation_currency: string;
    purchase_year: number | null;
    acquisition_date: string | null;
    purchase_price_minor: number;
    acquisition_costs_minor: number;
    total_cost_minor: number;
    base_cost_minor: number;
    value_minor: number | null;
    base_value_minor: number;
    valuation_date: string | null;
    valuation_method_label: string | null;
    valuation_source: string | null;
    is_stale: boolean;
    owners_label: string;
    archived_at: string | null;
};

type Valuation = {
    id: number;
    value_minor: number;
    currency_code: string;
    effective_date: string;
    method_label: string;
    source: string | null;
    confidence: string | null;
    status: string;
    notes: string | null;
    submitted_by: string | null;
    reviewed_by: string | null;
    reviewed_at: string | null;
    is_current: boolean;
};

type Ownership = {
    id: number;
    owner_type: string;
    owner: string;
    percentage: number;
    basis: string;
    effective_from: string;
    effective_to: string | null;
    is_active: boolean;
};

type Assignment = {
    id: number;
    role: string;
    assignee: string;
    effective_from: string;
    effective_to: string | null;
    notes: string | null;
    is_active: boolean;
};

type Activity = {
    id: number;
    action: string;
    actor: string;
    at: string | null;
    changes: Record<string, unknown> | null;
};

type Option = { value: string; label: string };
type Member = { value: number; label: string };
type Category = {
    value: string;
    label: string;
    subtypes: Option[];
    valuation_methods: string[];
};

const tabs = ['overview', 'valuations', 'ownership', 'usage', 'activity'] as const;
type Tab = (typeof tabs)[number];

const tabLabels: Record<Tab, string> = {
    overview: 'Overview',
    valuations: 'Valuation history',
    ownership: 'Ownership',
    usage: 'Usage & assignments',
    activity: 'Activity & audit',
};

export default function AssetsShow({
    asset,
    details,
    valuations,
    ownerships,
    assignments,
    activity,
    members,
    valuationsConfig,
    ownershipSummary,
    categories,
    scopes,
    statuses,
    currencies,
    isAdmin,
    baseCurrency,
}: {
    asset: AssetRow;
    details: {
        description: string | null;
        seller: string | null;
        notes: string | null;
        purchase_year: number | null;
        acquisition_date: string | null;
        created_by: string | null;
        created_at: string | null;
    };
    valuations: Valuation[];
    ownerships: Ownership[];
    assignments: Assignment[];
    activity: Activity[];
    members: Member[];
    valuationsConfig: { methods: Option[] };
    ownershipSummary: { allocated: number };
    categories: Category[];
    scopes: Option[];
    statuses: Option[];
    currencies: string[];
    isAdmin: boolean;
    baseCurrency: string;
}) {
    const [tab, setTab] = useState<Tab>('overview');
    const [editing, setEditing] = useState(false);

    return (
        <>
            <Head title={asset.name} />

            <div className="flex flex-1 flex-col gap-6 p-4 md:p-6">
                <div className="flex flex-col justify-between gap-4 sm:flex-row sm:items-start">
                    <div>
                        <Button
                            variant="ghost"
                            size="sm"
                            asChild
                            className="-ml-2 mb-2"
                        >
                            <Link href={all()}>
                                <ArrowLeft className="size-4" />
                                Asset register
                            </Link>
                        </Button>
                        <h1 className="text-2xl font-semibold tracking-tight">
                            {asset.name}
                        </h1>
                        <p className="mt-1 flex flex-wrap items-center gap-2 text-sm text-muted-foreground">
                            <Badge variant="outline">
                                {asset.category_label}
                            </Badge>
                            <Badge variant="secondary">
                                {asset.scope_label}
                            </Badge>
                            <Badge variant="outline">{asset.status_label}</Badge>
                            {asset.archived_at && (
                                <Badge variant="outline">
                                    Archived {asset.archived_at}
                                </Badge>
                            )}
                        </p>
                    </div>

                    {isAdmin && !asset.archived_at && (
                        <div className="flex gap-2">
                            <Button
                                variant="outline"
                                onClick={() => setEditing(true)}
                            >
                                <Pencil className="size-4" />
                                Edit details
                            </Button>
                            <Button
                                variant="outline"
                                onClick={() => {
                                    if (
                                        window.confirm(
                                            `Archive ${asset.name}? History is preserved.`,
                                        )
                                    ) {
                                        router.post(
                                            archive({ asset: asset.id }).url,
                                        );
                                    }
                                }}
                            >
                                <Archive className="size-4" />
                                Archive
                            </Button>
                        </div>
                    )}
                </div>

                <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                    <StatCard
                        label="Latest approved value"
                        value={
                            asset.value_minor === null
                                ? 'Not valued'
                                : formatMoney(asset.base_value_minor, baseCurrency)
                        }
                        hint={asset.valuation_date ?? 'Add a valuation to track value'}
                        icon={Landmark}
                        tone={asset.value_minor === null ? 'warning' : 'accent'}
                    />
                    <StatCard
                        label="Acquisition cost"
                        value={formatMoney(asset.base_cost_minor, baseCurrency)}
                        hint="Purchase price + acquisition costs"
                    />
                    <StatCard
                        label="Ownership allocated"
                        value={`${ownershipSummary.allocated}%`}
                        hint={asset.owners_label}
                        icon={Users}
                        tone={
                            ownershipSummary.allocated > 100
                                ? 'negative'
                                : ownershipSummary.allocated < 100
                                  ? 'warning'
                                  : 'positive'
                        }
                    />
                    <StatCard
                        label="Valuations on file"
                        value={String(valuations.length)}
                        hint={`${valuations.filter((valuation) => valuation.status === 'pending').length} pending review`}
                        icon={RefreshCw}
                        tone={asset.is_stale ? 'warning' : 'default'}
                    />
                </div>

                {asset.is_stale && (
                    <div className="flex items-center gap-2 rounded-lg border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-800 dark:border-amber-900 dark:bg-amber-950/40 dark:text-amber-200">
                        <CircleAlert className="size-4" />
                        The latest approved valuation is more than a year old.
                        Reports will mark it as stale.
                    </div>
                )}

                <div className="flex flex-wrap gap-1 border-b">
                    {tabs.map((item) => (
                        <button
                            key={item}
                            type="button"
                            onClick={() => setTab(item)}
                            className={cn(
                                '-mb-px border-b-2 px-3 py-2 text-sm font-medium transition-colors',
                                tab === item
                                    ? 'border-primary text-foreground'
                                    : 'border-transparent text-muted-foreground hover:text-foreground',
                            )}
                        >
                            {tabLabels[item]}
                        </button>
                    ))}
                </div>

                {tab === 'overview' && (
                    <OverviewTab asset={asset} details={details} />
                )}

                {tab === 'valuations' && (
                    <ValuationsTab
                        asset={asset}
                        valuations={valuations}
                        methods={valuationsConfig.methods}
                        isAdmin={isAdmin}
                    />
                )}

                {tab === 'ownership' && (
                    <OwnershipTab
                        asset={asset}
                        ownerships={ownerships}
                        members={members}
                    />
                )}

                {tab === 'usage' && (
                    <UsageTab
                        asset={asset}
                        assignments={assignments}
                        members={members}
                    />
                )}

                {tab === 'activity' && <ActivityTab activity={activity} />}
            </div>

            <EditAssetDialog
                asset={asset}
                details={details}
                open={editing}
                onOpenChange={setEditing}
                categories={categories}
                scopes={scopes}
                statuses={statuses}
                currencies={currencies}
            />
        </>
    );
}

function OverviewTab({
    asset,
    details,
}: {
    asset: AssetRow;
    details: {
        description: string | null;
        seller: string | null;
        notes: string | null;
        purchase_year: number | null;
        acquisition_date: string | null;
        created_by: string | null;
        created_at: string | null;
    };
}) {
    const rows: { label: string; value: string | null }[] = [
        { label: 'Category', value: asset.category_label },
        { label: 'Subtype', value: asset.subtype_label },
        { label: 'Portfolio', value: asset.scope_label },
        { label: 'Location', value: asset.location },
        { label: 'Owner(s)', value: asset.owners_label },
        {
            label: 'Acquisition date',
            value: details.acquisition_date ?? null,
        },
        {
            label: 'Purchase year',
            value: details.purchase_year
                ? String(details.purchase_year)
                : (asset.purchase_year ? String(asset.purchase_year) : null),
        },
        { label: 'Seller / provider', value: details.seller },
        {
            label: 'Purchase price',
            value: formatMoney(
                asset.purchase_price_minor,
                asset.currency_code,
            ),
        },
        {
            label: 'Acquisition costs',
            value: formatMoney(
                asset.acquisition_costs_minor,
                asset.currency_code,
            ),
        },
        {
            label: 'Latest valuation',
            value: asset.valuation_date
                ? `${formatMoney(asset.value_minor ?? 0, asset.valuation_currency)} · ${asset.valuation_date}`
                : 'Not valued',
        },
        { label: 'Valuation method', value: asset.valuation_method_label },
        { label: 'Valuation source', value: asset.valuation_source },
        { label: 'Recorded by', value: details.created_by },
        { label: 'Added on', value: details.created_at },
    ];

    return (
        <div className="grid gap-6 xl:grid-cols-3">
            <div className="rounded-xl border bg-card p-5 shadow-sm xl:col-span-2">
                <h2 className="font-semibold">Asset details</h2>
                <dl className="mt-4 grid gap-x-6 gap-y-3 sm:grid-cols-2">
                    {rows.map((row) => (
                        <div key={row.label}>
                            <dt className="text-xs text-muted-foreground">
                                {row.label}
                            </dt>
                            <dd className="text-sm font-medium">
                                {row.value ?? '—'}
                            </dd>
                        </div>
                    ))}
                </dl>
            </div>

            <div className="space-y-4">
                <div className="rounded-xl border bg-card p-5 shadow-sm">
                    <h2 className="font-semibold">Description</h2>
                    <p className="mt-2 text-sm text-muted-foreground">
                        {details.description ?? 'No description added.'}
                    </p>
                </div>
                <div className="rounded-xl border bg-card p-5 shadow-sm">
                    <h2 className="font-semibold">Notes</h2>
                    <p className="mt-2 text-sm text-muted-foreground">
                        {details.notes ?? 'No notes added.'}
                    </p>
                </div>
            </div>
        </div>
    );
}

function ValuationsTab({
    asset,
    valuations,
    methods,
    isAdmin,
}: {
    asset: AssetRow;
    valuations: Valuation[];
    methods: Option[];
    isAdmin: boolean;
}) {
    const form = useForm({
        value: '',
        effective_date: today(),
        method: methods[0]?.value ?? 'manual_market_estimate',
        source: '',
        confidence: '',
        notes: '',
    });

    const submit = (event: React.FormEvent) => {
        event.preventDefault();
        form.post(storeValuation({ asset: asset.id }).url, {
            preserveScroll: true,
            onSuccess: () => form.reset('value', 'source', 'notes'),
        });
    };

    return (
        <div className="grid gap-6 xl:grid-cols-3">
            <div className="rounded-xl border bg-card shadow-sm xl:col-span-2">
                <div className="border-b px-5 py-4">
                    <h2 className="font-semibold">Valuation history</h2>
                    <p className="text-sm text-muted-foreground">
                        Append-only. Only approved records affect net worth.
                    </p>
                </div>

                {valuations.length === 0 ? (
                    <p className="px-5 py-8 text-sm text-muted-foreground">
                        No valuations yet.
                    </p>
                ) : (
                    <div className="divide-y">
                        {valuations.map((valuation) => (
                            <div
                                key={valuation.id}
                                className="flex flex-col gap-2 px-5 py-4 sm:flex-row sm:items-start sm:justify-between"
                            >
                                <div>
                                    <div className="flex flex-wrap items-center gap-2">
                                        <p className="font-medium tabular-nums">
                                            {formatMoney(
                                                valuation.value_minor,
                                                valuation.currency_code,
                                            )}
                                        </p>
                                        <StatusBadge status={valuation.status} />
                                        {valuation.is_current && (
                                            <Badge variant="secondary">
                                                Current
                                            </Badge>
                                        )}
                                    </div>
                                    <p className="text-xs text-muted-foreground">
                                        {valuation.effective_date} ·{' '}
                                        {valuation.method_label}
                                        {valuation.source
                                            ? ` · ${valuation.source}`
                                            : ''}
                                        {valuation.confidence
                                            ? ` · ${valuation.confidence} confidence`
                                            : ''}
                                    </p>
                                    <p className="mt-1 text-xs text-muted-foreground">
                                        Submitted by{' '}
                                        {valuation.submitted_by ?? '—'}
                                        {valuation.reviewed_by
                                            ? ` · reviewed by ${valuation.reviewed_by}`
                                            : ''}
                                    </p>
                                    {valuation.notes && (
                                        <p className="mt-1 text-sm">
                                            {valuation.notes}
                                        </p>
                                    )}
                                </div>

                                {isAdmin &&
                                    valuation.status === 'pending' && (
                                        <div className="flex gap-1">
                                            <Button
                                                size="sm"
                                                variant="outline"
                                                onClick={() =>
                                                    router.post(
                                                        approve({
                                                            asset: asset.id,
                                                            valuation:
                                                                valuation.id,
                                                        }).url,
                                                        {},
                                                        {
                                                            preserveScroll: true,
                                                        },
                                                    )
                                                }
                                            >
                                                <Check className="size-4" />
                                                Approve
                                            </Button>
                                            <Button
                                                size="sm"
                                                variant="ghost"
                                                onClick={() =>
                                                    router.post(
                                                        reject({
                                                            asset: asset.id,
                                                            valuation:
                                                                valuation.id,
                                                        }).url,
                                                        {},
                                                        {
                                                            preserveScroll: true,
                                                        },
                                                    )
                                                }
                                            >
                                                <X className="size-4" />
                                                Reject
                                            </Button>
                                        </div>
                                    )}
                            </div>
                        ))}
                    </div>
                )}
            </div>

            <div className="rounded-xl border bg-card p-5 shadow-sm">
                <h2 className="font-semibold">Add valuation</h2>
                <p className="mt-1 text-sm text-muted-foreground">
                    {isAdmin
                        ? 'Saved directly as approved.'
                        : 'Submitted for administrator review.'}
                </p>

                <form onSubmit={submit} className="mt-4 space-y-4">
                    <div className="grid gap-2">
                        <Label htmlFor="valuation-value">
                            Value ({asset.currency_code})
                        </Label>
                        <Input
                            id="valuation-value"
                            inputMode="decimal"
                            value={form.data.value}
                            onChange={(event) =>
                                form.setData('value', event.target.value)
                            }
                        />
                        <InputError message={form.errors.value} />
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="valuation-date">Effective date</Label>
                        <Input
                            id="valuation-date"
                            type="date"
                            value={form.data.effective_date}
                            onChange={(event) =>
                                form.setData(
                                    'effective_date',
                                    event.target.value,
                                )
                            }
                        />
                        <InputError message={form.errors.effective_date} />
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="valuation-method">Method</Label>
                        <Select
                            id="valuation-method"
                            value={form.data.method}
                            onChange={(event) =>
                                form.setData('method', event.target.value)
                            }
                        >
                            {methods.map((method) => (
                                <option key={method.value} value={method.value}>
                                    {method.label}
                                </option>
                            ))}
                        </Select>
                        <InputError message={form.errors.method} />
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="valuation-source">
                            Source (optional)
                        </Label>
                        <Input
                            id="valuation-source"
                            value={form.data.source}
                            onChange={(event) =>
                                form.setData('source', event.target.value)
                            }
                            placeholder="Appraiser, listing or provider"
                        />
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="valuation-confidence">
                            Confidence (optional)
                        </Label>
                        <Select
                            id="valuation-confidence"
                            value={form.data.confidence}
                            onChange={(event) =>
                                form.setData('confidence', event.target.value)
                            }
                        >
                            <option value="">Not specified</option>
                            <option value="low">Low</option>
                            <option value="medium">Medium</option>
                            <option value="high">High</option>
                        </Select>
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="valuation-notes">
                            Notes (optional)
                        </Label>
                        <Textarea
                            id="valuation-notes"
                            value={form.data.notes}
                            onChange={(event) =>
                                form.setData('notes', event.target.value)
                            }
                            placeholder="Assumptions, evidence or reason for change."
                        />
                    </div>
                    <Button
                        type="submit"
                        className="w-full"
                        disabled={form.processing}
                    >
                        <Plus className="size-4" />
                        Save valuation
                    </Button>
                </form>
            </div>
        </div>
    );
}

function OwnershipTab({
    asset,
    ownerships,
    members,
}: {
    asset: AssetRow;
    ownerships: Ownership[];
    members: Member[];
}) {
    const form = useForm({
        owner_type: 'member',
        user_id: '',
        owner_label: '',
        percentage: '',
        basis: 'legal',
        effective_from: today(),
        effective_to: '',
    });

    const submit = (event: React.FormEvent) => {
        event.preventDefault();
        form.post(storeOwnership({ asset: asset.id }).url, {
            preserveScroll: true,
            onSuccess: () => form.reset('user_id', 'owner_label', 'percentage'),
        });
    };

    return (
        <div className="grid gap-6 xl:grid-cols-3">
            <div className="rounded-xl border bg-card shadow-sm xl:col-span-2">
                <div className="border-b px-5 py-4">
                    <h2 className="font-semibold">Ownership history</h2>
                    <p className="text-sm text-muted-foreground">
                        Effective-dated shares. Ownership is separate from who
                        uses the asset.
                    </p>
                </div>

                {ownerships.length === 0 ? (
                    <p className="px-5 py-8 text-sm text-muted-foreground">
                        No ownership records yet.
                    </p>
                ) : (
                    <div className="divide-y">
                        {ownerships.map((ownership) => (
                            <div
                                key={ownership.id}
                                className="flex items-center justify-between gap-3 px-5 py-3"
                            >
                                <div>
                                    <p className="font-medium">
                                        {ownership.owner}{' '}
                                        <span className="text-muted-foreground">
                                            · {ownership.percentage}%
                                        </span>
                                    </p>
                                    <p className="text-xs text-muted-foreground">
                                        {ownership.basis} · from{' '}
                                        {ownership.effective_from}
                                        {ownership.effective_to
                                            ? ` to ${ownership.effective_to}`
                                            : ' · active'}
                                    </p>
                                </div>
                                <Button
                                    variant="ghost"
                                    size="icon"
                                    className="text-rose-600 hover:text-rose-700"
                                    onClick={() => {
                                        if (
                                            window.confirm(
                                                `Remove ${ownership.owner}'s ownership share?`,
                                            )
                                        ) {
                                            router.delete(
                                                destroyOwnership({
                                                    asset: asset.id,
                                                    ownership: ownership.id,
                                                }).url,
                                                { preserveScroll: true },
                                            );
                                        }
                                    }}
                                    aria-label="Remove ownership"
                                >
                                    <Trash2 className="size-4" />
                                </Button>
                            </div>
                        ))}
                    </div>
                )}
            </div>

            <div className="rounded-xl border bg-card p-5 shadow-sm">
                <h2 className="font-semibold">Add owner</h2>
                <form onSubmit={submit} className="mt-4 space-y-4">
                    <div className="grid gap-2">
                        <Label htmlFor="owner-type">Owner type</Label>
                        <Select
                            id="owner-type"
                            value={form.data.owner_type}
                            onChange={(event) =>
                                form.setData('owner_type', event.target.value)
                            }
                        >
                            <option value="member">Family member</option>
                            <option value="business">Business / legal entity</option>
                            <option value="other">Other owner</option>
                        </Select>
                        <InputError message={form.errors.owner_type} />
                    </div>

                    {form.data.owner_type === 'member' ? (
                        <div className="grid gap-2">
                            <Label htmlFor="owner-member">Member</Label>
                            <Select
                                id="owner-member"
                                value={form.data.user_id}
                                onChange={(event) =>
                                    form.setData('user_id', event.target.value)
                                }
                            >
                                <option value="">Select a member</option>
                                {members.map((member) => (
                                    <option
                                        key={member.value}
                                        value={member.value}
                                    >
                                        {member.label}
                                    </option>
                                ))}
                            </Select>
                            <InputError message={form.errors.user_id} />
                        </div>
                    ) : (
                        <div className="grid gap-2">
                            <Label htmlFor="owner-label">Owner name</Label>
                            <Input
                                id="owner-label"
                                value={form.data.owner_label}
                                onChange={(event) =>
                                    form.setData(
                                        'owner_label',
                                        event.target.value,
                                    )
                                }
                            />
                            <InputError message={form.errors.owner_label} />
                        </div>
                    )}

                    <div className="grid grid-cols-2 gap-3">
                        <div className="grid gap-2">
                            <Label htmlFor="owner-percentage">Share %</Label>
                            <Input
                                id="owner-percentage"
                                inputMode="decimal"
                                value={form.data.percentage}
                                onChange={(event) =>
                                    form.setData(
                                        'percentage',
                                        event.target.value,
                                    )
                                }
                            />
                            <InputError message={form.errors.percentage} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="owner-basis">Basis</Label>
                            <Select
                                id="owner-basis"
                                value={form.data.basis}
                                onChange={(event) =>
                                    form.setData('basis', event.target.value)
                                }
                            >
                                <option value="legal">Legal</option>
                                <option value="beneficial">Beneficial</option>
                                <option value="declared">Declared</option>
                                <option value="other">Other</option>
                            </Select>
                        </div>
                    </div>

                    <div className="grid grid-cols-2 gap-3">
                        <div className="grid gap-2">
                            <Label htmlFor="owner-from">From</Label>
                            <Input
                                id="owner-from"
                                type="date"
                                value={form.data.effective_from}
                                onChange={(event) =>
                                    form.setData(
                                        'effective_from',
                                        event.target.value,
                                    )
                                }
                            />
                            <InputError message={form.errors.effective_from} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="owner-to">To (optional)</Label>
                            <Input
                                id="owner-to"
                                type="date"
                                value={form.data.effective_to}
                                onChange={(event) =>
                                    form.setData(
                                        'effective_to',
                                        event.target.value,
                                    )
                                }
                            />
                        </div>
                    </div>

                    <Button
                        type="submit"
                        className="w-full"
                        disabled={form.processing}
                    >
                        <Plus className="size-4" />
                        Add ownership share
                    </Button>
                </form>
            </div>
        </div>
    );
}

function UsageTab({
    asset,
    assignments,
    members,
}: {
    asset: AssetRow;
    assignments: Assignment[];
    members: Member[];
}) {
    const form = useForm({
        role: 'user',
        user_id: '',
        assignee_name: '',
        effective_from: today(),
        effective_to: '',
        notes: '',
    });

    const submit = (event: React.FormEvent) => {
        event.preventDefault();
        form.post(storeAssignment({ asset: asset.id }).url, {
            preserveScroll: true,
            onSuccess: () =>
                form.reset('user_id', 'assignee_name', 'notes'),
        });
    };

    return (
        <div className="grid gap-6 xl:grid-cols-3">
            <div className="rounded-xl border bg-card shadow-sm xl:col-span-2">
                <div className="border-b px-5 py-4">
                    <h2 className="font-semibold">Assignments</h2>
                    <p className="text-sm text-muted-foreground">
                        Driver, user, custodian or tenant history.
                    </p>
                </div>
                {assignments.length === 0 ? (
                    <p className="px-5 py-8 text-sm text-muted-foreground">
                        No assignments recorded.
                    </p>
                ) : (
                    <div className="divide-y">
                        {assignments.map((assignment) => (
                            <div
                                key={assignment.id}
                                className="flex items-center justify-between gap-3 px-5 py-3"
                            >
                                <div>
                                    <p className="font-medium">
                                        {assignment.assignee}
                                    </p>
                                    <p className="text-xs text-muted-foreground">
                                        {assignment.role} · from{' '}
                                        {assignment.effective_from}
                                        {assignment.effective_to
                                            ? ` to ${assignment.effective_to}`
                                            : ' · active'}
                                    </p>
                                    {assignment.notes && (
                                        <p className="mt-1 text-sm">
                                            {assignment.notes}
                                        </p>
                                    )}
                                </div>
                                <Button
                                    variant="ghost"
                                    size="icon"
                                    className="text-rose-600 hover:text-rose-700"
                                    onClick={() => {
                                        if (
                                            window.confirm(
                                                'Remove this assignment?',
                                            )
                                        ) {
                                            router.delete(
                                                destroyAssignment({
                                                    asset: asset.id,
                                                    assignment: assignment.id,
                                                }).url,
                                                { preserveScroll: true },
                                            );
                                        }
                                    }}
                                    aria-label="Remove assignment"
                                >
                                    <Trash2 className="size-4" />
                                </Button>
                            </div>
                        ))}
                    </div>
                )}
            </div>

            <div className="rounded-xl border bg-card p-5 shadow-sm">
                <h2 className="font-semibold">Add assignment</h2>
                <form onSubmit={submit} className="mt-4 space-y-4">
                    <div className="grid gap-2">
                        <Label htmlFor="assignment-role">Role</Label>
                        <Select
                            id="assignment-role"
                            value={form.data.role}
                            onChange={(event) =>
                                form.setData('role', event.target.value)
                            }
                        >
                            <option value="user">Primary user</option>
                            <option value="driver">Driver / operator</option>
                            <option value="custodian">Custodian</option>
                            <option value="tenant">Tenant / occupant</option>
                        </Select>
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="assignment-member">
                            Member (optional)
                        </Label>
                        <Select
                            id="assignment-member"
                            value={form.data.user_id}
                            onChange={(event) =>
                                form.setData('user_id', event.target.value)
                            }
                        >
                            <option value="">External person</option>
                            {members.map((member) => (
                                <option
                                    key={member.value}
                                    value={member.value}
                                >
                                    {member.label}
                                </option>
                            ))}
                        </Select>
                    </div>
                    {!form.data.user_id && (
                        <div className="grid gap-2">
                            <Label htmlFor="assignment-name">
                                External name
                            </Label>
                            <Input
                                id="assignment-name"
                                value={form.data.assignee_name}
                                onChange={(event) =>
                                    form.setData(
                                        'assignee_name',
                                        event.target.value,
                                    )
                                }
                            />
                            <InputError
                                message={form.errors.assignee_name}
                            />
                        </div>
                    )}
                    <div className="grid grid-cols-2 gap-3">
                        <div className="grid gap-2">
                            <Label htmlFor="assignment-from">From</Label>
                            <Input
                                id="assignment-from"
                                type="date"
                                value={form.data.effective_from}
                                onChange={(event) =>
                                    form.setData(
                                        'effective_from',
                                        event.target.value,
                                    )
                                }
                            />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="assignment-to">To (optional)</Label>
                            <Input
                                id="assignment-to"
                                type="date"
                                value={form.data.effective_to}
                                onChange={(event) =>
                                    form.setData(
                                        'effective_to',
                                        event.target.value,
                                    )
                                }
                            />
                        </div>
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="assignment-notes">Notes</Label>
                        <Textarea
                            id="assignment-notes"
                            value={form.data.notes}
                            onChange={(event) =>
                                form.setData('notes', event.target.value)
                            }
                        />
                    </div>
                    <Button
                        type="submit"
                        className="w-full"
                        disabled={form.processing}
                    >
                        <Plus className="size-4" />
                        Add assignment
                    </Button>
                </form>
            </div>
        </div>
    );
}

function ActivityTab({ activity }: { activity: Activity[] }) {
    return (
        <div className="rounded-xl border bg-card shadow-sm">
            <div className="border-b px-5 py-4">
                <h2 className="font-semibold">Activity & audit</h2>
                <p className="text-sm text-muted-foreground">
                    Append-only record of asset changes and approvals.
                </p>
            </div>
            {activity.length === 0 ? (
                <p className="px-5 py-8 text-sm text-muted-foreground">
                    No activity recorded yet.
                </p>
            ) : (
                <div className="divide-y">
                    {activity.map((entry) => (
                        <div key={entry.id} className="px-5 py-3 text-sm">
                            <div className="flex flex-wrap items-center justify-between gap-2">
                                <p className="font-medium">{entry.action}</p>
                                <p className="text-xs text-muted-foreground">
                                    {entry.at}
                                </p>
                            </div>
                            <p className="text-xs text-muted-foreground">
                                {entry.actor}
                            </p>
                        </div>
                    ))}
                </div>
            )}
        </div>
    );
}

function EditAssetDialog({
    asset,
    details,
    open,
    onOpenChange,
    categories,
    scopes,
    statuses,
    currencies,
}: {
    asset: AssetRow;
    details: {
        description: string | null;
        seller: string | null;
        notes: string | null;
        purchase_year: number | null;
        acquisition_date: string | null;
    };
    open: boolean;
    onOpenChange: (open: boolean) => void;
    categories: Category[];
    scopes: Option[];
    statuses: Option[];
    currencies: string[];
}) {
    const form = useForm({
        name: asset.name,
        category: asset.category,
        subtype: asset.subtype ?? '',
        scope: asset.scope,
        status: asset.status,
        description: details.description ?? '',
        acquisition_date: details.acquisition_date ?? '',
        purchase_year: details.purchase_year
            ? String(details.purchase_year)
            : '',
        seller: details.seller ?? '',
        purchase_price: (asset.purchase_price_minor / 100).toFixed(2),
        acquisition_costs: (asset.acquisition_costs_minor / 100).toFixed(2),
        currency_code: asset.currency_code,
        location: asset.location ?? '',
        notes: details.notes ?? '',
    });

    const selectedCategory = categories.find(
        (category) => category.value === form.data.category,
    );

    const submit = (event: React.FormEvent) => {
        event.preventDefault();
        form.patch(update({ asset: asset.id }).url, {
            preserveScroll: true,
            onSuccess: () => onOpenChange(false),
        });
    };

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-2xl">
                <DialogHeader>
                    <DialogTitle>Edit asset details</DialogTitle>
                    <DialogDescription>
                        Valuation history and ownership stay separate from these
                        common fields.
                    </DialogDescription>
                </DialogHeader>

                <form onSubmit={submit} className="space-y-4">
                    <div className="grid gap-4 sm:grid-cols-2">
                        <div className="grid gap-2">
                            <Label htmlFor="edit-name">Asset name</Label>
                            <Input
                                id="edit-name"
                                value={form.data.name}
                                onChange={(event) =>
                                    form.setData('name', event.target.value)
                                }
                            />
                            <InputError message={form.errors.name} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="edit-scope">Portfolio</Label>
                            <Select
                                id="edit-scope"
                                value={form.data.scope}
                                onChange={(event) =>
                                    form.setData('scope', event.target.value)
                                }
                            >
                                {scopes.map((scope) => (
                                    <option
                                        key={scope.value}
                                        value={scope.value}
                                    >
                                        {scope.label}
                                    </option>
                                ))}
                            </Select>
                            <InputError message={form.errors.scope} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="edit-category">Category</Label>
                            <Select
                                id="edit-category"
                                value={form.data.category}
                                onChange={(event) =>
                                    form.setData((data) => ({
                                        ...data,
                                        category: event.target.value,
                                        subtype: '',
                                    }))
                                }
                            >
                                {categories.map((category) => (
                                    <option
                                        key={category.value}
                                        value={category.value}
                                    >
                                        {category.label}
                                    </option>
                                ))}
                            </Select>
                            <InputError message={form.errors.category} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="edit-subtype">Subtype</Label>
                            <Select
                                id="edit-subtype"
                                value={form.data.subtype}
                                onChange={(event) =>
                                    form.setData('subtype', event.target.value)
                                }
                            >
                                <option value="">Not specified</option>
                                {(selectedCategory?.subtypes ?? []).map(
                                    (subtype) => (
                                        <option
                                            key={subtype.value}
                                            value={subtype.value}
                                        >
                                            {subtype.label}
                                        </option>
                                    ),
                                )}
                            </Select>
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="edit-status">Status</Label>
                            <Select
                                id="edit-status"
                                value={form.data.status}
                                onChange={(event) =>
                                    form.setData('status', event.target.value)
                                }
                            >
                                {statuses.map((status) => (
                                    <option
                                        key={status.value}
                                        value={status.value}
                                    >
                                        {status.label}
                                    </option>
                                ))}
                            </Select>
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="edit-currency">Currency</Label>
                            <Select
                                id="edit-currency"
                                value={form.data.currency_code}
                                onChange={(event) =>
                                    form.setData(
                                        'currency_code',
                                        event.target.value,
                                    )
                                }
                            >
                                {currencies.map((currency) => (
                                    <option key={currency} value={currency}>
                                        {currency}
                                    </option>
                                ))}
                            </Select>
                        </div>
                    </div>

                    <div className="grid gap-4 sm:grid-cols-3">
                        <div className="grid gap-2">
                            <Label htmlFor="edit-date">Acquisition date</Label>
                            <Input
                                id="edit-date"
                                type="date"
                                value={form.data.acquisition_date}
                                onChange={(event) =>
                                    form.setData(
                                        'acquisition_date',
                                        event.target.value,
                                    )
                                }
                            />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="edit-year">Purchase year</Label>
                            <Input
                                id="edit-year"
                                inputMode="numeric"
                                value={form.data.purchase_year}
                                onChange={(event) =>
                                    form.setData(
                                        'purchase_year',
                                        event.target.value,
                                    )
                                }
                            />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="edit-seller">Seller</Label>
                            <Input
                                id="edit-seller"
                                value={form.data.seller}
                                onChange={(event) =>
                                    form.setData('seller', event.target.value)
                                }
                            />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="edit-price">Purchase price</Label>
                            <Input
                                id="edit-price"
                                inputMode="decimal"
                                value={form.data.purchase_price}
                                onChange={(event) =>
                                    form.setData(
                                        'purchase_price',
                                        event.target.value,
                                    )
                                }
                            />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="edit-costs">
                                Acquisition costs
                            </Label>
                            <Input
                                id="edit-costs"
                                inputMode="decimal"
                                value={form.data.acquisition_costs}
                                onChange={(event) =>
                                    form.setData(
                                        'acquisition_costs',
                                        event.target.value,
                                    )
                                }
                            />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="edit-location">Location</Label>
                            <Input
                                id="edit-location"
                                value={form.data.location}
                                onChange={(event) =>
                                    form.setData(
                                        'location',
                                        event.target.value,
                                    )
                                }
                            />
                        </div>
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="edit-description">Description</Label>
                        <Textarea
                            id="edit-description"
                            value={form.data.description}
                            onChange={(event) =>
                                form.setData('description', event.target.value)
                            }
                        />
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="edit-notes">Notes</Label>
                        <Textarea
                            id="edit-notes"
                            value={form.data.notes}
                            onChange={(event) =>
                                form.setData('notes', event.target.value)
                            }
                        />
                    </div>

                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => onOpenChange(false)}
                        >
                            Cancel
                        </Button>
                        <Button type="submit" disabled={form.processing}>
                            Save changes
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

function StatusBadge({ status }: { status: string }) {
    const variant: 'secondary' | 'destructive' | 'outline' =
        status === 'approved'
            ? 'secondary'
            : status === 'rejected'
              ? 'destructive'
              : 'outline';

    return <Badge variant={variant}>{status}</Badge>;
}

AssetsShow.layout = {
    breadcrumbs: [
        { title: 'Assets', href: index() },
        { title: 'All assets', href: all() },
    ],
};
