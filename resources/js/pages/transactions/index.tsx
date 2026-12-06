import { Head, Link, router, useForm } from '@inertiajs/react';
import {
    ArrowLeftRight,
    Check,
    Filter,
    Plus,
    Receipt,
    Search,
    X,
} from 'lucide-react';
import { useMemo, useState } from 'react';
import InputError from '@/components/input-error';
import { EmptyState } from '@/components/finance/empty-state';
import { Pagination } from '@/components/finance/pagination';
import { Select, Textarea } from '@/components/finance/form-controls';
import { StatusBadge } from '@/components/finance/status-badge';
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
import {
    accountLabel,
    formatMoney,
    monthStart,
    today,
} from '@/lib/format';
import { cn } from '@/lib/utils';
import { index as importsIndex } from '@/routes/imports';
import {
    bulkVerify,
    index as transactionsIndex,
    store,
} from '@/routes/transactions';

type TransactionRow = {
    id: number;
    date: string;
    description: string;
    merchant: string | null;
    account: string;
    account_last4: string | null;
    account_id: number;
    member: string;
    category: string;
    category_id: number | null;
    color: string;
    amount_minor: number;
    currency_code: string;
    direction: string;
    type: string;
    type_label: string;
    status: string;
    status_label: string;
    suggested_category: string | null;
    suggestion_confidence: number | null;
    suggestion_source: string | null;
};

type Paginator = {
    data: TransactionRow[];
    links: { url: string | null; label: string; active: boolean }[];
    current_page: number;
    last_page: number;
    total: number;
};

type Option = {
    id: number;
    name: string;
    color?: string;
    currency_code?: string;
    institution?: string | null;
    masked_number?: string | null;
    last4?: string | null;
};

type Props = {
    transactions: Paginator;
    totals: { income_minor: number; expenses_minor: number; pending: number };
    filters: Record<string, string | number | null>;
    accounts: Option[];
    categories: Option[];
    members: { value: number; label: string }[];
    types: { value: string; label: string }[];
    statuses: { value: string; label: string }[];
    baseCurrency: string;
};

export default function TransactionsIndex({
    transactions,
    totals,
    filters,
    accounts,
    categories,
    members,
    types,
    statuses,
    baseCurrency,
}: Props) {
    const [open, setOpen] = useState(false);
    const [selected, setSelected] = useState<number[]>([]);
    const [showFilters, setShowFilters] = useState(true);

    const [filterState, setFilterState] = useState({
        q: (filters.q as string) ?? '',
        account_id: (filters.account_id as string) ?? '',
        category_id: (filters.category_id as string) ?? '',
        status: (filters.status as string) ?? '',
        type: (filters.type as string) ?? '',
        from: (filters.from as string) ?? '',
        to: (filters.to as string) ?? '',
    });

    const form = useForm({
        account_id: accounts[0]?.id?.toString() ?? '',
        type: 'expense',
        transaction_date: today(),
        description: '',
        merchant: '',
        amount: '',
        direction: 'debit',
        category_id: '',
        notes: '',
        target_account_id: '',
    });

    const applyFilters = (event?: React.FormEvent) => {
        event?.preventDefault();
        const params = Object.fromEntries(
            Object.entries(filterState).filter(([, value]) => value !== ''),
        );
        router.get(transactionsIndex().url, params, {
            preserveState: true,
            preserveScroll: true,
        });
    };

    const resetFilters = () => {
        setFilterState({
            q: '',
            account_id: '',
            category_id: '',
            status: '',
            type: '',
            from: '',
            to: '',
        });
        router.get(transactionsIndex().url, {}, { preserveState: true });
    };

    const submit = (event: React.FormEvent) => {
        event.preventDefault();
        form.post(store().url, {
            preserveScroll: true,
            onSuccess: () => {
                setOpen(false);
                form.reset();
            },
        });
    };

    const allOnPageSelected = useMemo(
        () =>
            transactions.data.length > 0 &&
            transactions.data.every((transaction) =>
                selected.includes(transaction.id),
            ),
        [transactions.data, selected],
    );

    const toggleAll = () => {
        if (allOnPageSelected) {
            setSelected((current) =>
                current.filter(
                    (id) =>
                        !transactions.data.some(
                            (transaction) => transaction.id === id,
                        ),
                ),
            );
        } else {
            setSelected((current) => [
                ...new Set([
                    ...current,
                    ...transactions.data.map((transaction) => transaction.id),
                ]),
            ]);
        }
    };

    const verifySelected = () => {
        if (selected.length === 0) {
            return;
        }

        router.post(
            bulkVerify().url,
            { ids: selected },
            {
                preserveScroll: true,
                onSuccess: () => setSelected([]),
            },
        );
    };

    return (
        <>
            <Head title="Transactions" />

            <div className="flex flex-1 flex-col gap-5 p-4 md:p-6">
                <div className="flex flex-col justify-between gap-4 sm:flex-row sm:items-end">
                    <div>
                        <h1 className="text-2xl font-semibold tracking-tight">
                            Transactions
                        </h1>
                        <p className="mt-1 text-sm text-muted-foreground">
                            Review, verify and categorise every ledger entry.
                            Transfers and investments never count as ordinary
                            income or expenses.
                        </p>
                    </div>
                    <div className="flex gap-2">
                        <Button asChild variant="outline">
                            <Link href={importsIndex()}>Import</Link>
                        </Button>
                        <Dialog open={open} onOpenChange={setOpen}>
                            <DialogTrigger asChild>
                                <Button>
                                    <Plus className="size-4" />
                                    Add transaction
                                </Button>
                            </DialogTrigger>
                            <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-xl">
                                <DialogHeader>
                                    <DialogTitle>
                                        Record a transaction
                                    </DialogTitle>
                                    <DialogDescription>
                                        Manual entries are verified immediately
                                        and added to the audit trail.
                                    </DialogDescription>
                                </DialogHeader>

                                <form onSubmit={submit} className="space-y-4">
                                    <div className="grid gap-4 sm:grid-cols-2">
                                        <div className="grid gap-2">
                                            <Label htmlFor="type">Type</Label>
                                            <Select
                                                id="type"
                                                value={form.data.type}
                                                onChange={(event) =>
                                                    form.setData(
                                                        'type',
                                                        event.target.value,
                                                    )
                                                }
                                            >
                                                {types.map((type) => (
                                                    <option
                                                        key={type.value}
                                                        value={type.value}
                                                    >
                                                        {type.label}
                                                    </option>
                                                ))}
                                            </Select>
                                        </div>
                                        <div className="grid gap-2">
                                            <Label htmlFor="account_id">
                                                Account
                                            </Label>
                                            <Select
                                                id="account_id"
                                                value={form.data.account_id}
                                                onChange={(event) =>
                                                    form.setData(
                                                        'account_id',
                                                        event.target.value,
                                                    )
                                                }
                                            >
                                                {accounts.map((account) => (
                                                    <option
                                                        key={account.id}
                                                        value={account.id}
                                                    >
                                                        {accountLabel(account)}
                                                    </option>
                                                ))}
                                            </Select>
                                            <InputError
                                                message={form.errors.account_id}
                                            />
                                        </div>
                                    </div>

                                    {form.data.type === 'transfer' && (
                                        <div className="grid gap-2">
                                            <Label htmlFor="target_account_id">
                                                Destination account
                                            </Label>
                                            <Select
                                                id="target_account_id"
                                                value={
                                                    form.data.target_account_id
                                                }
                                                onChange={(event) =>
                                                    form.setData(
                                                        'target_account_id',
                                                        event.target.value,
                                                    )
                                                }
                                            >
                                                <option value="">
                                                    Select account
                                                </option>
                                                {accounts
                                                    .filter(
                                                        (account) =>
                                                            account.id.toString() !==
                                                            form.data
                                                                .account_id,
                                                    )
                                                    .map((account) => (
                                                        <option
                                                            key={account.id}
                                                            value={account.id}
                                                        >
                                                            {accountLabel(
                                                                account,
                                                            )}
                                                        </option>
                                                    ))}
                                            </Select>
                                            <InputError
                                                message={
                                                    form.errors
                                                        .target_account_id
                                                }
                                            />
                                        </div>
                                    )}

                                    <div className="grid gap-4 sm:grid-cols-2">
                                        <div className="grid gap-2">
                                            <Label htmlFor="amount">
                                                Amount
                                            </Label>
                                            <Input
                                                id="amount"
                                                inputMode="decimal"
                                                value={form.data.amount}
                                                onChange={(event) =>
                                                    form.setData(
                                                        'amount',
                                                        event.target.value,
                                                    )
                                                }
                                                placeholder="0.00"
                                            />
                                            <InputError
                                                message={form.errors.amount}
                                            />
                                        </div>
                                        <div className="grid gap-2">
                                            <Label htmlFor="transaction_date">
                                                Date
                                            </Label>
                                            <Input
                                                id="transaction_date"
                                                type="date"
                                                value={
                                                    form.data.transaction_date
                                                }
                                                onChange={(event) =>
                                                    form.setData(
                                                        'transaction_date',
                                                        event.target.value,
                                                    )
                                                }
                                            />
                                            <InputError
                                                message={
                                                    form.errors.transaction_date
                                                }
                                            />
                                        </div>
                                    </div>

                                    <div className="grid gap-2">
                                        <Label htmlFor="description">
                                            Description
                                        </Label>
                                        <Input
                                            id="description"
                                            value={form.data.description}
                                            onChange={(event) =>
                                                form.setData(
                                                    'description',
                                                    event.target.value,
                                                )
                                            }
                                            placeholder="e.g. Grocery run"
                                        />
                                        <InputError
                                            message={form.errors.description}
                                        />
                                    </div>

                                    {form.data.type !== 'transfer' && (
                                        <div className="grid gap-4 sm:grid-cols-2">
                                            <div className="grid gap-2">
                                                <Label htmlFor="category_id">
                                                    Category
                                                </Label>
                                                <Select
                                                    id="category_id"
                                                    value={
                                                        form.data.category_id
                                                    }
                                                    onChange={(event) =>
                                                        form.setData(
                                                            'category_id',
                                                            event.target.value,
                                                        )
                                                    }
                                                >
                                                    <option value="">
                                                        Uncategorised
                                                    </option>
                                                    {categories.map(
                                                        (category) => (
                                                            <option
                                                                key={
                                                                    category.id
                                                                }
                                                                value={
                                                                    category.id
                                                                }
                                                            >
                                                                {category.name}
                                                            </option>
                                                        ),
                                                    )}
                                                </Select>
                                            </div>
                                            <div className="grid gap-2">
                                                <Label htmlFor="direction">
                                                    Money direction
                                                </Label>
                                                <Select
                                                    id="direction"
                                                    value={form.data.direction}
                                                    onChange={(event) =>
                                                        form.setData(
                                                            'direction',
                                                            event.target.value,
                                                        )
                                                    }
                                                >
                                                    <option value="debit">
                                                        Money out
                                                    </option>
                                                    <option value="credit">
                                                        Money in
                                                    </option>
                                                </Select>
                                            </div>
                                        </div>
                                    )}

                                    <div className="grid gap-2">
                                        <Label htmlFor="merchant">
                                            Merchant / payee
                                        </Label>
                                        <Input
                                            id="merchant"
                                            value={form.data.merchant}
                                            onChange={(event) =>
                                                form.setData(
                                                    'merchant',
                                                    event.target.value,
                                                )
                                            }
                                        />
                                    </div>

                                    <div className="grid gap-2">
                                        <Label htmlFor="notes">Notes</Label>
                                        <Textarea
                                            id="notes"
                                            value={form.data.notes}
                                            onChange={(event) =>
                                                form.setData(
                                                    'notes',
                                                    event.target.value,
                                                )
                                            }
                                        />
                                    </div>

                                    <DialogFooter>
                                        <Button
                                            type="button"
                                            variant="outline"
                                            onClick={() => setOpen(false)}
                                        >
                                            Cancel
                                        </Button>
                                        <Button
                                            type="submit"
                                            disabled={form.processing}
                                        >
                                            Save transaction
                                        </Button>
                                    </DialogFooter>
                                </form>
                            </DialogContent>
                        </Dialog>
                    </div>
                </div>

                <div className="grid gap-4 sm:grid-cols-3">
                    <div className="rounded-xl border bg-card p-4">
                        <p className="text-xs text-muted-foreground">
                            Income (filtered)
                        </p>
                        <p className="mt-1 text-xl font-semibold text-emerald-600 tabular-nums">
                            {formatMoney(totals.income_minor, baseCurrency)}
                        </p>
                    </div>
                    <div className="rounded-xl border bg-card p-4">
                        <p className="text-xs text-muted-foreground">
                            Expenses (filtered)
                        </p>
                        <p className="mt-1 text-xl font-semibold text-rose-600 tabular-nums">
                            {formatMoney(totals.expenses_minor, baseCurrency)}
                        </p>
                    </div>
                    <div className="rounded-xl border bg-card p-4">
                        <p className="text-xs text-muted-foreground">
                            Awaiting review
                        </p>
                        <p className="mt-1 text-xl font-semibold text-amber-600 tabular-nums">
                            {totals.pending}
                        </p>
                    </div>
                </div>

                <div className="rounded-xl border bg-card shadow-sm">
                    <div className="flex flex-wrap items-center justify-between gap-3 border-b px-4 py-3">
                        <div className="flex items-center gap-2">
                            <Button
                                variant="ghost"
                                size="sm"
                                onClick={() =>
                                    setShowFilters((value) => !value)
                                }
                            >
                                <Filter className="size-4" />
                                Filters
                            </Button>
                            {selected.length > 0 && (
                                <Button
                                    size="sm"
                                    onClick={verifySelected}
                                    variant="secondary"
                                >
                                    <Check className="size-4" />
                                    Verify {selected.length} selected
                                </Button>
                            )}
                        </div>
                        <p className="text-xs text-muted-foreground">
                            {transactions.total} transaction(s)
                        </p>
                    </div>

                    {showFilters && (
                        <form
                            onSubmit={applyFilters}
                            className="grid gap-3 border-b bg-muted/30 p-4 md:grid-cols-2 lg:grid-cols-4"
                        >
                            <div className="relative lg:col-span-2">
                                <Search className="absolute top-2.5 left-3 size-4 text-muted-foreground" />
                                <Input
                                    className="pl-9"
                                    placeholder="Search description or merchant"
                                    value={filterState.q}
                                    onChange={(event) =>
                                        setFilterState({
                                            ...filterState,
                                            q: event.target.value,
                                        })
                                    }
                                />
                            </div>
                            <Select
                                value={filterState.account_id}
                                onChange={(event) =>
                                    setFilterState({
                                        ...filterState,
                                        account_id: event.target.value,
                                    })
                                }
                            >
                                <option value="">All accounts</option>
                                {accounts.map((account) => (
                                    <option key={account.id} value={account.id}>
                                        {accountLabel(account)}
                                    </option>
                                ))}
                            </Select>
                            <Select
                                value={filterState.status}
                                onChange={(event) =>
                                    setFilterState({
                                        ...filterState,
                                        status: event.target.value,
                                    })
                                }
                            >
                                <option value="">All statuses</option>
                                {statuses.map((status) => (
                                    <option
                                        key={status.value}
                                        value={status.value}
                                    >
                                        {status.label}
                                    </option>
                                ))}
                            </Select>
                            <Select
                                value={filterState.category_id}
                                onChange={(event) =>
                                    setFilterState({
                                        ...filterState,
                                        category_id: event.target.value,
                                    })
                                }
                            >
                                <option value="">All categories</option>
                                {categories.map((category) => (
                                    <option
                                        key={category.id}
                                        value={category.id}
                                    >
                                        {category.name}
                                    </option>
                                ))}
                            </Select>
                            <Select
                                value={filterState.type}
                                onChange={(event) =>
                                    setFilterState({
                                        ...filterState,
                                        type: event.target.value,
                                    })
                                }
                            >
                                <option value="">All types</option>
                                {types.map((type) => (
                                    <option key={type.value} value={type.value}>
                                        {type.label}
                                    </option>
                                ))}
                            </Select>
                            <Input
                                type="date"
                                value={filterState.from}
                                onChange={(event) =>
                                    setFilterState({
                                        ...filterState,
                                        from: event.target.value,
                                    })
                                }
                            />
                            <Input
                                type="date"
                                value={filterState.to}
                                onChange={(event) =>
                                    setFilterState({
                                        ...filterState,
                                        to: event.target.value,
                                    })
                                }
                            />
                            <div className="flex gap-2 lg:col-span-4">
                                <Button type="submit" size="sm">
                                    Apply filters
                                </Button>
                                <Button
                                    type="button"
                                    size="sm"
                                    variant="ghost"
                                    onClick={resetFilters}
                                >
                                    <X className="size-4" />
                                    Clear
                                </Button>
                                <Button
                                    type="button"
                                    size="sm"
                                    variant="outline"
                                    className="ml-auto"
                                    onClick={() => {
                                        setFilterState({
                                            ...filterState,
                                            status: 'needs_review',
                                        });
                                        router.get(
                                            transactionsIndex().url,
                                            {
                                                ...Object.fromEntries(
                                                    Object.entries(
                                                        filterState,
                                                    ).filter(
                                                        ([, value]) =>
                                                            value !== '',
                                                    ),
                                                ),
                                                status: 'needs_review',
                                            },
                                            { preserveState: true },
                                        );
                                    }}
                                >
                                    Review queue only
                                </Button>
                            </div>
                        </form>
                    )}

                    {transactions.data.length === 0 ? (
                        <div className="p-5">
                            <EmptyState
                                icon={Receipt}
                                title="No transactions match"
                                description="Adjust the filters, import a statement, or add a manual transaction."
                            />
                        </div>
                    ) : (
                        <div className="overflow-x-auto">
                            <table className="w-full min-w-[820px] text-sm">
                                <thead className="border-b bg-muted/40 text-left text-xs text-muted-foreground">
                                    <tr>
                                        <th className="w-10 px-4 py-3">
                                            <input
                                                type="checkbox"
                                                aria-label="Select all on page"
                                                checked={allOnPageSelected}
                                                onChange={toggleAll}
                                                className="size-4 rounded border-input"
                                            />
                                        </th>
                                        <th className="px-4 py-3">
                                            Date / description
                                        </th>
                                        <th className="px-4 py-3">Account</th>
                                        <th className="px-4 py-3">Category</th>
                                        <th className="px-4 py-3">Type</th>
                                        <th className="px-4 py-3">Status</th>
                                        <th className="px-4 py-3 text-right">
                                            Amount
                                        </th>
                                        <th className="px-4 py-3 text-right">
                                            Actions
                                        </th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y">
                                    {transactions.data.map((transaction) => (
                                        <tr
                                            key={transaction.id}
                                            className="hover:bg-muted/30"
                                        >
                                            <td className="px-4 py-3">
                                                <input
                                                    type="checkbox"
                                                    aria-label={`Select ${transaction.description}`}
                                                    checked={selected.includes(
                                                        transaction.id,
                                                    )}
                                                    onChange={(event) =>
                                                        setSelected((current) =>
                                                            event.target.checked
                                                                ? [
                                                                      ...current,
                                                                      transaction.id,
                                                                  ]
                                                                : current.filter(
                                                                      (id) =>
                                                                          id !==
                                                                          transaction.id,
                                                                  ),
                                                        )
                                                    }
                                                    className="size-4 rounded border-input"
                                                />
                                            </td>
                                            <td className="px-4 py-3">
                                                <Link
                                                    href={`/transactions/${transaction.id}`}
                                                    className="font-medium hover:underline"
                                                >
                                                    {transaction.description}
                                                </Link>
                                                <p className="text-xs text-muted-foreground">
                                                    {transaction.date} ·{' '}
                                                    {transaction.member}
                                                    {transaction.merchant
                                                        ? ` · ${transaction.merchant}`
                                                        : ''}
                                                </p>
                                            </td>
                                            <td className="px-4 py-3 text-muted-foreground">
                                                {transaction.account}
                                                {transaction.account_last4
                                                    ? ` · •••• ${transaction.account_last4}`
                                                    : ''}
                                            </td>
                                            <td className="px-4 py-3">
                                                <span className="flex items-center gap-2">
                                                    <span
                                                        className="size-2 rounded-full"
                                                        style={{
                                                            backgroundColor:
                                                                transaction.color,
                                                        }}
                                                    />
                                                    {transaction.category}
                                                </span>
                                                {transaction.suggested_category &&
                                                    transaction.status ===
                                                        'suggested' && (
                                                        <p className="mt-0.5 text-xs text-indigo-600 dark:text-indigo-400">
                                                            Suggested:{' '}
                                                            {
                                                                transaction.suggested_category
                                                            }{' '}
                                                            (
                                                            {
                                                                transaction.suggestion_confidence
                                                            }
                                                            %)
                                                        </p>
                                                    )}
                                            </td>
                                            <td className="px-4 py-3 text-muted-foreground">
                                                {transaction.type_label}
                                            </td>
                                            <td className="px-4 py-3">
                                                <StatusBadge
                                                    status={transaction.status}
                                                    label={
                                                        transaction.status_label
                                                    }
                                                />
                                            </td>
                                            <td
                                                className={cn(
                                                    'px-4 py-3 text-right font-medium whitespace-nowrap tabular-nums',
                                                    transaction.direction ===
                                                        'credit'
                                                        ? 'text-emerald-600'
                                                        : 'text-foreground',
                                                )}
                                            >
                                                {transaction.direction ===
                                                'credit'
                                                    ? '+'
                                                    : '−'}
                                                {formatMoney(
                                                    transaction.amount_minor,
                                                    transaction.currency_code,
                                                )}
                                            </td>
                                            <td className="px-4 py-3 text-right">
                                                <div className="flex justify-end gap-1">
                                                    {![
                                                        'verified',
                                                        'reconciled',
                                                    ].includes(
                                                        transaction.status,
                                                    ) && (
                                                        <Button
                                                            size="sm"
                                                            variant="ghost"
                                                            onClick={() =>
                                                                router.post(
                                                                    `/transactions/${transaction.id}/verify`,
                                                                    {},
                                                                    {
                                                                        preserveScroll: true,
                                                                    },
                                                                )
                                                            }
                                                        >
                                                            <Check className="size-4" />
                                                            Verify
                                                        </Button>
                                                    )}
                                                    <Button
                                                        asChild
                                                        size="sm"
                                                        variant="ghost"
                                                    >
                                                        <Link
                                                            href={`/transactions/${transaction.id}`}
                                                        >
                                                            View
                                                        </Link>
                                                    </Button>
                                                </div>
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    )}

                    <div className="border-t px-4 py-4">
                        <Pagination links={transactions.links} />
                    </div>
                </div>

                <p className="flex items-center gap-2 text-xs text-muted-foreground">
                    <ArrowLeftRight className="size-3.5" />
                    Transfers are linked pairs and excluded from income and
                    expense reports. Credit card payments do not double-count
                    purchases.
                </p>
            </div>
        </>
    );
}

TransactionsIndex.layout = {
    breadcrumbs: [
        {
            title: 'Transactions',
            href: transactionsIndex(),
        },
    ],
};
