import { Head, Link } from '@inertiajs/react';
import {
    ArrowRight,
    CircleAlert,
    Landmark,
    Plus,
    ShieldCheck,
    Wallet,
} from 'lucide-react';
import { EmptyState } from '@/components/finance/empty-state';
import { ProgressBar } from '@/components/finance/progress-bar';
import { StatCard } from '@/components/finance/stat-card';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { all, create, index, show } from '@/routes/assets';
import { formatMoney } from '@/lib/format';

type AssetRow = {
    id: number;
    name: string;
    category_label: string;
    scope_label: string;
    status_label: string;
    base_value_minor: number;
    valuation_date: string | null;
    is_stale: boolean;
    pending_valuations_count: number;
    owners_label: string;
};

type Group = { label: string; count: number; value_minor: number };

type Summary = {
    value_minor: number;
    cost_minor: number;
    asset_count: number;
    valued_count: number;
    unvalued_count: number;
    stale_count: number;
    pending_count: number;
    by_category: Group[];
    by_scope: Group[];
    recent: AssetRow[];
};

export default function AssetsIndex({
    summary,
    baseCurrency,
}: {
    summary: Summary;
    baseCurrency: string;
}) {
    const attention = summary.stale_count + summary.unvalued_count;

    return (
        <>
            <Head title="Assets & Net Worth" />

            <div className="flex flex-1 flex-col gap-6 p-4 md:p-6">
                <div className="flex flex-col justify-between gap-4 sm:flex-row sm:items-end">
                    <div>
                        <h1 className="text-2xl font-semibold tracking-tight">
                            Assets & Net Worth
                        </h1>
                        <p className="mt-1 text-sm text-muted-foreground">
                            What your household owns, who owns it, and the latest
                            approved value behind each figure.
                        </p>
                    </div>

                    <div className="flex gap-2">
                        <Button variant="outline" asChild>
                            <Link href={all()}>All assets</Link>
                        </Button>
                        <Button asChild>
                            <Link href={create()}>
                                <Plus className="size-4" />
                                Add asset
                            </Link>
                        </Button>
                    </div>
                </div>

                <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                    <StatCard
                        label="Tracked asset value"
                        value={formatMoney(summary.value_minor, baseCurrency)}
                        hint={`${summary.valued_count} of ${summary.asset_count} assets valued`}
                        icon={Landmark}
                        tone="accent"
                    />
                    <StatCard
                        label="Acquisition cost basis"
                        value={formatMoney(summary.cost_minor, baseCurrency)}
                        hint="Purchase price plus capitalised acquisition costs"
                        icon={Wallet}
                    />
                    <StatCard
                        label="Assets in register"
                        value={String(summary.asset_count)}
                        hint={`${summary.by_category.length} categories`}
                        icon={ShieldCheck}
                    />
                    <StatCard
                        label="Needs attention"
                        value={String(attention + summary.pending_count)}
                        hint={`${summary.stale_count} stale · ${summary.unvalued_count} unvalued · ${summary.pending_count} pending`}
                        icon={CircleAlert}
                        tone={
                            attention + summary.pending_count > 0
                                ? 'warning'
                                : 'positive'
                        }
                    />
                </div>

                {summary.asset_count === 0 ? (
                    <EmptyState
                        icon={Landmark}
                        title="No assets in the register yet"
                        description="Start with property, a vehicle, solar, valuables or business equipment. You can add a valuation now or later."
                        action={
                            <Button asChild size="sm">
                                <Link href={create()}>Add your first asset</Link>
                            </Button>
                        }
                    />
                ) : (
                    <div className="grid gap-6 xl:grid-cols-3">
                        <div className="rounded-xl border bg-card shadow-sm xl:col-span-2">
                            <div className="flex items-center justify-between border-b px-5 py-4">
                                <div>
                                    <h2 className="font-semibold">
                                        Recently added
                                    </h2>
                                    <p className="text-sm text-muted-foreground">
                                        Current values use the latest approved
                                        valuation.
                                    </p>
                                </div>
                                <Button variant="ghost" size="sm" asChild>
                                    <Link href={all()}>
                                        View all
                                        <ArrowRight className="size-4" />
                                    </Link>
                                </Button>
                            </div>

                            <div className="divide-y">
                                {summary.recent.map((asset) => (
                                    <Link
                                        key={asset.id}
                                        href={show({ asset: asset.id })}
                                        className="flex items-center justify-between gap-4 px-5 py-4 transition-colors hover:bg-muted/30"
                                    >
                                        <div className="min-w-0">
                                            <p className="truncate font-medium">
                                                {asset.name}
                                            </p>
                                            <p className="truncate text-xs text-muted-foreground">
                                                {asset.category_label} ·{' '}
                                                {asset.scope_label} ·{' '}
                                                {asset.owners_label}
                                            </p>
                                        </div>
                                        <div className="flex shrink-0 items-center gap-3 text-right">
                                            <div>
                                                <p className="font-medium tabular-nums">
                                                    {asset.valuation_date
                                                        ? formatMoney(
                                                              asset.base_value_minor,
                                                              baseCurrency,
                                                          )
                                                        : 'Unvalued'}
                                                </p>
                                                <p className="text-xs text-muted-foreground">
                                                    {asset.valuation_date ??
                                                        'No approved value'}
                                                </p>
                                            </div>
                                            {asset.is_stale && (
                                                <Badge variant="outline">
                                                    Stale
                                                </Badge>
                                            )}
                                        </div>
                                    </Link>
                                ))}
                            </div>
                        </div>

                        <div className="space-y-6">
                            <div className="rounded-xl border bg-card p-5 shadow-sm">
                                <h2 className="font-semibold">
                                    Allocation by category
                                </h2>
                                <div className="mt-4 space-y-4">
                                    {summary.by_category.map((group) => {
                                        const share =
                                            summary.value_minor > 0
                                                ? Math.round(
                                                      (group.value_minor /
                                                          summary.value_minor) *
                                                          100,
                                                  )
                                                : 0;

                                        return (
                                            <div key={group.label}>
                                                <div className="flex items-center justify-between text-sm">
                                                    <span>{group.label}</span>
                                                    <span className="font-medium tabular-nums">
                                                        {formatMoney(
                                                            group.value_minor,
                                                            baseCurrency,
                                                        )}
                                                    </span>
                                                </div>
                                                <ProgressBar
                                                    percent={share}
                                                    className="mt-1.5 h-1.5"
                                                />
                                                <p className="mt-1 text-xs text-muted-foreground">
                                                    {group.count} asset(s) ·{' '}
                                                    {share}%
                                                </p>
                                            </div>
                                        );
                                    })}
                                </div>
                            </div>

                            <div className="rounded-xl border bg-card p-5 shadow-sm">
                                <h2 className="font-semibold">Portfolios</h2>
                                <div className="mt-4 space-y-3">
                                    {summary.by_scope.map((group) => (
                                        <div
                                            key={group.label}
                                            className="flex items-center justify-between text-sm"
                                        >
                                            <div>
                                                <p className="font-medium">
                                                    {group.label}
                                                </p>
                                                <p className="text-xs text-muted-foreground">
                                                    {group.count} asset(s)
                                                </p>
                                            </div>
                                            <p className="font-medium tabular-nums">
                                                {formatMoney(
                                                    group.value_minor,
                                                    baseCurrency,
                                                )}
                                            </p>
                                        </div>
                                    ))}
                                </div>
                            </div>

                            <div className="rounded-xl border bg-muted/40 p-4 text-xs text-muted-foreground">
                                <p className="flex items-center gap-2 font-medium text-foreground">
                                    <Badge variant="outline">Rule</Badge>
                                    Approved values only
                                </p>
                                <p className="mt-2">
                                    Draft and pending valuations never change
                                    net worth. Loans and purchase payments stay
                                    in their own modules and are linked, not
                                    duplicated.
                                </p>
                            </div>
                        </div>
                    </div>
                )}
            </div>
        </>
    );
}

AssetsIndex.layout = {
    breadcrumbs: [
        {
            title: 'Assets',
            href: index(),
        },
    ],
};
