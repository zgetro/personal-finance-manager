import { Head, router, useForm } from '@inertiajs/react';
import { History, MessageSquare, Pencil, PiggyBank, Plus, Send, Sparkles, Trash2, Wallet, X } from 'lucide-react';
import { useState, useEffect } from 'react';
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
import { formatMoney, monthStart } from '@/lib/format';
import { cn } from '@/lib/utils';
import { destroy, index, store, update } from '@/routes/budgets';

type Budget = {
    id: number;
    name: string;
    amount_minor: number;
    spent_minor: number;
    remaining_minor: number;
    base_amount_minor: number;
    base_spent_minor: number;
    percent: number;
    period: string;
    period_label: string;
    starts_on: string;
    starts_on_iso: string;
    ends_on: string | null;
    ends_on_iso: string | null;
    is_active: boolean;
    category: string;
    category_id: number | null;
    category_color: string;
    member: string | null;
    currency_code: string;
};

type Option = { value: string; label: string };
type Member = { value: number; label: string; role: string };
type Category = { id: number; name: string; color: string };

type TransactionItem = {
    id: number;
    transaction_date: string;
    description: string;
    merchant: string | null;
    amount_minor: number;
    currency_code: string;
    formatted_amount: string;
    category: string;
    member_id: number | null;
    member_name: string;
};

type ChatMessage = {
    sender: 'ai' | 'user';
    text: string;
};

type Props = {
    budgets: Budget[];
    categories: Category[];
    members: Member[];
    periods: Option[];
    currencies: string[];
    baseCurrency: string;
};

const emptyForm = {
    name: '',
    amount: '',
    currency_code: '',
    period: 'monthly',
    starts_on: monthStart(),
    ends_on: '',
    category_id: '',
    member_id: '',
};

export default function BudgetsIndex({
    budgets,
    categories,
    members,
    periods,
    currencies,
    baseCurrency,
}: Props) {
    const [createOpen, setCreateOpen] = useState(false);
    const [editing, setEditing] = useState<Budget | null>(null);

    // Audit Trail State
    const [auditBudget, setAuditBudget] = useState<Budget | null>(null);
    const [auditTransactions, setAuditTransactions] = useState<TransactionItem[]>([]);
    const [auditMemberFilter, setAuditMemberFilter] = useState<string>('');
    const [auditLoading, setAuditLoading] = useState(false);
    const [auditPeriodRange, setAuditPeriodRange] = useState({ start: '', end: '' });

    // Chat Assistant State
    const [chatMessages, setChatMessages] = useState<ChatMessage[]>([]);
    const [chatInput, setChatInput] = useState('');
    const [chatLoading, setChatLoading] = useState(false);
    const [chatOpen, setChatOpen] = useState(true);

    const createForm = useForm({ ...emptyForm, currency_code: baseCurrency });

    const editForm = useForm({
        name: '',
        amount: '',
        currency_code: baseCurrency,
        period: 'monthly',
        starts_on: '',
        ends_on: '',
        category_id: '',
        is_active: true,
    });

    const activeBudgets = budgets.filter((budget) => budget.is_active);
    const totalBudget = activeBudgets.reduce(
        (total, budget) => total + budget.base_amount_minor,
        0,
    );
    const totalSpent = activeBudgets.reduce(
        (total, budget) => total + budget.base_spent_minor,
        0,
    );

    useEffect(() => {
        // Load initial chat recommendations
        fetchRecommendations();
    }, []);

    const fetchRecommendations = async (customMessage?: string) => {
        setChatLoading(true);
        try {
            const res = await fetch('/budgets/chat', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': (document.querySelector('meta[name="csrf-token"]') as HTMLMetaElement)?.content || '',
                },
                body: JSON.stringify({ message: customMessage || '' }),
            });
            const data = await res.json();
            if (data.reply) {
                if (customMessage) {
                    setChatMessages((prev) => [
                        ...prev,
                        { sender: 'user', text: customMessage },
                        { sender: 'ai', text: data.reply },
                    ]);
                } else {
                    setChatMessages([{ sender: 'ai', text: data.reply }]);
                }
            }
        } catch (error) {
            console.error('Failed to fetch chat recommendations', error);
        } finally {
            setChatLoading(false);
        }
    };

    const handleSendMessage = (e: React.FormEvent) => {
        e.preventDefault();
        if (!chatInput.trim() || chatLoading) return;
        const msg = chatInput.trim();
        setChatInput('');
        fetchRecommendations(msg);
    };

    const openAuditTrail = async (budget: Budget, memberId = '') => {
        setAuditBudget(budget);
        setAuditLoading(true);
        try {
            const url = new URL(`/budgets/${budget.id}/transactions`, window.location.origin);
            if (memberId) {
                url.searchParams.set('member_id', memberId);
            }
            const res = await fetch(url.toString(), {
                headers: {
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': (document.querySelector('meta[name="csrf-token"]') as HTMLMetaElement)?.content || '',
                },
            });
            const data = await res.json();
            setAuditTransactions(data.transactions || []);
            setAuditPeriodRange({ start: data.period_start, end: data.period_end });
        } catch (error) {
            console.error('Failed to load audit trail transactions', error);
        } finally {
            setAuditLoading(false);
        }
    };

    const handleAuditMemberChange = (memberId: string) => {
        setAuditMemberFilter(memberId);
        if (auditBudget) {
            openAuditTrail(auditBudget, memberId);
        }
    };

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

    const openEdit = (budget: Budget) => {
        setEditing(budget);
        editForm.setData({
            name: budget.name,
            amount: (budget.amount_minor / 100).toFixed(2),
            currency_code: budget.currency_code,
            period: budget.period,
            starts_on: budget.starts_on_iso,
            ends_on: budget.ends_on_iso ?? '',
            category_id: budget.category_id?.toString() ?? '',
            is_active: budget.is_active,
        });
        editForm.clearErrors();
    };

    const submitEdit = (event: React.FormEvent) => {
        event.preventDefault();

        if (!editing) {
            return;
        }

        editForm.patch(update({ budget: editing.id }).url, {
            preserveScroll: true,
            onSuccess: () => setEditing(null),
        });
    };

    return (
        <>
            <Head title="Budgets" />

            <div className="flex flex-1 flex-col lg:flex-row gap-6 p-4 md:p-6">
                {/* Main Content Area */}
                <div className="flex flex-1 flex-col gap-6 min-w-0">
                    <div className="flex flex-col justify-between gap-4 sm:flex-row sm:items-end">
                        <div>
                            <h1 className="text-2xl font-semibold tracking-tight">
                                Budgets
                            </h1>
                            <p className="mt-1 text-sm text-muted-foreground">
                                Track planned spending per category or member. Only
                                verified transactions count towards a budget.
                            </p>
                        </div>

                        <div className="flex items-center gap-2">
                            <Button
                                variant="outline"
                                size="sm"
                                onClick={() => setChatOpen(!chatOpen)}
                                className="lg:hidden"
                            >
                                <MessageSquare className="size-4 mr-1.5" />
                                {chatOpen ? 'Hide Planner AI' : 'Show Planner AI'}
                            </Button>

                            <Dialog open={createOpen} onOpenChange={setCreateOpen}>
                                <DialogTrigger asChild>
                                    <Button>
                                        <Plus className="size-4" />
                                        New budget
                                    </Button>
                                </DialogTrigger>
                                <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-lg">
                                    <DialogHeader>
                                        <DialogTitle>Create a budget</DialogTitle>
                                        <DialogDescription>
                                            Budgets reset automatically each period.
                                        </DialogDescription>
                                    </DialogHeader>

                                    <form onSubmit={submitCreate} className="space-y-4">
                                        <div className="grid gap-2">
                                            <Label htmlFor="budget-name">Name</Label>
                                            <Input
                                                id="budget-name"
                                                value={createForm.data.name}
                                                onChange={(event) =>
                                                    createForm.setData(
                                                        'name',
                                                        event.target.value,
                                                    )
                                                }
                                                placeholder="Monthly groceries"
                                            />
                                            <InputError
                                                message={createForm.errors.name}
                                            />
                                        </div>

                                        <div className="grid gap-4 sm:grid-cols-3">
                                            <div className="grid gap-2">
                                                <Label htmlFor="budget-amount">
                                                    Amount ({createForm.data.currency_code})
                                                </Label>
                                                <Input
                                                    id="budget-amount"
                                                    inputMode="decimal"
                                                    value={createForm.data.amount}
                                                    onChange={(event) =>
                                                        createForm.setData(
                                                            'amount',
                                                            event.target.value,
                                                        )
                                                    }
                                                    placeholder="0.00"
                                                />
                                                <InputError
                                                    message={createForm.errors.amount}
                                                />
                                            </div>
                                            <div className="grid gap-2">
                                                <Label htmlFor="budget-currency">
                                                    Currency
                                                </Label>
                                                <Select
                                                    id="budget-currency"
                                                    value={createForm.data.currency_code}
                                                    onChange={(event) =>
                                                        createForm.setData(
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
                                                    message={
                                                        createForm.errors.currency_code
                                                    }
                                                />
                                            </div>
                                            <div className="grid gap-2">
                                                <Label htmlFor="budget-period">
                                                    Period
                                                </Label>
                                                <Select
                                                    id="budget-period"
                                                    value={createForm.data.period}
                                                    onChange={(event) =>
                                                        createForm.setData(
                                                            'period',
                                                            event.target.value,
                                                        )
                                                    }
                                                >
                                                    {periods.map((period) => (
                                                        <option
                                                            key={period.value}
                                                            value={period.value}
                                                        >
                                                            {period.label}
                                                        </option>
                                                    ))}
                                                </Select>
                                            </div>
                                        </div>

                                        <div className="grid gap-4 sm:grid-cols-2">
                                            <div className="grid gap-2">
                                                <Label htmlFor="budget-starts">
                                                    Starts on
                                                </Label>
                                                <Input
                                                    id="budget-starts"
                                                    type="date"
                                                    value={createForm.data.starts_on}
                                                    onChange={(event) =>
                                                        createForm.setData(
                                                            'starts_on',
                                                            event.target.value,
                                                        )
                                                    }
                                                />
                                                <InputError
                                                    message={
                                                        createForm.errors.starts_on
                                                    }
                                                />
                                            </div>
                                            <div className="grid gap-2">
                                                <Label htmlFor="budget-ends">
                                                    Ends on (optional)
                                                </Label>
                                                <Input
                                                    id="budget-ends"
                                                    type="date"
                                                    value={createForm.data.ends_on}
                                                    onChange={(event) =>
                                                        createForm.setData(
                                                            'ends_on',
                                                            event.target.value,
                                                        )
                                                    }
                                                />
                                                <InputError
                                                    message={createForm.errors.ends_on}
                                                />
                                            </div>
                                        </div>

                                        <div className="grid gap-4 sm:grid-cols-2">
                                            <div className="grid gap-2">
                                                <Label htmlFor="budget-category">
                                                    Category
                                                </Label>
                                                <Select
                                                    id="budget-category"
                                                    value={createForm.data.category_id}
                                                    onChange={(event) =>
                                                        createForm.setData(
                                                            'category_id',
                                                            event.target.value,
                                                        )
                                                    }
                                                >
                                                    <option value="">
                                                        All categories
                                                    </option>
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
                                                <Label htmlFor="budget-member">
                                                    Member (optional)
                                                </Label>
                                                <Select
                                                    id="budget-member"
                                                    value={createForm.data.member_id}
                                                    onChange={(event) =>
                                                        createForm.setData(
                                                            'member_id',
                                                            event.target.value,
                                                        )
                                                    }
                                                >
                                                    <option value="">
                                                        Whole household
                                                    </option>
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
                                                Create budget
                                            </Button>
                                        </DialogFooter>
                                    </form>
                                </DialogContent>
                            </Dialog>
                        </div>
                    </div>

                    <div className="grid gap-4 sm:grid-cols-3">
                        <StatCard
                            label="Planned"
                            value={formatMoney(totalBudget, baseCurrency)}
                            hint={`${activeBudgets.length} active budget(s)`}
                            icon={PiggyBank}
                            tone="accent"
                        />
                        <StatCard
                            label="Spent"
                            value={formatMoney(totalSpent, baseCurrency)}
                            hint={
                                totalBudget > 0
                                    ? `${Math.round((totalSpent / totalBudget) * 100)}% of plan`
                                    : 'No plan set'
                            }
                            icon={Wallet}
                            tone="warning"
                        />
                        <StatCard
                            label="Remaining"
                            value={formatMoney(
                                totalBudget - totalSpent,
                                baseCurrency,
                            )}
                            icon={PiggyBank}
                            tone={
                                totalSpent > totalBudget ? 'negative' : 'positive'
                            }
                        />
                    </div>

                    {budgets.length === 0 ? (
                        <EmptyState
                            icon={PiggyBank}
                            title="No budgets yet"
                            description="Set a monthly cap for a category and watch your verified spending against it."
                            action={
                                <Button
                                    onClick={() => setCreateOpen(true)}
                                    size="sm"
                                >
                                    Create your first budget
                                </Button>
                            }
                        />
                    ) : (
                        <div className="grid gap-4 md:grid-cols-2">
                            {budgets.map((budget) => (
                                <div
                                    key={budget.id}
                                    className={cn(
                                        'flex flex-col gap-4 rounded-xl border bg-card p-5 shadow-sm',
                                        !budget.is_active && 'opacity-60',
                                    )}
                                >
                                    <div className="flex items-start justify-between gap-3">
                                        <div>
                                            <p className="flex items-center gap-2 font-medium">
                                                {budget.name}
                                                {!budget.is_active && (
                                                    <Badge variant="secondary">
                                                        Inactive
                                                    </Badge>
                                                )}
                                            </p>
                                            <p className="mt-0.5 flex items-center gap-1.5 text-xs text-muted-foreground">
                                                <span
                                                    className="size-2.5 rounded-full"
                                                    style={{
                                                        backgroundColor:
                                                            budget.category_color,
                                                    }}
                                                />
                                                {budget.category} ·{' '}
                                                {budget.period_label}
                                                {budget.member
                                                    ? ` · ${budget.member}`
                                                    : ''}
                                            </p>
                                        </div>
                                        <div className="flex items-center gap-1">
                                            <Button
                                                variant="outline"
                                                size="sm"
                                                className="h-8 gap-1.5 text-xs font-normal"
                                                onClick={() => openAuditTrail(budget)}
                                                title="View audit trail and expenses"
                                            >
                                                <History className="size-3.5" />
                                                Audit Trail
                                            </Button>
                                            <Button
                                                variant="ghost"
                                                size="icon"
                                                onClick={() => openEdit(budget)}
                                                aria-label={`Edit ${budget.name}`}
                                            >
                                                <Pencil className="size-4" />
                                            </Button>
                                            <Button
                                                variant="ghost"
                                                size="icon"
                                                className="text-rose-600 hover:text-rose-700"
                                                onClick={() => {
                                                    if (
                                                        window.confirm(
                                                            `Delete ${budget.name}?`,
                                                        )
                                                    ) {
                                                        router.delete(
                                                            destroy({
                                                                budget: budget.id,
                                                            }).url,
                                                            {
                                                                preserveScroll: true,
                                                            },
                                                        );
                                                    }
                                                }}
                                                aria-label={`Delete ${budget.name}`}
                                            >
                                                <Trash2 className="size-4" />
                                            </Button>
                                        </div>
                                    </div>

                                    <div>
                                        <div className="flex items-baseline justify-between">
                                            <p className="text-2xl font-semibold tabular-nums">
                                                {formatMoney(
                                                    budget.spent_minor,
                                                    budget.currency_code,
                                                )}
                                            </p>
                                            <p className="text-xs text-muted-foreground">
                                                of{' '}
                                                {formatMoney(
                                                    budget.amount_minor,
                                                    budget.currency_code,
                                                )}
                                            </p>
                                        </div>
                                        <ProgressBar
                                            percent={budget.percent}
                                            className="mt-2"
                                        />
                                        <p className="mt-2 text-xs text-muted-foreground">
                                            {budget.remaining_minor >= 0
                                                ? `${formatMoney(
                                                      budget.remaining_minor,
                                                      budget.currency_code,
                                                  )} left`
                                                : `${formatMoney(
                                                      Math.abs(
                                                          budget.remaining_minor,
                                                      ),
                                                      budget.currency_code,
                                                  )} over budget`}
                                        </p>
                                    </div>

                                    <p className="text-xs text-muted-foreground">
                                        {budget.starts_on}
                                        {budget.ends_on
                                            ? ` – ${budget.ends_on}`
                                            : ' onwards'}
                                    </p>
                                </div>
                            ))}
                        </div>
                    )}
                </div>

                {/* Right-Side Planning Chat Window */}
                {chatOpen && (
                    <div className="w-full lg:w-96 flex flex-col rounded-xl border bg-card shadow-sm h-[calc(100vh-8rem)] sticky top-6">
                        <div className="flex items-center justify-between border-b px-4 py-3 bg-muted/40 rounded-t-xl">
                            <div className="flex items-center gap-2">
                                <Sparkles className="size-4 text-amber-500" />
                                <h2 className="font-semibold text-sm">Budget Planner AI & Recommendations</h2>
                            </div>
                            <Button
                                variant="ghost"
                                size="icon"
                                className="size-7"
                                onClick={() => setChatOpen(false)}
                            >
                                <X className="size-4" />
                            </Button>
                        </div>

                        <div className="flex-1 overflow-y-auto p-4 space-y-4 text-sm">
                            {chatLoading && chatMessages.length === 0 && (
                                <div className="space-y-3 animate-pulse">
                                    <div className="h-4 bg-muted rounded w-3/4"></div>
                                    <div className="h-4 bg-muted rounded w-1/2"></div>
                                    <div className="h-20 bg-muted rounded w-full"></div>
                                </div>
                            )}

                            {chatMessages.map((msg, index) => (
                                <div
                                    key={index}
                                    className={cn(
                                        'flex flex-col gap-1 rounded-lg p-3 text-xs leading-relaxed',
                                        msg.sender === 'ai'
                                            ? 'bg-muted text-foreground'
                                            : 'bg-primary text-primary-foreground ml-auto max-w-[85%]',
                                    )}
                                >
                                    <p className="font-medium opacity-70">
                                        {msg.sender === 'ai' ? 'Planning Assistant' : 'You'}
                                    </p>
                                    <div className="whitespace-pre-line">{msg.text}</div>
                                </div>
                            ))}

                            {chatLoading && chatMessages.length > 0 && (
                                <div className="text-xs text-muted-foreground italic animate-pulse">
                                    Analyzing past expenses & drafting recommendations...
                                </div>
                            )}
                        </div>

                        <form onSubmit={handleSendMessage} className="border-t p-3 bg-card rounded-b-xl flex gap-2">
                            <Input
                                placeholder="Ask to plan budgets, what to add or avoid..."
                                value={chatInput}
                                onChange={(e) => setChatInput(e.target.value)}
                                className="text-xs h-9"
                            />
                            <Button type="submit" size="icon" className="size-9 shrink-0" disabled={chatLoading || !chatInput.trim()}>
                                <Send className="size-4" />
                            </Button>
                        </form>
                    </div>
                )}
            </div>

            {/* Audit Trail Modal */}
            <Dialog
                open={auditBudget !== null}
                onOpenChange={(open) => !open && setAuditBudget(null)}
            >
                <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-2xl">
                    <DialogHeader>
                        <DialogTitle className="flex items-center gap-2">
                            <History className="size-5 text-muted-foreground" />
                            Audit Trail: {auditBudget?.name}
                        </DialogTitle>
                        <DialogDescription>
                            Detailed expense history ({auditPeriodRange.start} – {auditPeriodRange.end}). Filter by who made the expense.
                        </DialogDescription>
                    </DialogHeader>

                    <div className="space-y-4 my-2">
                        <div className="flex items-center justify-between gap-4">
                            <Label htmlFor="audit-member-filter" className="text-xs font-medium">
                                Filter by member:
                            </Label>
                            <Select
                                id="audit-member-filter"
                                value={auditMemberFilter}
                                onChange={(e) => handleAuditMemberChange(e.target.value)}
                                className="max-w-xs text-xs h-8"
                            >
                                <option value="">All household members</option>
                                {members.map((m) => (
                                    <option key={m.value} value={m.value}>
                                        {m.label}
                                    </option>
                                ))}
                            </Select>
                        </div>

                        {auditLoading ? (
                            <div className="py-8 text-center text-sm text-muted-foreground animate-pulse">
                                Loading expense audit trail...
                            </div>
                        ) : auditTransactions.length === 0 ? (
                            <div className="py-8 text-center text-sm text-muted-foreground border rounded-lg p-6 bg-muted/20">
                                No verified expenses found for this budget period and member filter.
                            </div>
                        ) : (
                            <div className="border rounded-lg overflow-hidden">
                                <table className="w-full text-left text-xs">
                                    <thead className="bg-muted/50 border-b text-muted-foreground font-medium">
                                        <tr>
                                            <th className="p-3">When</th>
                                            <th className="p-3">What on (Description)</th>
                                            <th className="p-3">Who Spent</th>
                                            <th className="p-3 text-right">Amount</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y">
                                        {auditTransactions.map((tx) => (
                                            <tr key={tx.id} className="hover:bg-muted/20">
                                                <td className="p-3 whitespace-nowrap text-muted-foreground">
                                                    {tx.transaction_date}
                                                </td>
                                                <td className="p-3">
                                                    <p className="font-medium text-foreground">{tx.description}</p>
                                                    <p className="text-muted-foreground text-[11px]">
                                                        {tx.category} {tx.merchant ? `· ${tx.merchant}` : ''}
                                                    </p>
                                                </td>
                                                <td className="p-3 whitespace-nowrap font-medium text-foreground">
                                                    {tx.member_name}
                                                </td>
                                                <td className="p-3 whitespace-nowrap text-right font-semibold tabular-nums text-foreground">
                                                    {tx.formatted_amount}
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        )}
                    </div>

                    <DialogFooter>
                        <Button
                            variant="outline"
                            onClick={() => setAuditBudget(null)}
                        >
                            Close
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>

            {/* Edit Budget Modal */}
            <Dialog
                open={editing !== null}
                onOpenChange={(open) => !open && setEditing(null)}
            >
                <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-lg">
                    <DialogHeader>
                        <DialogTitle>Edit budget</DialogTitle>
                        <DialogDescription>
                            Past spending is recalculated from the ledger.
                        </DialogDescription>
                    </DialogHeader>

                    <form onSubmit={submitEdit} className="space-y-4">
                        <div className="grid gap-2">
                            <Label htmlFor="edit-budget-name">Name</Label>
                            <Input
                                id="edit-budget-name"
                                value={editForm.data.name}
                                onChange={(event) =>
                                    editForm.setData('name', event.target.value)
                                }
                            />
                            <InputError message={editForm.errors.name} />
                        </div>

                        <div className="grid gap-4 sm:grid-cols-3">
                            <div className="grid gap-2">
                                <Label htmlFor="edit-budget-amount">
                                    Amount ({editForm.data.currency_code})
                                </Label>
                                <Input
                                    id="edit-budget-amount"
                                    inputMode="decimal"
                                    value={editForm.data.amount}
                                    onChange={(event) =>
                                        editForm.setData(
                                            'amount',
                                            event.target.value,
                                        )
                                    }
                                />
                                <InputError message={editForm.errors.amount} />
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="edit-budget-currency">
                                    Currency
                                </Label>
                                <Select
                                    id="edit-budget-currency"
                                    value={editForm.data.currency_code}
                                    onChange={(event) =>
                                        editForm.setData(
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
                                <InputError
                                    message={editForm.errors.currency_code}
                                />
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="edit-budget-period">
                                    Period
                                </Label>
                                <Select
                                    id="edit-budget-period"
                                    value={editForm.data.period}
                                    onChange={(event) =>
                                        editForm.setData(
                                            'period',
                                            event.target.value,
                                        )
                                    }
                                >
                                    {periods.map((period) => (
                                        <option
                                            key={period.value}
                                            value={period.value}
                                        >
                                            {period.label}
                                        </option>
                                    ))}
                                </Select>
                            </div>
                        </div>

                        <div className="grid gap-4 sm:grid-cols-2">
                            <div className="grid gap-2">
                                <Label htmlFor="edit-budget-starts">
                                    Starts on
                                </Label>
                                <Input
                                    id="edit-budget-starts"
                                    type="date"
                                    value={editForm.data.starts_on}
                                    onChange={(event) =>
                                        editForm.setData(
                                            'starts_on',
                                            event.target.value,
                                        )
                                    }
                                />
                                <InputError
                                    message={editForm.errors.starts_on}
                                />
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="edit-budget-ends">
                                    Ends on
                                </Label>
                                <Input
                                    id="edit-budget-ends"
                                    type="date"
                                    value={editForm.data.ends_on}
                                    onChange={(event) =>
                                        editForm.setData(
                                            'ends_on',
                                            event.target.value,
                                        )
                                    }
                                />
                                <InputError message={editForm.errors.ends_on} />
                            </div>
                        </div>

                        <div className="grid gap-4 sm:grid-cols-2">
                            <div className="grid gap-2">
                                <Label htmlFor="edit-budget-category">
                                    Category
                                </Label>
                                <Select
                                    id="edit-budget-category"
                                    value={editForm.data.category_id}
                                    onChange={(event) =>
                                        editForm.setData(
                                            'category_id',
                                            event.target.value,
                                        )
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
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="edit-budget-active">
                                    Status
                                </Label>
                                <Select
                                    id="edit-budget-active"
                                    value={editForm.data.is_active ? '1' : '0'}
                                    onChange={(event) =>
                                        editForm.setData(
                                            'is_active',
                                            event.target.value === '1',
                                        )
                                    }
                                >
                                    <option value="1">Active</option>
                                    <option value="0">Inactive</option>
                                </Select>
                            </div>
                        </div>

                        <DialogFooter>
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => setEditing(null)}
                            >
                                Cancel
                            </Button>
                            <Button
                                type="submit"
                                disabled={editForm.processing}
                            >
                                Save changes
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </>
    );
}

BudgetsIndex.layout = {
    breadcrumbs: [
        {
            title: 'Budgets',
            href: index(),
        },
    ],
};
