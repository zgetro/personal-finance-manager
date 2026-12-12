import { Head, Link, router } from '@inertiajs/react';
import { Plus, Search } from 'lucide-react';
import { useState } from 'react';
import { EmptyState } from '@/components/finance/empty-state';
import { Select } from '@/components/finance/form-controls';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { formatMoney } from '@/lib/format';
import { all, create, index, show } from '@/routes/assets';

type AssetRow = {
    id: number;
    name: string;
    category_label: string;
    subtype_label: string | null;
    scope: string;
    scope_label: string;
    status: string;
    status_label: string;
    location: string | null;
    owners_label: string;
    base_cost_minor: number;
    base_value_minor: number;
    value_minor: number | null;
    valuation_date: string | null;
    is_stale: boolean;
    pending_valuations_count: number;
    archived_at: string | null;
};

type Option = { value: string; label: string };

export default function AssetsAll({
    assets,
    summary,
    filters,
    scopes,
    statuses,
    categories,
    baseCurrency,
}: {
    assets: AssetRow[];
    summary: { value_minor: number; asset_count: number; unvalued_count: number };
    filters: {
        scope: string | null;
        category: string | null;
        status: string | null;
        search: string | null;
    };
    scopes: Option[];
    statuses: Option[];
    categories: { value: string; label: string }[];
    baseCurrency: string;
}) {
    const [scope, setScope] = useState(filters.scope ?? '');
    const [category, setCategory] = useState(filters.category ?? '');
    const [status, setStatus] = useState(filters.status ?? '');
    const [search, setSearch] = useState(filters.search ?? '');

    const applyFilters = (event?: React.FormEvent) => {
        event?.preventDefault();

        router.get(
            all().url,
            {
                scope: scope || undefined,
                category: category || undefined,
                status: status || undefined,
                search: search || undefined,
            },
            { preserveState: true, replace: true },
        );
    };

    return (
        <>
            <Head title="All assets" />

            <div className="flex flex-1 flex-col gap-6 p-4 md:p-6">
                <div className="flex flex-col justify-between gap-4 sm:flex-row sm:items-end">
                    <div>
                        <h1 className="text-2xl font-semibold tracking-tight">
                            Asset register
                        </h1>
                        <p className="mt-1 text-sm text-muted-foreground">
                            {summary.asset_count} asset(s) ·{' '}
                            {formatMoney(summary.value_minor, baseCurrency)}{' '}
                            approved value · {summary.unvalued_count} awaiting a
                            valuation.
                        </p>
                    </div>
                    <Button asChild>
                        <Link href={create()}>
                            <Plus className="size-4" />
                            Add asset
                        </Link>
                    </Button>
                </div>

                <form
                    onSubmit={applyFilters}
                    className="grid gap-3 rounded-xl border bg-card p-4 shadow-sm md:grid-cols-5"
                >
                    <div className="md:col-span-2">
                        <div className="relative">
                            <Search className="absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground" />
                            <Input
                                value={search}
                                onChange={(event) =>
                                    setSearch(event.target.value)
                                }
                                placeholder="Search name, location or seller"
                                className="pl-9"
                            />
                        </div>
                    </div>
                    <Select
                        value={scope}
                        onChange={(event) => setScope(event.target.value)}
                        aria-label="Portfolio scope"
                    >
                        <option value="">All portfolios</option>
                        {scopes.map((option) => (
                            <option key={option.value} value={option.value}>
                                {option.label}
                            </option>
                        ))}
                    </Select>
                    <Select
                        value={category}
                        onChange={(event) => setCategory(event.target.value)}
                        aria-label="Category"
                    >
                        <option value="">All categories</option>
                        {categories.map((option) => (
                            <option key={option.value} value={option.value}>
                                {option.label}
                            </option>
                        ))}
                    </Select>
                    <Select
                        value={status}
                        onChange={(event) => setStatus(event.target.value)}
                        aria-label="Status"
                    >
                        <option value="">All statuses</option>
                        {statuses.map((option) => (
                            <option key={option.value} value={option.value}>
                                {option.label}
                            </option>
                        ))}
                    </Select>
                    <div className="flex gap-2 md:col-span-5">
                        <Button type="submit" size="sm">
                            Apply filters
                        </Button>
                        <Button
                            type="button"
                            size="sm"
                            variant="ghost"
                            onClick={() => {
                                setScope('');
                                setCategory('');
                                setStatus('');
                                setSearch('');
                                router.get(
                                    all().url,
                                    {},
                                    { preserveState: true, replace: true },
                                );
                            }}
                        >
                            Reset
                        </Button>
                    </div>
                </form>

                {assets.length === 0 ? (
                    <EmptyState
                        icon={Search}
                        title="No assets match these filters"
                        description="Clear the filters or add a new asset to the register."
                    />
                ) : (
                    <div className="overflow-x-auto rounded-xl border bg-card shadow-sm">
                        <table className="w-full min-w-[900px] text-sm">
                            <thead className="border-b bg-muted/40 text-left text-xs text-muted-foreground">
                                <tr>
                                    <th className="px-4 py-3">Asset</th>
                                    <th className="px-4 py-3">Portfolio</th>
                                    <th className="px-4 py-3">Owner(s)</th>
                                    <th className="px-4 py-3 text-right">
                                        Cost
                                    </th>
                                    <th className="px-4 py-3 text-right">
                                        Approved value
                                    </th>
                                    <th className="px-4 py-3">Valued</th>
                                    <th className="px-4 py-3">Status</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y">
                                {assets.map((asset) => (
                                    <tr
                                        key={asset.id}
                                        className="hover:bg-muted/30"
                                    >
                                        <td className="px-4 py-3">
                                            <Link
                                                href={show({ asset: asset.id })}
                                                className="font-medium hover:underline"
                                            >
                                                {asset.name}
                                            </Link>
                                            <p className="text-xs text-muted-foreground">
                                                {asset.category_label}
                                                {asset.subtype_label
                                                    ? ` · ${asset.subtype_label}`
                                                    : ''}
                                                {asset.location
                                                    ? ` · ${asset.location}`
                                                    : ''}
                                            </p>
                                        </td>
                                        <td className="px-4 py-3 text-muted-foreground">
                                            {asset.scope_label}
                                        </td>
                                        <td className="px-4 py-3 text-muted-foreground">
                                            {asset.owners_label}
                                        </td>
                                        <td className="px-4 py-3 text-right tabular-nums text-muted-foreground">
                                            {formatMoney(
                                                asset.base_cost_minor,
                                                baseCurrency,
                                            )}
                                        </td>
                                        <td className="px-4 py-3 text-right font-medium tabular-nums">
                                            {asset.value_minor === null
                                                ? '—'
                                                : formatMoney(
                                                      asset.base_value_minor,
                                                      baseCurrency,
                                                  )}
                                        </td>
                                        <td className="px-4 py-3 text-muted-foreground">
                                            {asset.valuation_date ?? 'Not yet'}
                                            {asset.is_stale && (
                                                <Badge
                                                    variant="outline"
                                                    className="ml-2"
                                                >
                                                    Stale
                                                </Badge>
                                            )}
                                        </td>
                                        <td className="px-4 py-3">
                                            <div className="flex flex-wrap items-center gap-1">
                                                <Badge variant="secondary">
                                                    {asset.status_label}
                                                </Badge>
                                                {asset.pending_valuations_count >
                                                    0 && (
                                                    <Badge variant="outline">
                                                        {
                                                            asset.pending_valuations_count
                                                        }{' '}
                                                        pending
                                                    </Badge>
                                                )}
                                            </div>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
            </div>
        </>
    );
}

AssetsAll.layout = {
    breadcrumbs: [
        { title: 'Assets', href: index() },
        { title: 'All assets', href: all() },
    ],
};
