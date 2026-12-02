import { Head, Link, router, useForm } from '@inertiajs/react';
import {
    Banknote,
    CreditCard,
    Landmark,
    Plus,
    TrendingUp,
    Wallet,
} from 'lucide-react';
import { useState } from 'react';
import InputError from '@/components/input-error';
import { EmptyState } from '@/components/finance/empty-state';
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
    DialogTrigger,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { formatMoney } from '@/lib/format';
import { cn } from '@/lib/utils';
import { index, show, store } from '@/routes/accounts';

type AccountRow = {
    id: number;
    name: string;
    institution: string | null;
    type: string;
    type_label: string;
    currency_code: string;
    masked_number: string | null;
    status: string;
    balance_minor: number;
    is_liability: boolean;
    member: string;
    transactions_count: number;
};

type Props = {
    accounts: AccountRow[];
    totals: { assets_minor: number; liabilities_minor: number };
    accountTypes: { value: string; label: string }[];
    members: { value: number; label: string; role: string }[];
    currencies: string[];
    baseCurrency: string;
};

const icons: Record<string, typeof Wallet> = {
    checking: Landmark,
    savings: Wallet,
    credit_card: CreditCard,
    cash: Banknote,
    loan: CreditCard,
    investment: TrendingUp,
    other: Wallet,
};

export default function AccountsIndex({
    accounts,
    totals,
    accountTypes,
    members,
    currencies,
    baseCurrency,
}: Props) {
    const [open, setOpen] = useState(false);
    const form = useForm({
        name: '',
        institution: '',
        type: 'checking',
        currency_code: baseCurrency,
        masked_number: '',
        opening_balance: '',
        opening_balance_date: new Date().toISOString().slice(0, 10),
        member_id: members[0]?.value?.toString() ?? '',
        notes: '',
    });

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

    return (
        <>
            <Head title="Accounts" />

            <div className="flex flex-1 flex-col gap-6 p-4 md:p-6">
                <div className="flex flex-col justify-between gap-4 sm:flex-row sm:items-end">
                    <div>
                        <h1 className="text-2xl font-semibold tracking-tight">
                            Accounts
                        </h1>
                        <p className="mt-1 text-sm text-muted-foreground">
                            Bank accounts, cash, cards, loans and investment
                            accounts. Balances are derived from the ledger.
                        </p>
                    </div>

                    <Dialog open={open} onOpenChange={setOpen}>
                        <DialogTrigger asChild>
                            <Button>
                                <Plus className="size-4" />
                                New account
                            </Button>
                        </DialogTrigger>
                        <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-lg">
                            <DialogHeader>
                                <DialogTitle>Add an account</DialogTitle>
                                <DialogDescription>
                                    Never store internet banking passwords, PINs
                                    or OTPs here.
                                </DialogDescription>
                            </DialogHeader>

                            <form onSubmit={submit} className="space-y-4">
                                <div className="grid gap-2">
                                    <Label htmlFor="name">Account name</Label>
                                    <Input
                                        id="name"
                                        value={form.data.name}
                                        onChange={(event) =>
                                            form.setData(
                                                'name',
                                                event.target.value,
                                            )
                                        }
                                        placeholder="HDFC Salary Account"
                                    />
                                    <InputError message={form.errors.name} />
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
                                            placeholder="HDFC Bank"
                                        />
                                        <InputError
                                            message={form.errors.institution}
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
                                        <InputError
                                            message={form.errors.type}
                                        />
                                    </div>
                                </div>

                                <div className="grid gap-4 sm:grid-cols-2">
                                    <div className="grid gap-2">
                                        <Label htmlFor="currency_code">
                                            Currency
                                        </Label>
                                        <Select
                                            id="currency_code"
                                            value={form.data.currency_code}
                                            onChange={(event) =>
                                                form.setData(
                                                    'currency_code',
                                                    event.target.value,
                                                )
                                            }
                                        >
                                            {currencies.map((currency) => (
                                                <option
                                                    key={currency}
                                                    value={currency}
                                                >
                                                    {currency}
                                                </option>
                                            ))}
                                        </Select>
                                        <InputError
                                            message={form.errors.currency_code}
                                        />
                                    </div>
                                    <div className="grid gap-2">
                                        <Label htmlFor="masked_number">
                                            Masked reference
                                        </Label>
                                        <Input
                                            id="masked_number"
                                            value={form.data.masked_number}
                                            onChange={(event) =>
                                                form.setData(
                                                    'masked_number',
                                                    event.target.value,
                                                )
                                            }
                                            placeholder="•••• 4821"
                                        />
                                    </div>
                                </div>

                                <div className="grid gap-4 sm:grid-cols-2">
                                    <div className="grid gap-2">
                                        <Label htmlFor="opening_balance">
                                            Opening balance
                                        </Label>
                                        <Input
                                            id="opening_balance"
                                            inputMode="decimal"
                                            value={form.data.opening_balance}
                                            onChange={(event) =>
                                                form.setData(
                                                    'opening_balance',
                                                    event.target.value,
                                                )
                                            }
                                            placeholder="0.00"
                                        />
                                        <InputError
                                            message={
                                                form.errors.opening_balance
                                            }
                                        />
                                    </div>
                                    <div className="grid gap-2">
                                        <Label htmlFor="opening_balance_date">
                                            As of
                                        </Label>
                                        <Input
                                            id="opening_balance_date"
                                            type="date"
                                            value={
                                                form.data.opening_balance_date
                                            }
                                            onChange={(event) =>
                                                form.setData(
                                                    'opening_balance_date',
                                                    event.target.value,
                                                )
                                            }
                                        />
                                    </div>
                                </div>

                                <div className="grid gap-2">
                                    <Label htmlFor="member_id">Owner</Label>
                                    <Select
                                        id="member_id"
                                        value={form.data.member_id}
                                        onChange={(event) =>
                                            form.setData(
                                                'member_id',
                                                event.target.value,
                                            )
                                        }
                                    >
                                        {members.map((member) => (
                                            <option
                                                key={member.value}
                                                value={member.value}
                                            >
                                                {member.label} · {member.role}
                                            </option>
                                        ))}
                                    </Select>
                                    <InputError
                                        message={form.errors.member_id}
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
                                        placeholder="Optional internal note"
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
                                        Add account
                                    </Button>
                                </DialogFooter>
                            </form>
                        </DialogContent>
                    </Dialog>
                </div>

                <div className="grid gap-4 sm:grid-cols-3">
                    <StatCard
                        label="Assets"
                        value={formatMoney(totals.assets_minor, baseCurrency)}
                        icon={Wallet}
                        tone="positive"
                    />
                    <StatCard
                        label="Liabilities"
                        value={formatMoney(
                            totals.liabilities_minor,
                            baseCurrency,
                        )}
                        icon={CreditCard}
                        tone="negative"
                    />
                    <StatCard
                        label="Net position"
                        value={formatMoney(
                            totals.assets_minor - totals.liabilities_minor,
                            baseCurrency,
                        )}
                        icon={TrendingUp}
                        tone="accent"
                    />
                </div>

                {accounts.length === 0 ? (
                    <EmptyState
                        icon={Wallet}
                        title="No accounts yet"
                        description="Add your bank account, cash wallet or credit card to start tracking money movement."
                        action={
                            <Button onClick={() => setOpen(true)} size="sm">
                                Add your first account
                            </Button>
                        }
                    />
                ) : (
                    <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                        {accounts.map((account) => {
                            const Icon = icons[account.type] ?? Wallet;

                            return (
                                <div
                                    key={account.id}
                                    className={cn(
                                        'flex flex-col gap-4 rounded-xl border bg-card p-5 shadow-sm transition hover:border-primary/40',
                                        account.status === 'archived' &&
                                            'opacity-60',
                                    )}
                                >
                                    <div className="flex items-start justify-between gap-3">
                                        <div className="flex items-center gap-3">
                                            <span className="flex size-10 items-center justify-center rounded-lg bg-muted">
                                                <Icon className="size-5" />
                                            </span>
                                            <div>
                                                <Link
                                                    href={show({
                                                        account: account.id,
                                                    })}
                                                    className="font-medium hover:underline"
                                                >
                                                    {account.name}
                                                </Link>
                                                <p className="text-xs text-muted-foreground">
                                                    {account.institution ??
                                                        account.type_label}
                                                    {account.masked_number
                                                        ? ` · ${account.masked_number}`
                                                        : ''}
                                                </p>
                                            </div>
                                        </div>
                                        {account.status === 'archived' && (
                                            <Badge variant="outline">
                                                Archived
                                            </Badge>
                                        )}
                                    </div>

                                    <div>
                                        <p className="text-xs text-muted-foreground">
                                            {account.is_liability
                                                ? 'Amount owed'
                                                : 'Current balance'}
                                        </p>
                                        <p
                                            className={cn(
                                                'text-2xl font-semibold tabular-nums',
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
                                    </div>

                                    <div className="flex items-center justify-between text-xs text-muted-foreground">
                                        <span>{account.member}</span>
                                        <span>
                                            {account.transactions_count}{' '}
                                            transaction(s)
                                        </span>
                                    </div>

                                    <div className="flex gap-2">
                                        <Button
                                            asChild
                                            variant="outline"
                                            size="sm"
                                            className="flex-1"
                                        >
                                            <Link
                                                href={show({
                                                    account: account.id,
                                                })}
                                            >
                                                View ledger
                                            </Link>
                                        </Button>
                                        <Button
                                            variant="ghost"
                                            size="sm"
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
                            );
                        })}
                    </div>
                )}
            </div>
        </>
    );
}

AccountsIndex.layout = {
    breadcrumbs: [
        {
            title: 'Accounts',
            href: index(),
        },
    ],
};
