import { Head, router } from '@inertiajs/react';
import {
    ArrowDownRight,
    ArrowUpRight,
    ChevronDown,
    Download,
    Landmark,
    PieChart,
    Receipt,
    TrendingUp,
    Users,
    Wallet,
} from 'lucide-react';
import { MemberCashFlowChart } from '@/components/finance/member-cash-flow-chart';
import { ProgressBar } from '@/components/finance/progress-bar';
import { StatCard } from '@/components/finance/stat-card';
import { Select } from '@/components/finance/form-controls';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuCheckboxItem,
    DropdownMenuContent,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { formatCompactMoney, formatMoney, percentChange } from '@/lib/format';
import { cn } from '@/lib/utils';
import { exportMethod, index } from '@/routes/reports';

type Summary = {
    income_minor: number;
    expenses_minor: number;
    net_minor: number;
    transaction_count: number;
    previous: {
        income_minor: number;
        expenses_minor: number;
        net_minor: number;
        transaction_count: number;
    };
    currency_code: string;
};

type CategoryRow = {
    name: string;
    color: string;
    amount_minor: number;
    share: number;
};

type MemberRow = {
    value: number;
    label: string;
    role: string;
    currency_code: string;
};

type AccountRow = {
    id: number;
    name: string;
    type: string;
    institution: string | null;
    currency_code: string;
    last4: string | null;
    balance_minor: number;
    is_liability: boolean;
    member: string;
    owners: string[];
};

type BudgetRow = {
    id: number;
    name: string;
    amount_minor: number;
    spent_minor: number;
    base_amount_minor: number;
    base_spent_minor: number;
    currency_code: string;
    percent: number;
    period: string;
};

type CurrencyTransactionRow = {
    member: string;
    currency_code: string;
    original_total_minor: number;
    base_total_minor: number;
    transaction_count: number;
    exchange_rate: number;
};

type CurrencyHoldingRow = {
    currency_code: string;
    accounts_minor: number;
    investments_minor: number;
    base_total_minor: number;
    exchange_rate: number;
};

type SeriesMember = {
    id: number;
    name: string;
    income_minor: number;
    expenses_minor: number;
};

type Props = {
    period: { from: string; to: string; label: string };
    members: MemberRow[];
    selectedMembers: number[];
    summary: Summary;
    expensesByCategory: CategoryRow[];
    incomeByCategory: CategoryRow[];
    series: {
        label: string;
        income_minor: number;
        expenses_minor: number;
        members: SeriesMember[];
    }[];
    netWorth: {
        assets_minor: number;
        liabilities_minor: number;
        investments_minor: number;
        net_worth_minor: number;
    };
    accounts: AccountRow[];
    budgets: BudgetRow[];
    topMerchants: { merchant: string; amount_minor: number }[];
    currency: string;
    currencyBreakdown: {
        transactions: CurrencyTransactionRow[];
        holdings: CurrencyHoldingRow[];
    };
    conversionMeta: {
        base_currency: string;
        plugin_enabled: boolean;
        last_updated_at: string | null;
    };
    conversionNote: string;
};

const presets = [
    { value: 'this_month', label: 'This month' },
    { value: 'last_month', label: 'Last month' },
    { value: 'last_3_months', label: 'Last 3 months' },
    { value: 'last_6_months', label: 'Last 6 months' },
    { value: 'this_year', label: 'This year' },
    { value: 'financial_year', label: 'Financial year' },
];

function MemberFilter({
    members,
    selected,
    preset,
}: {
    members: MemberRow[];
    selected: number[];
    preset: string;
}) {
    const selectedSet = new Set(selected);
    const allSelected =
        selected.length === 0 || members.every((m) => selectedSet.has(m.value));
    const label = allSelected
        ? 'All members'
        : selected.length === 1
          ? (members.find((m) => selectedSet.has(m.value))?.label ?? '1 member')
          : `${selected.length} members`;

    const apply = (next: number[]) => {
        const complete = members.every((m) => next.includes(m.value));

        router.get(
            index().url,
            {
                preset,
                ...(complete || next.length === 0 ? {} : { members: next }),
            },
            { preserveState: true, preserveScroll: true },
        );
    };

    const toggle = (member: MemberRow) => {
        const current = allSelected
            ? members.map((m) => m.value)
            : selected.filter((id) => selectedSet.has(id));

        apply(
            current.includes(member.value)
                ? current.filter((id) => id !== member.value)
                : [...current, member.value],
        );
    };

    return (
        <DropdownMenu>
            <DropdownMenuTrigger asChild>
                <Button variant="outline" type="button">
                    <Users className="size-4" />
                    {label}
                    <ChevronDown className="size-4 opacity-60" />
                </Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end" className="w-56">
                <DropdownMenuLabel>Filter by member</DropdownMenuLabel>
                <DropdownMenuSeparator />
                <DropdownMenuCheckboxItem
                    checked={allSelected}
                    onSelect={(event) => event.preventDefault()}
                    onCheckedChange={() => apply([])}
                >
                    All members
                </DropdownMenuCheckboxItem>
                <DropdownMenuSeparator />
                {members.map((member) => (
                    <DropdownMenuCheckboxItem
                        key={member.value}
                        checked={allSelected || selectedSet.has(member.value)}
                        onSelect={(event) => event.preventDefault()}
                        onCheckedChange={() => toggle(member)}
                    >
                        <span className="flex min-w-0 flex-col">
                            <span className="truncate">{member.label}</span>
                            <span className="text-xs text-muted-foreground">
                                {member.role}
                            </span>
                        </span>
                    </DropdownMenuCheckboxItem>
                ))}
            </DropdownMenuContent>
        </DropdownMenu>
    );
}

function Trend({ current, previous }: { current: number; previous: number }) {
    const change = percentChange(current, previous);

    if (change === null) {
        return null;
    }

    const positive = change >= 0;

    return (
        <span
            className={cn(
                'inline-flex items-center gap-0.5 text-xs font-medium',
                positive ? 'text-emerald-600' : 'text-rose-600',
            )}
        >
            {positive ? (
                <ArrowUpRight className="size-3" />
            ) : (
                <ArrowDownRight className="size-3" />
            )}
            {Math.abs(change)}% vs previous
        </span>
    );
}

export default function ReportsIndex({
    period,
    members,
    selectedMembers,
    summary,
    expensesByCategory,
    incomeByCategory,
    series,
    netWorth,
    accounts,
    budgets,
    topMerchants,
    currency,
    currencyBreakdown,
    conversionMeta,
    conversionNote,
}: Props) {
    const totalExpenses = expensesByCategory.reduce(
        (total, row) => total + row.amount_minor,
        0,
    );

    const activePreset =
        presets.find((preset) => preset.label === period.label)?.value ??
        'this_month';

    const selectedSet = new Set(selectedMembers);
    const allSelected =
        selectedMembers.length === 0 ||
        members.every((member) => selectedSet.has(member.value));
    const scopeLabel = allSelected
        ? 'all household members'
        : members
              .filter((member) => selectedSet.has(member.value))
              .map((member) => member.label)
              .join(', ');

    const exportParams = new URLSearchParams({ preset: activePreset });
    if (!allSelected) {
        selectedMembers.forEach((id) =>
            exportParams.append('members[]', `${id}`),
        );
    }

    return (
        <>
            <Head title="Reports" />

            <div className="flex flex-1 flex-col gap-6 p-4 md:p-6">
                <div className="flex flex-col justify-between gap-4 sm:flex-row sm:items-end">
                    <div>
                        <h1 className="text-2xl font-semibold tracking-tight">
                            Reports
                        </h1>
                        <p className="mt-1 text-sm text-muted-foreground">
                            {period.label} · {period.from} to {period.to} ·{' '}
                            {allSelected ? 'All members' : scopeLabel}
                        </p>
                    </div>

                    <div className="flex flex-wrap items-center gap-2">
                        <Select
                            className="w-auto"
                            value={activePreset}
                            onChange={(event) =>
                                router.get(
                                    index().url,
                                    {
                                        preset: event.target.value,
                                        ...(allSelected
                                            ? {}
                                            : { members: selectedMembers }),
                                    },
                                    {
                                        preserveState: true,
                                        preserveScroll: true,
                                    },
                                )
                            }
                        >
                            {presets.map((preset) => (
                                <option key={preset.value} value={preset.value}>
                                    {preset.label}
                                </option>
                            ))}
                        </Select>
                        <MemberFilter
                            members={members}
                            selected={selectedMembers}
                            preset={activePreset}
                        />
                        <Button asChild variant="outline">
                            <a
                                href={`${exportMethod().url}?${exportParams.toString()}`}
                            >
                                <Download className="size-4" />
                                Export CSV
                            </a>
                        </Button>
                    </div>
                </div>

                <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                    <StatCard
                        label="Income"
                        value={formatMoney(summary.income_minor, currency)}
                        hint={
                            <Trend
                                current={summary.income_minor}
                                previous={summary.previous.income_minor}
                            />
                        }
                        icon={ArrowUpRight}
                        tone="positive"
                    />
                    <StatCard
                        label="Expenses"
                        value={formatMoney(summary.expenses_minor, currency)}
                        hint={
                            <Trend
                                current={summary.expenses_minor}
                                previous={summary.previous.expenses_minor}
                            />
                        }
                        icon={Receipt}
                        tone="negative"
                    />
                    <StatCard
                        label="Net cash flow"
                        value={formatMoney(summary.net_minor, currency)}
                        hint={`${summary.transaction_count} settled transaction(s)`}
                        icon={TrendingUp}
                        tone={summary.net_minor >= 0 ? 'positive' : 'negative'}
                    />
                    <StatCard
                        label="Net worth"
                        value={formatMoney(netWorth.net_worth_minor, currency)}
                        hint="Assets + investments − liabilities"
                        icon={Wallet}
                        tone="accent"
                    />
                </div>

                <div className="grid gap-6 xl:grid-cols-3">
                    <section className="rounded-xl border bg-card p-5 shadow-sm xl:col-span-2">
                        <h2 className="flex items-center gap-2 font-semibold">
                            <TrendingUp className="size-4" />
                            Monthly cash flow
                        </h2>
                        <p className="text-sm text-muted-foreground">
                            Verified income and expenses for {scopeLabel}, last
                            6 months. Transfers and investments excluded.
                        </p>

                        <MemberCashFlowChart
                            series={series}
                            members={members}
                            currency={currency}
                        />

                        <p className="mt-4 rounded-lg bg-muted/50 p-3 text-xs text-muted-foreground">
                            {conversionNote}
                        </p>
                    </section>

                    <section className="rounded-xl border bg-card p-5 shadow-sm">
                        <h2 className="flex items-center gap-2 font-semibold">
                            <Landmark className="size-4" />
                            Net worth breakdown
                        </h2>
                        <p className="text-sm text-muted-foreground">
                            Accounts and investments held by {scopeLabel}.
                        </p>
                        <dl className="mt-4 space-y-3 text-sm">
                            <div className="flex items-center justify-between">
                                <dt className="text-muted-foreground">
                                    Account assets
                                </dt>
                                <dd className="font-medium tabular-nums">
                                    {formatMoney(
                                        netWorth.assets_minor,
                                        currency,
                                    )}
                                </dd>
                            </div>
                            <div className="flex items-center justify-between">
                                <dt className="text-muted-foreground">
                                    Investments
                                </dt>
                                <dd className="font-medium tabular-nums">
                                    {formatMoney(
                                        netWorth.investments_minor,
                                        currency,
                                    )}
                                </dd>
                            </div>
                            <div className="flex items-center justify-between">
                                <dt className="text-muted-foreground">
                                    Liabilities
                                </dt>
                                <dd className="font-medium text-rose-600 tabular-nums">
                                    −
                                    {formatMoney(
                                        netWorth.liabilities_minor,
                                        currency,
                                    )}
                                </dd>
                            </div>
                            <div className="flex items-center justify-between border-t pt-3">
                                <dt className="font-medium">Net worth</dt>
                                <dd className="text-lg font-semibold tabular-nums">
                                    {formatMoney(
                                        netWorth.net_worth_minor,
                                        currency,
                                    )}
                                </dd>
                            </div>
                        </dl>

                        <div className="mt-6">
                            <h3 className="text-sm font-medium">Accounts</h3>
                            <div className="mt-3 space-y-2">
                                {accounts.map((account) => (
                                    <div
                                        key={account.id}
                                        className="flex items-center justify-between gap-2 text-xs"
                                    >
                                        <span className="min-w-0 truncate text-muted-foreground">
                                            {account.name}
                                            {account.last4 && (
                                                <span className="font-mono text-muted-foreground/70">
                                                    {' '}
                                                    · •••• {account.last4}
                                                </span>
                                            )}
                                            <span className="text-muted-foreground/70">
                                                {' '}
                                                · {account.owners.join(' & ')}
                                            </span>
                                        </span>
                                        <span
                                            className={cn(
                                                'shrink-0 font-medium tabular-nums',
                                                account.is_liability &&
                                                    'text-rose-600',
                                            )}
                                        >
                                            {formatMoney(
                                                account.balance_minor,
                                                account.currency_code,
                                            )}
                                        </span>
                                    </div>
                                ))}
                            </div>
                        </div>
                    </section>
                </div>

                <div className="grid gap-6 lg:grid-cols-2">
                    <section className="rounded-xl border bg-card p-5 shadow-sm">
                        <h2 className="flex items-center gap-2 font-semibold">
                            <PieChart className="size-4" />
                            Spending by category
                        </h2>
                        <p className="text-sm text-muted-foreground">
                            {formatMoney(totalExpenses, currency)} total for the
                            period.
                        </p>

                        {expensesByCategory.length === 0 ? (
                            <p className="mt-4 text-sm text-muted-foreground">
                                No verified expenses in this period yet.
                            </p>
                        ) : (
                            <div className="mt-4 space-y-4">
                                {expensesByCategory.map((row) => (
                                    <div key={row.name}>
                                        <div className="flex items-center justify-between text-sm">
                                            <span className="flex items-center gap-2">
                                                <span
                                                    className="size-2.5 rounded-full"
                                                    style={{
                                                        backgroundColor:
                                                            row.color,
                                                    }}
                                                />
                                                {row.name}
                                            </span>
                                            <span className="font-medium tabular-nums">
                                                {formatMoney(
                                                    row.amount_minor,
                                                    currency,
                                                )}{' '}
                                                <span className="text-xs font-normal text-muted-foreground">
                                                    {row.share}%
                                                </span>
                                            </span>
                                        </div>
                                        <ProgressBar
                                            percent={row.share}
                                            color={row.color}
                                            className="mt-1.5 h-1.5"
                                        />
                                    </div>
                                ))}
                            </div>
                        )}
                    </section>

                    <section className="rounded-xl border bg-card p-5 shadow-sm">
                        <h2 className="font-semibold">Income sources</h2>
                        <p className="text-sm text-muted-foreground">
                            Verified income grouped by category for {scopeLabel}
                            .
                        </p>

                        {incomeByCategory.length === 0 ? (
                            <p className="mt-4 text-sm text-muted-foreground">
                                No verified income in this period yet.
                            </p>
                        ) : (
                            <div className="mt-4 space-y-4">
                                {incomeByCategory.map((row) => (
                                    <div key={row.name}>
                                        <div className="flex items-center justify-between text-sm">
                                            <span className="flex items-center gap-2">
                                                <span
                                                    className="size-2.5 rounded-full"
                                                    style={{
                                                        backgroundColor:
                                                            row.color,
                                                    }}
                                                />
                                                {row.name}
                                            </span>
                                            <span className="font-medium tabular-nums">
                                                {formatMoney(
                                                    row.amount_minor,
                                                    currency,
                                                )}{' '}
                                                <span className="text-xs font-normal text-muted-foreground">
                                                    {row.share}%
                                                </span>
                                            </span>
                                        </div>
                                        <ProgressBar
                                            percent={row.share}
                                            color={row.color}
                                            className="mt-1.5 h-1.5"
                                        />
                                    </div>
                                ))}
                            </div>
                        )}
                    </section>

                    <section className="rounded-xl border bg-card p-5 shadow-sm">
                        <h2 className="font-semibold">Top merchants</h2>
                        <p className="text-sm text-muted-foreground">
                            Where the money went this period, paid by{' '}
                            {scopeLabel}.
                        </p>

                        {topMerchants.length === 0 ? (
                            <p className="mt-4 text-sm text-muted-foreground">
                                No merchant-tagged transactions yet.
                            </p>
                        ) : (
                            <ol className="mt-4 space-y-2">
                                {topMerchants.map((row, position) => (
                                    <li
                                        key={row.merchant}
                                        className="flex items-center justify-between gap-2 text-sm"
                                    >
                                        <span className="flex items-center gap-2">
                                            <span className="flex size-5 items-center justify-center rounded-full bg-muted text-xs font-medium text-muted-foreground">
                                                {position + 1}
                                            </span>
                                            {row.merchant}
                                        </span>
                                        <span className="font-medium tabular-nums">
                                            {formatCompactMoney(
                                                row.amount_minor,
                                                currency,
                                            )}
                                        </span>
                                    </li>
                                ))}
                            </ol>
                        )}
                    </section>

                    <section className="rounded-xl border bg-card p-5 shadow-sm">
                        <h2 className="font-semibold">Budget health</h2>
                        <p className="text-sm text-muted-foreground">
                            Active budgets across all periods, paid by{' '}
                            {scopeLabel}.
                        </p>

                        {budgets.length === 0 ? (
                            <p className="mt-4 text-sm text-muted-foreground">
                                No active budgets. Create one from the Budgets
                                page.
                            </p>
                        ) : (
                            <div className="mt-4 space-y-4">
                                {budgets.map((budget) => (
                                    <div key={budget.id}>
                                        <div className="flex items-center justify-between text-sm">
                                            <span className="flex items-center gap-2">
                                                {budget.name}
                                                <Badge
                                                    variant="outline"
                                                    className="text-[10px]"
                                                >
                                                    {budget.period}
                                                </Badge>
                                            </span>
                                            <span className="text-xs text-muted-foreground tabular-nums">
                                                {formatMoney(
                                                    budget.base_spent_minor,
                                                    currency,
                                                )}{' '}
                                                /{' '}
                                                {formatMoney(
                                                    budget.base_amount_minor,
                                                    currency,
                                                )}
                                            </span>
                                        </div>
                                        <ProgressBar
                                            percent={budget.percent}
                                            className="mt-1.5 h-1.5"
                                        />
                                    </div>
                                ))}
                            </div>
                        )}
                    </section>
                </div>

                <div className="grid gap-6 xl:grid-cols-2">
                    <section className="rounded-xl border bg-card p-5 shadow-sm">
                        <h2 className="font-semibold">
                            Foreign currency by member
                        </h2>
                        <p className="text-sm text-muted-foreground">
                            Settled activity in each member's original currency,
                            converted into {currency} for the totals above.
                        </p>

                        {currencyBreakdown.transactions.length === 0 ? (
                            <p className="mt-4 text-sm text-muted-foreground">
                                No settled transactions in this period.
                            </p>
                        ) : (
                            <div className="mt-4 overflow-x-auto">
                                <table className="w-full text-left text-sm">
                                    <thead className="text-xs text-muted-foreground">
                                        <tr>
                                            <th className="pb-2 font-medium">
                                                Member
                                            </th>
                                            <th className="pb-2 font-medium">
                                                Currency
                                            </th>
                                            <th className="pb-2 text-right font-medium">
                                                Original
                                            </th>
                                            <th className="pb-2 text-right font-medium">
                                                In {currency}
                                            </th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y">
                                        {currencyBreakdown.transactions.map(
                                            (row) => (
                                                <tr
                                                    key={`${row.member}-${row.currency_code}`}
                                                >
                                                    <td className="py-2">
                                                        {row.member}
                                                    </td>
                                                    <td className="py-2">
                                                        <Badge variant="outline">
                                                            {row.currency_code}
                                                        </Badge>
                                                    </td>
                                                    <td className="py-2 text-right tabular-nums">
                                                        {formatMoney(
                                                            row.original_total_minor,
                                                            row.currency_code,
                                                        )}
                                                    </td>
                                                    <td className="py-2 text-right font-medium tabular-nums">
                                                        {formatMoney(
                                                            row.base_total_minor,
                                                            currency,
                                                        )}
                                                    </td>
                                                </tr>
                                            ),
                                        )}
                                    </tbody>
                                </table>
                            </div>
                        )}

                        <p className="mt-4 rounded-lg bg-muted/50 p-3 text-xs text-muted-foreground">
                            {conversionMeta.plugin_enabled
                                ? `Currency Exchange is enabled. Rates last updated ${conversionMeta.last_updated_at ?? 'never'}.`
                                : 'Currency Exchange is disabled. Reports use the rates stored on each transaction.'}
                        </p>
                    </section>

                    <section className="rounded-xl border bg-card p-5 shadow-sm">
                        <h2 className="font-semibold">Holdings by currency</h2>
                        <p className="text-sm text-muted-foreground">
                            Account balances and investments held by{' '}
                            {scopeLabel}, grouped by their native currency.
                        </p>

                        {currencyBreakdown.holdings.length === 0 ? (
                            <p className="mt-4 text-sm text-muted-foreground">
                                No active accounts or investments yet.
                            </p>
                        ) : (
                            <div className="mt-4 overflow-x-auto">
                                <table className="w-full text-left text-sm">
                                    <thead className="text-xs text-muted-foreground">
                                        <tr>
                                            <th className="pb-2 font-medium">
                                                Currency
                                            </th>
                                            <th className="pb-2 text-right font-medium">
                                                Accounts
                                            </th>
                                            <th className="pb-2 text-right font-medium">
                                                Investments
                                            </th>
                                            <th className="pb-2 text-right font-medium">
                                                In {currency}
                                            </th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y">
                                        {currencyBreakdown.holdings.map(
                                            (row) => (
                                                <tr key={row.currency_code}>
                                                    <td className="py-2">
                                                        <Badge variant="outline">
                                                            {row.currency_code}
                                                        </Badge>
                                                    </td>
                                                    <td className="py-2 text-right tabular-nums">
                                                        {formatMoney(
                                                            row.accounts_minor,
                                                            row.currency_code,
                                                        )}
                                                    </td>
                                                    <td className="py-2 text-right tabular-nums">
                                                        {formatMoney(
                                                            row.investments_minor,
                                                            row.currency_code,
                                                        )}
                                                    </td>
                                                    <td className="py-2 text-right font-medium tabular-nums">
                                                        {formatMoney(
                                                            row.base_total_minor,
                                                            currency,
                                                        )}
                                                    </td>
                                                </tr>
                                            ),
                                        )}
                                    </tbody>
                                </table>
                            </div>
                        )}
                    </section>
                </div>
            </div>
        </>
    );
}

ReportsIndex.layout = {
    breadcrumbs: [
        {
            title: 'Reports',
            href: index(),
        },
    ],
};
