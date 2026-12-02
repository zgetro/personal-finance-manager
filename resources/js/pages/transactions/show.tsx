import { Head, Link, router, useForm } from '@inertiajs/react';
import {
    ArrowLeft,
    Check,
    History,
    ShieldCheck,
    Sparkles,
    Trash2,
    X,
} from 'lucide-react';
import InputError from '@/components/input-error';
import { Select, Textarea } from '@/components/finance/form-controls';
import { StatusBadge } from '@/components/finance/status-badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { formatMoney } from '@/lib/format';
import { cn } from '@/lib/utils';
import { index as transactionsIndex } from '@/routes/transactions';

type Transaction = {
    id: number;
    date: string;
    date_iso: string;
    value_date: string | null;
    description: string;
    merchant: string | null;
    amount_minor: number;
    base_amount_minor: number | null;
    currency_code: string;
    direction: string;
    type: string;
    type_label: string;
    status: string;
    status_label: string;
    category: string;
    category_id: number | null;
    suggested_category: string | null;
    suggestion_confidence: number | null;
    suggestion_source: string | null;
    account: { id: number; name: string; currency_code: string };
    member: string;
    notes: string | null;
    reference: string | null;
    verified_by: string | null;
    verified_at: string | null;
    created_by: string | null;
    created_at: string;
    transfer_group: string | null;
    splits: {
        id: number;
        category: string;
        description: string | null;
        amount_minor: number;
    }[];
};

type HistoryRow = {
    id: number;
    action: string;
    user: string;
    at: string;
    old: Record<string, unknown> | null;
    new: Record<string, unknown> | null;
};

type Props = {
    transaction: Transaction;
    history: HistoryRow[];
    categories: { id: number; name: string; type: string; color: string }[];
};

export default function TransactionShow({
    transaction,
    history,
    categories,
}: Props) {
    const form = useForm({
        category_id: transaction.category_id?.toString() ?? '',
        type: transaction.type,
        description: transaction.description,
        merchant: transaction.merchant ?? '',
        amount: (transaction.amount_minor / 100).toFixed(2),
        direction: transaction.direction,
        transaction_date: transaction.date_iso,
        notes: transaction.notes ?? '',
    });

    const submit = (event: React.FormEvent) => {
        event.preventDefault();
        form.patch(`/transactions/${transaction.id}`, {
            preserveScroll: true,
        });
    };

    return (
        <>
            <Head title={transaction.description} />

            <div className="flex flex-1 flex-col gap-6 p-4 md:p-6">
                <div className="flex flex-col justify-between gap-4 sm:flex-row sm:items-start">
                    <div className="flex items-start gap-3">
                        <Button asChild variant="ghost" size="icon">
                            <Link href={transactionsIndex()}>
                                <ArrowLeft className="size-4" />
                            </Link>
                        </Button>
                        <div>
                            <div className="flex flex-wrap items-center gap-2">
                                <h1 className="text-2xl font-semibold tracking-tight">
                                    {transaction.description}
                                </h1>
                                <StatusBadge
                                    status={transaction.status}
                                    label={transaction.status_label}
                                />
                            </div>
                            <p className="mt-1 text-sm text-muted-foreground">
                                {transaction.date} · {transaction.account.name}{' '}
                                · {transaction.member} ·{' '}
                                {transaction.type_label}
                            </p>
                        </div>
                    </div>

                    <div className="flex flex-wrap gap-2">
                        {!['verified', 'reconciled'].includes(
                            transaction.status,
                        ) && (
                            <>
                                <Button
                                    variant="outline"
                                    onClick={() =>
                                        router.post(
                                            `/transactions/${transaction.id}/reject`,
                                            {},
                                            { preserveScroll: true },
                                        )
                                    }
                                >
                                    <X className="size-4" />
                                    Reject
                                </Button>
                                <Button
                                    onClick={() =>
                                        router.post(
                                            `/transactions/${transaction.id}/verify`,
                                            {},
                                            { preserveScroll: true },
                                        )
                                    }
                                >
                                    <Check className="size-4" />
                                    Verify
                                </Button>
                            </>
                        )}
                        <Button
                            variant="ghost"
                            className="text-rose-600 hover:text-rose-700"
                            onClick={() => {
                                if (
                                    window.confirm(
                                        'Delete this transaction? The audit trail will record the deletion.',
                                    )
                                ) {
                                    router.delete(
                                        `/transactions/${transaction.id}`,
                                    );
                                }
                            }}
                        >
                            <Trash2 className="size-4" />
                        </Button>
                    </div>
                </div>

                <div className="grid gap-4 lg:grid-cols-3">
                    <div className="rounded-xl border bg-card p-5 shadow-sm">
                        <p className="text-sm text-muted-foreground">Amount</p>
                        <p
                            className={cn(
                                'mt-1 text-3xl font-semibold tabular-nums',
                                transaction.direction === 'credit'
                                    ? 'text-emerald-600'
                                    : 'text-foreground',
                            )}
                        >
                            {transaction.direction === 'credit' ? '+' : '−'}
                            {formatMoney(
                                transaction.amount_minor,
                                transaction.currency_code,
                            )}
                        </p>
                        {transaction.currency_code !== 'INR' && (
                            <p className="mt-1 text-xs text-muted-foreground">
                                Base amount:{' '}
                                {formatMoney(
                                    transaction.base_amount_minor ?? 0,
                                    'INR',
                                )}
                            </p>
                        )}
                        <dl className="mt-5 space-y-2 text-sm">
                            <div className="flex justify-between gap-3">
                                <dt className="text-muted-foreground">
                                    Direction
                                </dt>
                                <dd className="capitalize">
                                    {transaction.direction === 'credit'
                                        ? 'Money in'
                                        : 'Money out'}
                                </dd>
                            </div>
                            <div className="flex justify-between gap-3">
                                <dt className="text-muted-foreground">
                                    Reference
                                </dt>
                                <dd>{transaction.reference ?? '—'}</dd>
                            </div>
                            <div className="flex justify-between gap-3">
                                <dt className="text-muted-foreground">
                                    Created
                                </dt>
                                <dd>{transaction.created_at}</dd>
                            </div>
                            <div className="flex justify-between gap-3">
                                <dt className="text-muted-foreground">
                                    Verified
                                </dt>
                                <dd>
                                    {transaction.verified_at
                                        ? `${transaction.verified_at} · ${transaction.verified_by}`
                                        : 'Not verified'}
                                </dd>
                            </div>
                        </dl>
                    </div>

                    <div className="space-y-4 lg:col-span-2">
                        {(transaction.suggestion_source ||
                            transaction.suggested_category) && (
                            <div className="flex items-start gap-3 rounded-xl border border-indigo-200 bg-indigo-50 p-4 text-sm text-indigo-900 dark:border-indigo-900 dark:bg-indigo-950/50 dark:text-indigo-200">
                                <Sparkles className="mt-0.5 size-4 shrink-0" />
                                <div>
                                    <p className="font-medium">
                                        Suggestion explanation
                                    </p>
                                    <p className="mt-1 text-indigo-800/90 dark:text-indigo-300">
                                        {transaction.suggested_category
                                            ? `Suggested category: ${transaction.suggested_category}. `
                                            : ''}
                                        {transaction.suggestion_source
                                            ? `Source: ${transaction.suggestion_source.replace('_', ' ')}`
                                            : ''}
                                        {transaction.suggestion_confidence
                                            ? ` · Confidence ${transaction.suggestion_confidence}%`
                                            : ''}
                                        . AI or keyword suggestions are never
                                        posted automatically — verify to accept.
                                    </p>
                                </div>
                            </div>
                        )}

                        <form
                            onSubmit={submit}
                            className="rounded-xl border bg-card p-5 shadow-sm"
                        >
                            <h2 className="font-semibold">
                                Edit transaction
                            </h2>
                            <p className="text-sm text-muted-foreground">
                                Corrections create an audit event and preserve
                                the previous values.
                            </p>

                            <div className="mt-4 grid gap-4 sm:grid-cols-2">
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
                                    />
                                    <InputError
                                        message={form.errors.description}
                                    />
                                </div>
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
                                    <Label htmlFor="amount">Amount</Label>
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
                                        value={form.data.transaction_date}
                                        onChange={(event) =>
                                            form.setData(
                                                'transaction_date',
                                                event.target.value,
                                            )
                                        }
                                    />
                                    <InputError
                                        message={form.errors.transaction_date}
                                    />
                                </div>
                                <div className="grid gap-2">
                                    <Label htmlFor="category_id">
                                        Category
                                    </Label>
                                    <Select
                                        id="category_id"
                                        value={form.data.category_id}
                                        onChange={(event) =>
                                            form.setData(
                                                'category_id',
                                                event.target.value,
                                            )
                                        }
                                    >
                                        <option value="">Uncategorised</option>
                                        {categories.map((category) => (
                                            <option
                                                key={category.id}
                                                value={category.id}
                                            >
                                                {category.name}
                                            </option>
                                        ))}
                                    </Select>
                                </div>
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
                                        <option value="income">Income</option>
                                        <option value="expense">
                                            Expense
                                        </option>
                                        <option value="transfer">
                                            Transfer
                                        </option>
                                        <option value="refund">Refund</option>
                                        <option value="fee">Bank fee</option>
                                        <option value="interest">
                                            Interest
                                        </option>
                                        <option value="investment">
                                            Investment
                                        </option>
                                        <option value="loan_payment">
                                            Loan payment
                                        </option>
                                        <option value="adjustment">
                                            Adjustment
                                        </option>
                                        <option value="other">Other</option>
                                    </Select>
                                </div>
                                <div className="grid gap-2">
                                    <Label htmlFor="direction">
                                        Direction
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
                                        <option value="debit">Money out</option>
                                        <option value="credit">
                                            Money in
                                        </option>
                                    </Select>
                                </div>
                                <div className="grid gap-2 sm:col-span-2">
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
                            </div>

                            <div className="mt-4 flex justify-end">
                                <Button
                                    type="submit"
                                    disabled={form.processing}
                                >
                                    Save changes
                                </Button>
                            </div>
                        </form>
                    </div>
                </div>

                <div className="grid gap-4 lg:grid-cols-3">
                    <section className="rounded-xl border bg-card p-5 shadow-sm lg:col-span-2">
                        <h2 className="flex items-center gap-2 font-semibold">
                            <History className="size-4" />
                            Audit history
                        </h2>
                        <p className="text-sm text-muted-foreground">
                            Every verified change is recorded with the prior
                            value.
                        </p>

                        {history.length === 0 ? (
                            <p className="mt-4 text-sm text-muted-foreground">
                                No audit events yet.
                            </p>
                        ) : (
                            <ol className="mt-5 space-y-4 border-l pl-5">
                                {history.map((entry) => (
                                    <li
                                        key={entry.id}
                                        className="relative text-sm"
                                    >
                                        <span className="absolute top-1.5 -left-[1.4rem] size-2.5 rounded-full border-2 border-background bg-primary" />
                                        <p className="font-medium">
                                            {entry.action
                                                .replace('transaction.', '')
                                                .replace(/_/g, ' ')}
                                        </p>
                                        <p className="text-xs text-muted-foreground">
                                            {entry.at} · {entry.user}
                                        </p>
                                        {entry.new && (
                                            <p className="mt-1 text-xs text-muted-foreground">
                                                {Object.entries(entry.new)
                                                    .map(
                                                        ([key, value]) =>
                                                            `${key}: ${String(value)}`,
                                                    )
                                                    .join(' · ')}
                                            </p>
                                        )}
                                    </li>
                                ))}
                            </ol>
                        )}
                    </section>

                    <section className="rounded-xl border bg-card p-5 shadow-sm">
                        <h2 className="flex items-center gap-2 font-semibold">
                            <ShieldCheck className="size-4" />
                            Integrity notes
                        </h2>
                        <ul className="mt-4 space-y-3 text-sm text-muted-foreground">
                            <li>
                                Original statement files and raw rows are kept
                                separately from corrected ledger values.
                            </li>
                            <li>
                                Transfers are linked pairs and excluded from
                                income/expense reports.
                            </li>
                            <li>
                                Category suggestions show their source and
                                confidence.
                            </li>
                            <li>
                                Deleting a transaction creates an audit event
                                before removal.
                            </li>
                        </ul>
                    </section>
                </div>
            </div>
        </>
    );
}

TransactionShow.layout = {
    breadcrumbs: [
        {
            title: 'Transactions',
            href: transactionsIndex(),
        },
    ],
};
