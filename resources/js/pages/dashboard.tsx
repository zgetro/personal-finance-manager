import { Head, Link, usePage } from '@inertiajs/react';
import {
    ArrowDownRight,
    ArrowUpRight,
    Banknote,
    ChevronRight,
    CircleAlert,
    PiggyBank,
    Target,
    TrendingUp,
    Upload,
    Wallet,
} from 'lucide-react';
import { EmptyState } from '@/components/finance/empty-state';
import { AiSetupWarning } from '@/components/ai/ai-setup-warning';
import { ProgressBar } from '@/components/finance/progress-bar';
import { StatCard } from '@/components/finance/stat-card';
import { StatusBadge } from '@/components/finance/status-badge';
import { Button } from '@/components/ui/button';
import { formatMoney, percentChange } from '@/lib/format';
import { cn } from '@/lib/utils';
import { index as accountsIndex } from '@/routes/accounts';
import { index as budgetsIndex } from '@/routes/budgets';
import { dashboard } from '@/routes';
import { index as goalsIndex } from '@/routes/goals';
import { index as importsIndex } from '@/routes/imports';
import { index as investmentsIndex } from '@/routes/investments';
import { index as transactionsIndex } from '@/routes/transactions';

type SeriesRow = {
    label: string;
    income_minor: number;
    expenses_minor: number;
};
type AccountRow = {
    id: number;
    name: string;
    type: string;
    institution: string | null;
    currency_code: string;
    balance_minor: number;
    is_liability: boolean;
    member: string;
};
type TransactionRow = {
    id: number;
    date: string;
    description: string;
    account: string;
    category: string;
    color: string;
    amount_minor: number;
    direction: string;
    status: string;
    status_value: string;
    type: string;
};
type BudgetRow = {
    id: number;
    name: string;
    amount_minor: number;
    spent_minor: number;
    base_amount_minor: number;
    base_spent_minor: number;
    percent: number;
    period: string;
};
type GoalRow = {
    id: number;
    name: string;
    target_minor: number;
    contributed_minor: number;
    percent: number;
    currency_code: string;
    target_date: string | null;
};
type CategoryRow = {
    name: string;
    color: string;
    amount_minor: number;
    share: number;
};

type Props = {
    household: {
        name: string;
        currency_code: string;
        country_code: string;
        timezone: string;
    };
    member: { name: string; role: string; can_view_all_finances: boolean };
    summary: {
        income_minor: number;
        expenses_minor: number;
        net_minor: number;
        transaction_count: number;
        previous: {
            income_minor: number;
            expenses_minor: number;
            net_minor: number;
        };
        currency_code: string;
        formatted: { income: string; expenses: string; net: string };
    };
    netWorth: {
        assets_minor: number;
        liabilities_minor: number;
        investments_minor: number;
        net_worth_minor: number;
        formatted: {
            net_worth: string;
            assets: string;
            liabilities: string;
            investments: string;
        };
    };
    series: SeriesRow[];
    maxMonthly: number;
    accounts: AccountRow[];
    reviewCount: number;
    recentTransactions: TransactionRow[];
    budgets: BudgetRow[];
    goals: GoalRow[];
    expensesByCategory: CategoryRow[];
    investmentSummary: {
        value_minor: number;
        count: number;
        gain_loss_minor: number;
    };
};

export default function Dashboard({
    household,
    member,
    summary,
    netWorth,
    series,
    maxMonthly,
    accounts,
    reviewCount,
    recentTransactions,
    budgets,
    goals,
    expensesByCategory,
    investmentSummary,
}: Props) {
    const currency = household.currency_code;
    const { ai } = usePage<{
        ai: { configured: boolean; can_manage: boolean };
    }>().props;
    const incomeChange = percentChange(
        summary.income_minor,
        summary.previous.income_minor,
    );
    const expenseChange = percentChange(
        summary.expenses_minor,
        summary.previous.expenses_minor,
    );

    return (
        <>
            <Head title="Dashboard" />

            <div className="flex flex-1 flex-col gap-6 p-4 md:p-6">
                {!ai.configured && (
                    <AiSetupWarning
                        configured={ai.configured}
                        canManage={ai.can_manage}
                    />
                )}
                <div className="flex flex-col justify-between gap-4 md:flex-row md:items-end">
                    <div>
                        <p className="text-sm text-muted-foreground">
                            {household.name} · {member.role}
                        </p>
                        <h1 className="text-2xl font-semibold tracking-tight">
                            Welcome back, {member.name.split(' ')[0]}
                        </h1>
                        <p className="mt-1 text-sm text-muted-foreground">
                            Here is how your household is doing this month.
                        </p>
                    </div>
                    <div className="flex flex-wrap gap-2">
                        <Button asChild variant="outline">
                            <Link href={importsIndex()}>
                                <Upload className="size-4" />
                                Import statement
                            </Link>
                        </Button>
                        <Button asChild>
                            <Link href={transactionsIndex()}>
                                <ArrowUpRight className="size-4" />
                                Add transaction
                            </Link>
                        </Button>
                    </div>
                </div>

                {reviewCount > 0 && (
                    <Link
                        href={transactionsIndex({
                            query: { status: 'needs_review' },
                        })}
                        className="flex items-center gap-3 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800 transition hover:bg-amber-100 dark:border-amber-900 dark:bg-amber-950/60 dark:text-amber-200"
                    >
                        <CircleAlert className="size-5 shrink-0" />
                        <span className="flex-1">
                            <strong>{reviewCount} transaction(s)</strong> need
                            review. AI and keyword suggestions are never posted
                            automatically.
                        </span>
                        <ChevronRight className="size-4" />
                    </Link>
                )}

                <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                    <StatCard
                        label="Net worth"
                        value={netWorth.formatted.net_worth}
                        hint={`${netWorth.formatted.assets} assets · ${netWorth.formatted.liabilities} debt`}
                        icon={Wallet}
                        tone="accent"
                    />
                    <StatCard
                        label="Income this month"
                        value={summary.formatted.income}
                        hint={
                            incomeChange === null
                                ? 'No previous month data'
                                : `${incomeChange >= 0 ? '+' : ''}${incomeChange}% vs last month`
                        }
                        icon={ArrowDownRight}
                        tone="positive"
                    />
                    <StatCard
                        label="Expenses this month"
                        value={summary.formatted.expenses}
                        hint={
                            expenseChange === null
                                ? 'No previous month data'
                                : `${expenseChange >= 0 ? '+' : ''}${expenseChange}% vs last month`
                        }
                        icon={ArrowUpRight}
                        tone="negative"
                    />
                    <StatCard
                        label="Net cash flow"
                        value={summary.formatted.net}
                        hint={`${summary.transaction_count} settled transaction(s)`}
                        icon={Banknote}
                        tone={summary.net_minor >= 0 ? 'positive' : 'negative'}
                    />
                </div>

                <div className="grid gap-4 lg:grid-cols-3">
                    <section className="rounded-xl border bg-card p-5 shadow-sm lg:col-span-2">
                        <div className="flex items-center justify-between">
                            <div>
                                <h2 className="font-semibold">
                                    Cash flow trend
                                </h2>
                                <p className="text-sm text-muted-foreground">
                                    Verified income vs expenses, last 6 months
                                </p>
                            </div>
                            <Link
                                href={transactionsIndex()}
                                className="text-sm font-medium text-primary hover:underline"
                            >
                                View ledger
                            </Link>
                        </div>

                        <div className="mt-8 flex h-56 items-end gap-3 sm:gap-5">
                            {series.map((row) => (
                                <div
                                    key={row.label}
                                    className="flex flex-1 flex-col items-center gap-2"
                                >
                                    <div className="flex h-44 w-full items-end justify-center gap-1">
                                        <div
                                            className="w-1/2 max-w-8 rounded-t-md bg-emerald-500/85"
                                            style={{
                                                height: `${Math.max(4, (row.income_minor / maxMonthly) * 100)}%`,
                                            }}
                                            title={`Income ${formatMoney(row.income_minor, currency)}`}
                                        />
                                        <div
                                            className="w-1/2 max-w-8 rounded-t-md bg-rose-400/85"
                                            style={{
                                                height: `${Math.max(4, (row.expenses_minor / maxMonthly) * 100)}%`,
                                            }}
                                            title={`Expenses ${formatMoney(row.expenses_minor, currency)}`}
                                        />
                                    </div>
                                    <span className="text-xs text-muted-foreground">
                                        {row.label}
                                    </span>
                                </div>
                            ))}
                        </div>

                        <div className="mt-4 flex items-center gap-5 text-xs text-muted-foreground">
                            <span className="flex items-center gap-2">
                                <span className="size-2.5 rounded-full bg-emerald-500" />
                                Income
                            </span>
                            <span className="flex items-center gap-2">
                                <span className="size-2.5 rounded-full bg-rose-400" />
                                Expenses
                            </span>
                        </div>
                    </section>

                    <section className="rounded-xl border bg-card p-5 shadow-sm">
                        <h2 className="font-semibold">Balance sheet</h2>
                        <p className="text-sm text-muted-foreground">
                            Assets less liabilities
                        </p>

                        <dl className="mt-6 space-y-4 text-sm">
                            <div className="flex items-center justify-between gap-3">
                                <dt className="flex items-center gap-2 text-muted-foreground">
                                    <span className="size-2 rounded-full bg-emerald-500" />
                                    Liquid assets
                                </dt>
                                <dd className="font-medium tabular-nums">
                                    {netWorth.formatted.assets}
                                </dd>
                            </div>
                            <div className="flex items-center justify-between gap-3">
                                <dt className="flex items-center gap-2 text-muted-foreground">
                                    <span className="size-2 rounded-full bg-teal-500" />
                                    Investments
                                </dt>
                                <dd className="font-medium tabular-nums">
                                    {netWorth.formatted.investments}
                                </dd>
                            </div>
                            <div className="flex items-center justify-between gap-3">
                                <dt className="flex items-center gap-2 text-muted-foreground">
                                    <span className="size-2 rounded-full bg-rose-500" />
                                    Liabilities
                                </dt>
                                <dd className="font-medium tabular-nums">
                                    {netWorth.formatted.liabilities}
                                </dd>
                            </div>
                            <div className="flex items-center justify-between gap-3 border-t pt-4">
                                <dt className="font-semibold">Net worth</dt>
                                <dd className="font-semibold tabular-nums">
                                    {netWorth.formatted.net_worth}
                                </dd>
                            </div>
                        </dl>

                        <div className="mt-6 rounded-lg bg-muted/60 p-4 text-sm">
                            <p className="flex items-center justify-between">
                                <span className="text-muted-foreground">
                                    Investment portfolio
                                </span>
                                <span className="font-medium">
                                    {formatMoney(
                                        investmentSummary.value_minor,
                                        currency,
                                    )}
                                </span>
                            </p>
                            <p className="mt-1 flex items-center justify-between text-xs">
                                <span className="text-muted-foreground">
                                    {investmentSummary.count} holding(s)
                                </span>
                                <span
                                    className={cn(
                                        'font-medium',
                                        investmentSummary.gain_loss_minor >= 0
                                            ? 'text-emerald-600'
                                            : 'text-rose-600',
                                    )}
                                >
                                    {investmentSummary.gain_loss_minor >= 0
                                        ? '+'
                                        : ''}
                                    {formatMoney(
                                        investmentSummary.gain_loss_minor,
                                        currency,
                                    )}{' '}
                                    unrealised
                                </span>
                            </p>
                        </div>
                    </section>
                </div>

                <div className="grid gap-4 lg:grid-cols-3">
                    <section className="rounded-xl border bg-card p-5 shadow-sm">
                        <div className="flex items-center justify-between">
                            <h2 className="font-semibold">Where money went</h2>
                            <Link
                                href={transactionsIndex()}
                                className="text-sm text-primary hover:underline"
                            >
                                All
                            </Link>
                        </div>

                        {expensesByCategory.length === 0 ? (
                            <p className="mt-6 text-sm text-muted-foreground">
                                No settled expenses this month yet.
                            </p>
                        ) : (
                            <ul className="mt-5 space-y-4">
                                {expensesByCategory.map((category) => (
                                    <li key={category.name}>
                                        <div className="flex items-center justify-between gap-3 text-sm">
                                            <span className="flex items-center gap-2">
                                                <span
                                                    className="size-2.5 rounded-full"
                                                    style={{
                                                        backgroundColor:
                                                            category.color,
                                                    }}
                                                />
                                                {category.name}
                                            </span>
                                            <span className="font-medium tabular-nums">
                                                {formatMoney(
                                                    category.amount_minor,
                                                    currency,
                                                )}
                                            </span>
                                        </div>
                                        <ProgressBar
                                            percent={category.share}
                                            color="bg-slate-500"
                                            className="mt-2 h-1.5"
                                        />
                                    </li>
                                ))}
                            </ul>
                        )}
                    </section>

                    <section className="rounded-xl border bg-card p-5 shadow-sm">
                        <div className="flex items-center justify-between">
                            <h2 className="font-semibold">Budgets</h2>
                            <Link
                                href={budgetsIndex()}
                                className="text-sm text-primary hover:underline"
                            >
                                Manage
                            </Link>
                        </div>

                        {budgets.length === 0 ? (
                            <div className="mt-4">
                                <EmptyState
                                    icon={PiggyBank}
                                    title="No budgets yet"
                                    description="Set monthly limits to see how spending tracks against them."
                                />
                            </div>
                        ) : (
                            <ul className="mt-5 space-y-4">
                                {budgets.map((budget) => (
                                    <li key={budget.id}>
                                        <div className="flex items-center justify-between gap-3 text-sm">
                                            <span>{budget.name}</span>
                                            <span className="text-muted-foreground tabular-nums">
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
                                            className="mt-2"
                                        />
                                    </li>
                                ))}
                            </ul>
                        )}
                    </section>

                    <section className="rounded-xl border bg-card p-5 shadow-sm">
                        <div className="flex items-center justify-between">
                            <h2 className="font-semibold">Goals</h2>
                            <Link
                                href={goalsIndex()}
                                className="text-sm text-primary hover:underline"
                            >
                                All goals
                            </Link>
                        </div>

                        {goals.length === 0 ? (
                            <div className="mt-4">
                                <EmptyState
                                    icon={Target}
                                    title="No goals yet"
                                    description="Track savings targets for things that matter."
                                />
                            </div>
                        ) : (
                            <ul className="mt-5 space-y-5">
                                {goals.map((goal) => (
                                    <li key={goal.id}>
                                        <div className="flex items-baseline justify-between gap-3 text-sm">
                                            <span className="font-medium">
                                                {goal.name}
                                            </span>
                                            <span className="font-medium">
                                                {goal.percent}%
                                            </span>
                                        </div>
                                        <ProgressBar
                                            percent={goal.percent}
                                            color="bg-indigo-500"
                                            className="mt-2"
                                        />
                                        <p className="mt-1.5 text-xs text-muted-foreground">
                                            {formatMoney(
                                                goal.contributed_minor,
                                                goal.currency_code,
                                            )}{' '}
                                            of{' '}
                                            {formatMoney(
                                                goal.target_minor,
                                                goal.currency_code,
                                            )}
                                            {goal.target_date
                                                ? ` · by ${goal.target_date}`
                                                : ''}
                                        </p>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </section>
                </div>

                <section className="rounded-xl border bg-card shadow-sm">
                    <div className="flex items-center justify-between border-b px-5 py-4">
                        <div>
                            <h2 className="font-semibold">Recent activity</h2>
                            <p className="text-sm text-muted-foreground">
                                Latest transactions across all accounts
                            </p>
                        </div>
                        <Button asChild variant="ghost" size="sm">
                            <Link href={transactionsIndex()}>
                                View all <ChevronRight className="size-4" />
                            </Link>
                        </Button>
                    </div>

                    {recentTransactions.length === 0 ? (
                        <div className="p-5">
                            <EmptyState
                                icon={Banknote}
                                title="No transactions yet"
                                description="Add a transaction manually or import a bank statement to get started."
                                action={
                                    <Button asChild size="sm">
                                        <Link href={importsIndex()}>
                                            Import a statement
                                        </Link>
                                    </Button>
                                }
                            />
                        </div>
                    ) : (
                        <div className="divide-y">
                            {recentTransactions.map((transaction) => (
                                <Link
                                    key={transaction.id}
                                    href={`/transactions/${transaction.id}`}
                                    className="flex items-center gap-4 px-5 py-3 transition hover:bg-muted/40"
                                >
                                    <span
                                        className="flex size-9 shrink-0 items-center justify-center rounded-full text-xs font-semibold text-white"
                                        style={{
                                            backgroundColor: transaction.color,
                                        }}
                                    >
                                        {transaction.category.charAt(0)}
                                    </span>
                                    <div className="min-w-0 flex-1">
                                        <p className="truncate text-sm font-medium">
                                            {transaction.description}
                                        </p>
                                        <p className="truncate text-xs text-muted-foreground">
                                            {transaction.date} ·{' '}
                                            {transaction.account} ·{' '}
                                            {transaction.category}
                                        </p>
                                    </div>
                                    <StatusBadge
                                        status={transaction.status_value}
                                        label={transaction.status}
                                    />
                                    <span
                                        className={cn(
                                            'w-28 text-right text-sm font-medium tabular-nums',
                                            ['income', 'refund'].includes(
                                                transaction.type,
                                            ) ||
                                                transaction.direction ===
                                                    'credit'
                                                ? 'text-emerald-600'
                                                : 'text-foreground',
                                        )}
                                    >
                                        {transaction.direction === 'credit'
                                            ? '+'
                                            : '−'}
                                        {formatMoney(
                                            transaction.amount_minor,
                                            currency,
                                        )}
                                    </span>
                                </Link>
                            ))}
                        </div>
                    )}
                </section>

                <div className="grid gap-4 md:grid-cols-2">
                    <Link
                        href={accountsIndex()}
                        className="flex items-center gap-3 rounded-xl border bg-card p-5 shadow-sm transition hover:border-primary/40"
                    >
                        <Wallet className="size-5 text-muted-foreground" />
                        <div className="flex-1">
                            <p className="font-medium">Accounts</p>
                            <p className="text-sm text-muted-foreground">
                                {accounts.length} active account(s)
                            </p>
                        </div>
                        <ChevronRight className="size-4 text-muted-foreground" />
                    </Link>
                    <Link
                        href={investmentsIndex()}
                        className="flex items-center gap-3 rounded-xl border bg-card p-5 shadow-sm transition hover:border-primary/40"
                    >
                        <TrendingUp className="size-5 text-muted-foreground" />
                        <div className="flex-1">
                            <p className="font-medium">Investments</p>
                            <p className="text-sm text-muted-foreground">
                                Valuations are manual and clearly labelled
                            </p>
                        </div>
                        <ChevronRight className="size-4 text-muted-foreground" />
                    </Link>
                </div>
            </div>
        </>
    );
}

Dashboard.layout = {
    breadcrumbs: [
        {
            title: 'Dashboard',
            href: dashboard(),
        },
    ],
};
