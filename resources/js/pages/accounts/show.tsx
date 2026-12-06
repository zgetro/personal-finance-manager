import { Head, Link, router, useForm } from '@inertiajs/react';
import { ArrowLeft, Landmark, Pencil, Receipt } from 'lucide-react';
import { useState } from 'react';
import InputError from '@/components/input-error';
import { EmptyState } from '@/components/finance/empty-state';
import { Select, Textarea } from '@/components/finance/form-controls';
import { Pagination } from '@/components/finance/pagination';
import { StatusBadge } from '@/components/finance/status-badge';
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
import { formatMoney } from '@/lib/format';
import { cn } from '@/lib/utils';
import { index } from '@/routes/accounts';
import { index as transactionsIndex } from '@/routes/transactions';

type AccountOwner = {
    id: number;
    name: string;
    initials: string;
    role: string;
    is_primary: boolean;
};

type Account = {
    id: number;
    name: string;
    institution: string | null;
    type: string;
    type_label: string;
    currency_code: string;
    masked_number: string | null;
    last4: string | null;
    status: string;
    opening_balance_minor: number;
    opening_balance_date: string | null;
    balance_minor: number;
    is_liability: boolean;
    member: string;
    member_id: number;
    owners: AccountOwner[];
    owners_label: string;
    is_joint: boolean;
    can_manage_owners: boolean;
    notes: string | null;
};

type TransactionRow = {
    id: number;
    date: string;
    description: string;
    category: string;
    color: string;
    amount_minor: number;
    direction: string;
    type: string;
    status: string;
    status_label: string;
};

type Paginator = {
    data: TransactionRow[];
    links: { url: string | null; label: string; active: boolean }[];
};

type Props = {
    account: Account;
    transactions: Paginator;
    accountTypes: { value: string; label: string }[];
    members: { value: number; label: string; role: string }[];
};

export default function AccountShow({
    account,
    transactions,
    accountTypes,
    members,
}: Props) {
    const [editOpen, setEditOpen] = useState(false);
    const form = useForm({
        name: account.name,
        institution: account.institution ?? '',
        type: account.type,
        currency_code: account.currency_code,
        masked_number: account.masked_number ?? '',
        member_id: account.member_id.toString(),
        holder_ids: account.owners
            .filter((owner) => !owner.is_primary)
            .map((owner) => owner.id.toString()),
        notes: account.notes ?? '',
    });

    const toggleJointOwner = (memberId: number) => {
        const value = memberId.toString();

        form.setData(
            'holder_ids',
            form.data.holder_ids.includes(value)
                ? form.data.holder_ids.filter((id) => id !== value)
                : [...form.data.holder_ids, value],
        );
    };

    const setPrimaryOwner = (memberId: string) => {
        form.setData('member_id', memberId);
        form.setData(
            'holder_ids',
            form.data.holder_ids.filter((id) => id !== memberId),
        );
    };

    const submit = (event: React.FormEvent) => {
        event.preventDefault();
        form.patch(`/accounts/${account.id}`, {
            preserveScroll: true,
            onSuccess: () => setEditOpen(false),
        });
    };

    return (
        <>
            <Head title={account.name} />

            <div className="flex flex-1 flex-col gap-6 p-4 md:p-6">
                <div className="flex flex-col justify-between gap-4 sm:flex-row sm:items-start">
                    <div className="flex items-start gap-3">
                        <Button asChild variant="ghost" size="icon">
                            <Link href={index()}>
                                <ArrowLeft className="size-4" />
                            </Link>
                        </Button>
                        <div>
                            <div className="flex flex-wrap items-center gap-2">
                                <h1 className="text-2xl font-semibold tracking-tight">
                                    {account.name}
                                </h1>
                                <Badge variant="outline">
                                    {account.type_label}
                                </Badge>
                                {account.last4 && (
                                    <Badge
                                        variant="outline"
                                        className="font-mono text-[10px] tracking-wide"
                                    >
                                        •••• {account.last4}
                                    </Badge>
                                )}
                                {account.is_joint && (
                                    <Badge variant="secondary">Joint</Badge>
                                )}
                                {account.status === 'archived' && (
                                    <Badge variant="secondary">Archived</Badge>
                                )}
                            </div>
                            <p className="mt-1 text-sm text-muted-foreground">
                                {account.institution ?? 'Manual account'} ·
                                Owners: {account.owners_label}
                            </p>
                        </div>
                    </div>

                    <div className="flex gap-2">
                        <Dialog open={editOpen} onOpenChange={setEditOpen}>
                            <DialogTrigger asChild>
                                <Button variant="outline">
                                    <Pencil className="size-4" />
                                    Edit
                                </Button>
                            </DialogTrigger>
                            <DialogContent className="sm:max-w-lg">
                                <DialogHeader>
                                    <DialogTitle>Edit account</DialogTitle>
                                    <DialogDescription>
                                        Historical transactions keep their
                                        original values.
                                    </DialogDescription>
                                </DialogHeader>
                                <form onSubmit={submit} className="space-y-4">
                                    <div className="grid gap-2">
                                        <Label htmlFor="name">Name</Label>
                                        <Input
                                            id="name"
                                            value={form.data.name}
                                            onChange={(event) =>
                                                form.setData(
                                                    'name',
                                                    event.target.value,
                                                )
                                            }
                                        />
                                        <InputError
                                            message={form.errors.name}
                                        />
                                    </div>
                                    <div className="grid gap-4 sm:grid-cols-2">
                                        <div className="grid gap-2">
                                            <Label htmlFor="institution">
                                                Institution
                                            </Label>
                                            <Input
                                                id="institution"
                                                value={form.data.institution}
                                                onChange={(event) =>
                                                    form.setData(
                                                        'institution',
                                                        event.target.value,
                                                    )
                                                }
                                            />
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
                                                {accountTypes.map((type) => (
                                                    <option
                                                        key={type.value}
                                                        value={type.value}
                                                    >
                                                        {type.label}
                                                    </option>
                                                ))}
                                            </Select>
                                        </div>
                                    </div>
                                    <div className="grid gap-2">
                                        <Label htmlFor="edit-masked_number">
                                            Account number (last 4 digits)
                                        </Label>
                                        <Input
                                            id="edit-masked_number"
                                            inputMode="numeric"
                                            value={form.data.masked_number}
                                            onChange={(event) =>
                                                form.setData(
                                                    'masked_number',
                                                    event.target.value,
                                                )
                                            }
                                            placeholder="4821"
                                        />
                                        <InputError
                                            message={form.errors.masked_number}
                                        />
                                    </div>

                                    {account.can_manage_owners ? (
                                        <>
                                            <div className="grid gap-2">
                                                <Label htmlFor="edit-member_id">
                                                    Primary owner
                                                </Label>
                                                <Select
                                                    id="edit-member_id"
                                                    value={form.data.member_id}
                                                    onChange={(event) =>
                                                        setPrimaryOwner(
                                                            event.target.value,
                                                        )
                                                    }
                                                >
                                                    {members.map((member) => (
                                                        <option
                                                            key={member.value}
                                                            value={member.value}
                                                        >
                                                            {member.label} ·{' '}
                                                            {member.role}
                                                        </option>
                                                    ))}
                                                </Select>
                                                <InputError
                                                    message={
                                                        form.errors.member_id
                                                    }
                                                />
                                            </div>

                                            {members.length > 1 && (
                                                <div className="grid gap-2">
                                                    <Label>
                                                        Joint owners
                                                    </Label>
                                                    <div className="flex flex-wrap gap-2">
                                                        {members
                                                            .filter(
                                                                (member) =>
                                                                    member.value.toString() !==
                                                                    form.data
                                                                        .member_id,
                                                            )
                                                            .map((member) => {
                                                                const selected =
                                                                    form.data.holder_ids.includes(
                                                                        member.value.toString(),
                                                                    );

                                                                return (
                                                                    <button
                                                                        key={
                                                                            member.value
                                                                        }
                                                                        type="button"
                                                                        onClick={() =>
                                                                            toggleJointOwner(
                                                                                member.value,
                                                                            )
                                                                        }
                                                                        className={cn(
                                                                            'rounded-full border px-3 py-1 text-xs transition',
                                                                            selected
                                                                                ? 'border-primary bg-primary text-primary-foreground'
                                                                                : 'bg-background hover:border-primary/40',
                                                                        )}
                                                                    >
                                                                        {
                                                                            member.label
                                                                        }
                                                                    </button>
                                                                );
                                                            })}
                                                    </div>
                                                </div>
                                            )}
                                        </>
                                    ) : (
                                        <p className="rounded-lg bg-muted/60 p-3 text-xs text-muted-foreground">
                                            Only the primary owner can change
                                            account access.
                                        </p>
                                    )}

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
                                            onClick={() => setEditOpen(false)}
                                        >
                                            Cancel
                                        </Button>
                                        <Button
                                            type="submit"
                                            disabled={form.processing}
                                        >
                                            Save changes
                                        </Button>
                                    </DialogFooter>
                                </form>
                            </DialogContent>
                        </Dialog>

                        <Button
                            variant="outline"
                            onClick={() =>
                                router.patch(
                                    `/accounts/${account.id}/archive`,
                                    {},
                                    { preserveScroll: true },
                                )
                            }
                        >
                            {account.status === 'archived'
                                ? 'Restore'
                                : 'Archive'}
                        </Button>
                    </div>
                </div>

                <div className="grid gap-4 md:grid-cols-3">
                    <div className="rounded-xl border bg-card p-5 shadow-sm md:col-span-1">
                        <p className="text-sm text-muted-foreground">
                            {account.is_liability
                                ? 'Outstanding balance'
                                : 'Current balance'}
                        </p>
                        <p
                            className={cn(
                                'mt-1 text-3xl font-semibold tabular-nums',
                                account.is_liability &&
                                    account.balance_minor > 0 &&
                                    'text-rose-600',
                            )}
                        >
                            {formatMoney(
                                account.balance_minor,
                                account.currency_code,
                            )}
                        </p>
                        <p className="mt-2 text-xs text-muted-foreground">
                            Opening{' '}
                            {formatMoney(
                                account.opening_balance_minor,
                                account.currency_code,
                            )}
                            {account.opening_balance_date
                                ? ` as of ${account.opening_balance_date}`
                                : ''}
                        </p>
                    </div>

                    <div className="rounded-xl border bg-card p-5 shadow-sm md:col-span-2">
                        <div className="flex items-center gap-2 text-sm font-medium">
                            <Landmark className="size-4" />
                            Account details
                        </div>
                        <dl className="mt-4 grid gap-3 text-sm sm:grid-cols-2">
                            <div>
                                <dt className="text-muted-foreground">
                                    Currency
                                </dt>
                                <dd>{account.currency_code}</dd>
                            </div>
                            <div>
                                <dt className="text-muted-foreground">
                                    Owners
                                </dt>
                                <dd className="mt-1 space-y-1">
                                    {account.owners.map((owner) => (
                                        <span
                                            key={owner.id}
                                            className="flex items-center gap-2"
                                        >
                                            <span className="flex size-5 items-center justify-center rounded-full bg-muted text-[9px] font-semibold">
                                                {owner.initials}
                                            </span>
                                            <span>{owner.name}</span>
                                            <Badge
                                                variant={
                                                    owner.is_primary
                                                        ? 'secondary'
                                                        : 'outline'
                                                }
                                                className="text-[10px] capitalize"
                                            >
                                                {owner.role}
                                            </Badge>
                                        </span>
                                    ))}
                                </dd>
                            </div>
                            <div>
                                <dt className="text-muted-foreground">
                                    Account number
                                </dt>
                                <dd className="font-mono">
                                    {account.last4
                                        ? `•••• ${account.last4}`
                                        : '—'}
                                </dd>
                            </div>
                            <div>
                                <dt className="text-muted-foreground">
                                    Status
                                </dt>
                                <dd className="capitalize">{account.status}</dd>
                            </div>
                        </dl>
                        {account.notes && (
                            <p className="mt-4 rounded-lg bg-muted/60 p-3 text-sm text-muted-foreground">
                                {account.notes}
                            </p>
                        )}
                    </div>
                </div>

                <section className="rounded-xl border bg-card shadow-sm">
                    <div className="flex flex-wrap items-center justify-between gap-3 border-b px-5 py-4">
                        <div>
                            <h2 className="font-semibold">Ledger</h2>
                            <p className="text-sm text-muted-foreground">
                                Every transaction that affects this balance
                            </p>
                        </div>
                        <Button asChild variant="outline" size="sm">
                            <Link
                                href={transactionsIndex({
                                    query: { account_id: account.id },
                                })}
                            >
                                Open in transaction list
                            </Link>
                        </Button>
                    </div>

                    {transactions.data.length === 0 ? (
                        <div className="p-5">
                            <EmptyState
                                icon={Receipt}
                                title="No transactions in this account"
                                description="Import a statement or add a manual transaction to populate the ledger."
                            />
                        </div>
                    ) : (
                        <>
                            <div className="divide-y">
                                {transactions.data.map((transaction) => (
                                    <Link
                                        key={transaction.id}
                                        href={`/transactions/${transaction.id}`}
                                        className="flex items-center gap-4 px-5 py-3 transition hover:bg-muted/40"
                                    >
                                        <span
                                            className="flex size-9 shrink-0 items-center justify-center rounded-full text-xs font-semibold text-white"
                                            style={{
                                                backgroundColor:
                                                    transaction.color,
                                            }}
                                        >
                                            {transaction.category.charAt(0)}
                                        </span>
                                        <div className="min-w-0 flex-1">
                                            <p className="truncate text-sm font-medium">
                                                {transaction.description}
                                            </p>
                                            <p className="text-xs text-muted-foreground">
                                                {transaction.date} ·{' '}
                                                {transaction.category}
                                            </p>
                                        </div>
                                        <StatusBadge
                                            status={transaction.status}
                                            label={transaction.status_label}
                                        />
                                        <span className="w-28 text-right text-sm font-medium tabular-nums">
                                            {transaction.direction === 'credit'
                                                ? '+'
                                                : '−'}
                                            {formatMoney(
                                                transaction.amount_minor,
                                                account.currency_code,
                                            )}
                                        </span>
                                    </Link>
                                ))}
                            </div>
                            <div className="border-t px-5 py-4">
                                <Pagination links={transactions.links} />
                            </div>
                        </>
                    )}
                </section>
            </div>
        </>
    );
}

AccountShow.layout = {
    breadcrumbs: [
        {
            title: 'Accounts',
            href: index(),
        },
    ],
};
