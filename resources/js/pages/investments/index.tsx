import { Head, router, useForm } from '@inertiajs/react';
import {
    ArrowDownRight,
    ArrowUpRight,
    Coins,
    LineChart,
    Plus,
    RefreshCw,
    Trash2,
    TrendingUp,
    Wallet,
} from 'lucide-react';
import { useState } from 'react';
import InputError from '@/components/input-error';
import { EmptyState } from '@/components/finance/empty-state';
import { ProgressBar } from '@/components/finance/progress-bar';
import { Select } from '@/components/finance/form-controls';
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
    DialogTrigger,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { formatMoney, formatNumber, today } from '@/lib/format';
import { cn } from '@/lib/utils';
import { destroy, index, store } from '@/routes/investments';
import { store as storeValuation } from '@/routes/investments/valuations';

type Asset = {
    id: number;
    name: string;
    symbol: string | null;
    asset_type: string;
    asset_type_label: string;
    currency_code: string;
    quantity: number;
    avg_cost_minor: number;
    current_value_minor: number;
    gain_loss_minor: number;
    gain_loss_percent: number | null;
    valuation_source: string | null;
    valued_at: string | null;
    account: string | null;
    member: string;
};

type Option = { value: string; label: string };
type Account = { id: number; name: string; currency_code: string };
type Member = { value: number; label: string; role: string };

type Props = {
    assets: Asset[];
    byType: { label: string; value_minor: number }[];
    totals: {
        value_minor: number;
        cost_minor: number;
        gain_loss_minor: number;
        count: number;
    };
    assetTypes: Option[];
    accounts: Account[];
    members: Member[];
    baseCurrency: string;
};

export default function InvestmentsIndex({
    assets,
    byType,
    totals,
    assetTypes,
    accounts,
    members,
    baseCurrency,
}: Props) {
    const [createOpen, setCreateOpen] = useState(false);
    const [valuing, setValuing] = useState<Asset | null>(null);

    const createForm = useForm({
        name: '',
        symbol: '',
        asset_type: 'mutual_fund',
        currency_code: baseCurrency,
        quantity: '',
        avg_cost: '',
        current_value: '',
        account_id: '',
        member_id: '',
    });

    const valuationForm = useForm({
        value: '',
        valued_on: today(),
        source: 'manual',
    });

    const submitCreate = (event: React.FormEvent) => {
        event.preventDefault();
        createForm.post(store().url, {
            preserveScroll: true,
            onSuccess: () => {
                setCreateOpen(false);
                createForm.reset();
            },
        });
    };

    const openValuation = (asset: Asset) => {
        setValuing(asset);
        valuationForm.setData({
            value: (asset.current_value_minor / 100).toFixed(2),
            valued_on: today(),
            source: 'manual',
        });
        valuationForm.clearErrors();
    };

    const submitValuation = (event: React.FormEvent) => {
        event.preventDefault();

        if (!valuing) {
            return;
        }

        valuationForm.post(storeValuation({ asset: valuing.id }).url, {
            preserveScroll: true,
            onSuccess: () => setValuing(null),
        });
    };

    const allocationTotal = byType.reduce(
        (total, group) => total + group.value_minor,
        0,
    );

    return (
        <>
            <Head title="Investments" />

            <div className="flex flex-1 flex-col gap-6 p-4 md:p-6">
                <div className="flex flex-col justify-between gap-4 sm:flex-row sm:items-end">
                    <div>
                        <h1 className="text-2xl font-semibold tracking-tight">
                            Investments
                        </h1>
                        <p className="mt-1 text-sm text-muted-foreground">
                            Manual and imported holdings with dated valuations.
                            Investment movement never inflates income or expenses.
                        </p>
                    </div>

                    <Dialog open={createOpen} onOpenChange={setCreateOpen}>
                        <DialogTrigger asChild>
                            <Button>
                                <Plus className="size-4" />
                                Add holding
                            </Button>
                        </DialogTrigger>
                        <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-lg">
                            <DialogHeader>
                                <DialogTitle>Add a holding</DialogTitle>
                                <DialogDescription>
                                    Values are stored in integer minor units with
                                    the original currency.
                                </DialogDescription>
                            </DialogHeader>

                            <form
                                onSubmit={submitCreate}
                                className="space-y-4"
                            >
                                <div className="grid gap-4 sm:grid-cols-2">
                                    <div className="grid gap-2">
                                        <Label htmlFor="holding-name">
                                            Name
                                        </Label>
                                        <Input
                                            id="holding-name"
                                            value={createForm.data.name}
                                            onChange={(event) =>
                                                createForm.setData(
                                                    'name',
                                                    event.target.value,
                                                )
                                            }
                                            placeholder="Nifty 50 Index Fund"
                                        />
                                        <InputError
                                            message={createForm.errors.name}
                                        />
                                    </div>
                                    <div className="grid gap-2">
                                        <Label htmlFor="holding-symbol">
                                            Symbol (optional)
                                        </Label>
                                        <Input
                                            id="holding-symbol"
                                            value={createForm.data.symbol}
                                            onChange={(event) =>
                                                createForm.setData(
                                                    'symbol',
                                                    event.target.value,
                                                )
                                            }
                                            placeholder="NIFTY50"
                                        />
                                    </div>
                                </div>

                                <div className="grid gap-4 sm:grid-cols-2">
                                    <div className="grid gap-2">
                                        <Label htmlFor="holding-type">
                                            Asset type
                                        </Label>
                                        <Select
                                            id="holding-type"
                                            value={createForm.data.asset_type}
                                            onChange={(event) =>
                                                createForm.setData(
                                                    'asset_type',
                                                    event.target.value,
                                                )
                                            }
                                        >
                                            {assetTypes.map((type) => (
                                                <option
                                                    key={type.value}
                                                    value={type.value}
                                                >
                                                    {type.label}
                                                </option>
                                            ))}
                                        </Select>
                                        <InputError
                                            message={
                                                createForm.errors.asset_type
                                            }
                                        />
                                    </div>
                                    <div className="grid gap-2">
                                        <Label htmlFor="holding-currency">
                                            Currency
                                        </Label>
                                        <Select
                                            id="holding-currency"
                                            value={
                                                createForm.data.currency_code
                                            }
                                            onChange={(event) =>
                                                createForm.setData(
                                                    'currency_code',
                                                    event.target.value,
                                                )
                                            }
                                        >
                                            {[
                                                'INR',
                                                'USD',
                                                'GBP',
                                                'EUR',
                                                'AED',
                                                'SGD',
                                                'AUD',
                                                'CAD',
                                            ].map((currency) => (
                                                <option
                                                    key={currency}
                                                    value={currency}
                                                >
                                                    {currency}
                                                </option>
                                            ))}
                                        </Select>
                                    </div>
                                </div>

                                <div className="grid gap-4 sm:grid-cols-3">
                                    <div className="grid gap-2">
                                        <Label htmlFor="holding-quantity">
                                            Quantity
                                        </Label>
                                        <Input
                                            id="holding-quantity"
                                            inputMode="decimal"
                                            value={createForm.data.quantity}
                                            onChange={(event) =>
                                                createForm.setData(
                                                    'quantity',
                                                    event.target.value,
                                                )
                                            }
                                            placeholder="10"
                                        />
                                        <InputError
                                            message={
                                                createForm.errors.quantity
                                            }
                                        />
                                    </div>
                                    <div className="grid gap-2">
                                        <Label htmlFor="holding-cost">
                                            Avg cost
                                        </Label>
                                        <Input
                                            id="holding-cost"
                                            inputMode="decimal"
                                            value={createForm.data.avg_cost}
                                            onChange={(event) =>
                                                createForm.setData(
                                                    'avg_cost',
                                                    event.target.value,
                                                )
                                            }
                                            placeholder="0.00"
                                        />
                                        <InputError
                                            message={
                                                createForm.errors.avg_cost
                                            }
                                        />
                                    </div>
                                    <div className="grid gap-2">
                                        <Label htmlFor="holding-value">
                                            Current value
                                        </Label>
                                        <Input
                                            id="holding-value"
                                            inputMode="decimal"
                                            value={
                                                createForm.data.current_value
                                            }
                                            onChange={(event) =>
                                                createForm.setData(
                                                    'current_value',
                                                    event.target.value,
                                                )
                                            }
                                            placeholder="0.00"
                                        />
                                        <InputError
                                            message={
                                                createForm.errors.current_value
                                            }
                                        />
                                    </div>
                                </div>

                                <div className="grid gap-4 sm:grid-cols-2">
                                    <div className="grid gap-2">
                                        <Label htmlFor="holding-account">
                                            Linked account (optional)
                                        </Label>
                                        <Select
                                            id="holding-account"
                                            value={createForm.data.account_id}
                                            onChange={(event) =>
                                                createForm.setData(
                                                    'account_id',
                                                    event.target.value,
                                                )
                                            }
                                        >
                                            <option value="">
                                                No linked account
                                            </option>
                                            {accounts.map((account) => (
                                                <option
                                                    key={account.id}
                                                    value={account.id}
                                                >
                                                    {account.name}
                                                </option>
                                            ))}
                                        </Select>
                                    </div>
                                    <div className="grid gap-2">
                                        <Label htmlFor="holding-member">
                                            Owner (optional)
                                        </Label>
                                        <Select
                                            id="holding-member"
                                            value={createForm.data.member_id}
                                            onChange={(event) =>
                                                createForm.setData(
                                                    'member_id',
                                                    event.target.value,
                                                )
                                            }
                                        >
                                            <option value="">Myself</option>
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
                                </div>

                                <DialogFooter>
                                    <Button
                                        type="button"
                                        variant="outline"
                                        onClick={() => setCreateOpen(false)}
                                    >
                                        Cancel
                                    </Button>
                                    <Button
                                        type="submit"
                                        disabled={createForm.processing}
                                    >
                                        Add holding
                                    </Button>
                                </DialogFooter>
                            </form>
                        </DialogContent>
                    </Dialog>
                </div>

                <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                    <StatCard
                        label="Portfolio value"
                        value={formatMoney(totals.value_minor, baseCurrency)}
                        hint={`${totals.count} holding(s)`}
                        icon={LineChart}
                        tone="accent"
                    />
                    <StatCard
                        label="Cost basis"
                        value={formatMoney(totals.cost_minor, baseCurrency)}
                        icon={Wallet}
                    />
                    <StatCard
                        label="Unrealised gain / loss"
                        value={formatMoney(totals.gain_loss_minor, baseCurrency)}
                        icon={
                            totals.gain_loss_minor >= 0
                                ? ArrowUpRight
                                : ArrowDownRight
                        }
                        tone={
                            totals.gain_loss_minor >= 0 ? 'positive' : 'negative'
                        }
                    />
                    <StatCard
                        label="Asset classes"
                        value={String(byType.length)}
                        icon={Coins}
                    />
                </div>

                {assets.length === 0 ? (
                    <EmptyState
                        icon={LineChart}
                        title="No holdings yet"
                        description="Add a mutual fund, stock, fixed deposit or other asset to track its value over time."
                        action={
                            <Button onClick={() => setCreateOpen(true)} size="sm">
                                Add your first holding
                            </Button>
                        }
                    />
                ) : (
                    <div className="grid gap-6 xl:grid-cols-3">
                        <div className="rounded-xl border bg-card shadow-sm xl:col-span-2">
                            <div className="border-b px-5 py-4">
                                <h2 className="font-semibold">Holdings</h2>
                                <p className="text-sm text-muted-foreground">
                                    Valuations keep their source and date.
                                </p>
                            </div>
                            <div className="overflow-x-auto">
                                <table className="w-full min-w-[720px] text-sm">
                                    <thead className="border-b bg-muted/40 text-left text-xs text-muted-foreground">
                                        <tr>
                                            <th className="px-4 py-3">Holding</th>
                                            <th className="px-4 py-3">
                                                Quantity
                                            </th>
                                            <th className="px-4 py-3 text-right">
                                                Value
                                            </th>
                                            <th className="px-4 py-3 text-right">
                                                Gain / loss
                                            </th>
                                            <th className="px-4 py-3" />
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y">
                                        {assets.map((asset) => (
                                            <tr
                                                key={asset.id}
                                                className="hover:bg-muted/30"
                                            >
                                                <td className="px-4 py-3">
                                                    <p className="font-medium">
                                                        {asset.name}
                                                    </p>
                                                    <p className="text-xs text-muted-foreground">
                                                        {asset.asset_type_label}
                                                        {asset.symbol
                                                            ? ` · ${asset.symbol}`
                                                            : ''}{' '}
                                                        · {asset.member}
                                                        {asset.account
                                                            ? ` · ${asset.account}`
                                                            : ''}
                                                    </p>
                                                </td>
                                                <td className="px-4 py-3 text-muted-foreground">
                                                    {formatNumber(asset.quantity)}
                                                </td>
                                                <td className="px-4 py-3 text-right font-medium tabular-nums">
                                                    {formatMoney(
                                                        asset.current_value_minor,
                                                        asset.currency_code,
                                                    )}
                                                    {asset.valued_at && (
                                                        <p className="text-xs font-normal text-muted-foreground">
                                                            {asset.valued_at}
                                                        </p>
                                                    )}
                                                </td>
                                                <td
                                                    className={cn(
                                                        'px-4 py-3 text-right font-medium tabular-nums',
                                                        asset.gain_loss_minor >=
                                                            0
                                                            ? 'text-emerald-600'
                                                            : 'text-rose-600',
                                                    )}
                                                >
                                                    {formatMoney(
                                                        asset.gain_loss_minor,
                                                        asset.currency_code,
                                                    )}
                                                    {asset.gain_loss_percent !==
                                                        null && (
                                                        <p className="text-xs font-normal">
                                                            {
                                                                asset.gain_loss_percent
                                                            }
                                                            %
                                                        </p>
                                                    )}
                                                </td>
                                                <td className="px-4 py-3">
                                                    <div className="flex justify-end gap-1">
                                                        <Button
                                                            variant="ghost"
                                                            size="icon"
                                                            onClick={() =>
                                                                openValuation(
                                                                    asset,
                                                                )
                                                            }
                                                            aria-label={`Update valuation for ${asset.name}`}
                                                        >
                                                            <RefreshCw className="size-4" />
                                                        </Button>
                                                        <Button
                                                            variant="ghost"
                                                            size="icon"
                                                            className="text-rose-600 hover:text-rose-700"
                                                            onClick={() => {
                                                                if (
                                                                    window.confirm(
                                                                        `Remove ${asset.name}?`,
                                                                    )
                                                                ) {
                                                                    router.delete(
                                                                        destroy(
                                                                            {
                                                                                asset: asset.id,
                                                                            },
                                                                        ).url,
                                                                        {
                                                                            preserveScroll: true,
                                                                        },
                                                                    );
                                                                }
                                                            }}
                                                            aria-label={`Remove ${asset.name}`}
                                                        >
                                                            <Trash2 className="size-4" />
                                                        </Button>
                                                    </div>
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        <div className="space-y-4">
                            <div className="rounded-xl border bg-card p-5 shadow-sm">
                                <h2 className="flex items-center gap-2 font-semibold">
                                    <TrendingUp className="size-4" />
                                    Allocation
                                </h2>
                                <div className="mt-4 space-y-4">
                                    {byType.map((group) => {
                                        const share =
                                            allocationTotal > 0
                                                ? Math.round(
                                                      (group.value_minor /
                                                          allocationTotal) *
                                                          100,
                                                  )
                                                : 0;

                                        return (
                                            <div key={group.label}>
                                                <div className="flex items-center justify-between text-sm">
                                                    <span>
                                                        {group.label}
                                                    </span>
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
                                                    {share}% of portfolio
                                                </p>
                                            </div>
                                        );
                                    })}
                                </div>
                            </div>

                            <div className="rounded-xl border bg-muted/40 p-4 text-xs text-muted-foreground">
                                <p className="flex items-center gap-2 font-medium text-foreground">
                                    <Badge variant="outline">Note</Badge>
                                </p>
                                <p className="mt-2">
                                    Investment purchases and sales are excluded
                                    from income and expense reports. Only fees
                                    and realised gains you record as separate
                                    transactions affect cash flow.
                                </p>
                            </div>
                        </div>
                    </div>
                )}
            </div>

            <Dialog
                open={valuing !== null}
                onOpenChange={(open) => !open && setValuing(null)}
            >
                <DialogContent className="sm:max-w-md">
                    <DialogHeader>
                        <DialogTitle>
                            Update valuation · {valuing?.name}
                        </DialogTitle>
                        <DialogDescription>
                            Each valuation is kept as a dated history entry.
                        </DialogDescription>
                    </DialogHeader>

                    <form onSubmit={submitValuation} className="space-y-4">
                        <div className="grid gap-2">
                            <Label htmlFor="valuation-value">
                                Current value ({valuing?.currency_code})
                            </Label>
                            <Input
                                id="valuation-value"
                                inputMode="decimal"
                                value={valuationForm.data.value}
                                onChange={(event) =>
                                    valuationForm.setData(
                                        'value',
                                        event.target.value,
                                    )
                                }
                            />
                            <InputError
                                message={valuationForm.errors.value}
                            />
                        </div>

                        <div className="grid gap-4 sm:grid-cols-2">
                            <div className="grid gap-2">
                                <Label htmlFor="valuation-date">
                                    Valued on
                                </Label>
                                <Input
                                    id="valuation-date"
                                    type="date"
                                    value={valuationForm.data.valued_on}
                                    onChange={(event) =>
                                        valuationForm.setData(
                                            'valued_on',
                                            event.target.value,
                                        )
                                    }
                                />
                                <InputError
                                    message={
                                        valuationForm.errors.valued_on
                                    }
                                />
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="valuation-source">
                                    Source
                                </Label>
                                <Input
                                    id="valuation-source"
                                    value={valuationForm.data.source}
                                    onChange={(event) =>
                                        valuationForm.setData(
                                            'source',
                                            event.target.value,
                                        )
                                    }
                                    placeholder="manual, broker, NAV feed"
                                />
                            </div>
                        </div>

                        <DialogFooter>
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => setValuing(null)}
                            >
                                Cancel
                            </Button>
                            <Button
                                type="submit"
                                disabled={valuationForm.processing}
                            >
                                Save valuation
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </>
    );
}

InvestmentsIndex.layout = {
    breadcrumbs: [
        {
            title: 'Investments',
            href: index(),
        },
    ],
};
