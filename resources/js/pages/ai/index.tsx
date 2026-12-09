import { Head, router, useForm } from '@inertiajs/react';
import {
    Banknote,
    CircleAlert,
    CircleCheck,
    Coins,
    Lock,
    Sparkles,
    Target,
    TrendingUp,
    Wand2,
} from 'lucide-react';
import { useEffect, useState } from 'react';
import { AiSetupWarning } from '@/components/ai/ai-setup-warning';
import { Select, Textarea } from '@/components/finance/form-controls';
import { StatCard } from '@/components/finance/stat-card';
import InputError from '@/components/input-error';
import Heading from '@/components/heading';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { formatMoney } from '@/lib/format';
import { cn } from '@/lib/utils';
import { generate, index, accept } from '@/routes/ai';
import { index as aiSettings } from '@/routes/settings/ai';
import { index as usageIndex } from '@/routes/settings/ai/usage';

type Task = {
    value: string;
    label: string;
    allow_hosted: boolean;
    routed: boolean;
};

type Allocation = {
    category: string;
    category_id: number | null;
    suggested_minor: number;
    current_minor: number;
};

type Suggestion = {
    task: string;
    task_label: string;
    period: string;
    currency: string;
    summary: string;
    limitations: string;
    allocations: Allocation[];
    insights: string[];
    meta: {
        request_id: number;
        provider: string | null;
        provider_local: boolean;
        model: string | null;
        policy_version: string;
        duration_ms: number | null;
        fallback_used: boolean;
    };
    payload_preview: {
        fields: string[];
        expense_categories: { label: string; total_minor: number }[];
        totals: {
            income_minor: number;
            expenses_minor: number;
            net_minor: number;
        };
    };
};

type RecentRequest = {
    id: number;
    task: string;
    status: string;
    status_label: string;
    status_tone: string;
    provider: string | null;
    model: string | null;
    duration_ms: number | null;
    created_at: string | null;
    tokens: number;
};

type Category = { id: number; name: string; color: string };

type Props = {
    tasks: Task[];
    configured: boolean;
    recentRequests: RecentRequest[];
    pendingRequest: { id: number; task: string; status: string } | null;
    categories: Category[];
    currency: string;
    privacyFields: Record<string, string>;
    policyVersion: string;
    usage: { planning_requests: number; failures: number };
    suggestion: Suggestion | null;
    aiError: string | null;
    ai: { configured: boolean; can_manage: boolean; can_review: boolean; can_view_usage: boolean };
};

const statusToneClasses: Record<string, string> = {
    positive: 'border-emerald-200 bg-emerald-50 text-emerald-700',
    negative: 'border-rose-200 bg-rose-50 text-rose-700',
    warning: 'border-amber-200 bg-amber-50 text-amber-700',
    default: 'border-slate-200 bg-slate-50 text-slate-600',
};

export default function AiAssistant({
    tasks,
    configured,
    recentRequests,
    pendingRequest,
    categories,
    currency,
    privacyFields,
    policyVersion,
    usage,
    suggestion,
    aiError,
    ai,
}: Props) {
    const [period, setPeriod] = useState('monthly');
    const [applying, setApplying] = useState<Allocation | null>(null);
    const [goalOpen, setGoalOpen] = useState(false);
    const [generating, setGenerating] = useState(false);

    const generateForm = useForm({ task: '', period: 'monthly' });
    const applyForm = useForm({
        task: 'budget_planning',
        name: '',
        amount: '',
        description: '',
        category_id: '',
        target_date: '',
        request_id: '',
    });

    const planningTasks = tasks.filter((task) => task.value !== '');
    const routedTasks = planningTasks.filter((task) => task.routed);
    const canUse = configured && routedTasks.length > 0;

    useEffect(() => {
        if (!pendingRequest) {
            return;
        }

        const poll = router.poll(3000, {
            only: ['suggestion', 'recentRequests', 'pendingRequest'],
        });

        return () => poll.destroy();
    }, [pendingRequest?.id]);

    const run = (task: string) => {
        setGenerating(true);
        generateForm.setData({ task, period });
        generateForm.post(generate().url, {
            preserveScroll: true,
            onFinish: () => setGenerating(false),
        });
    };

    const openApply = (allocation: Allocation) => {
        setApplying(allocation);
        applyForm.setData({
            task: suggestion?.task ?? 'budget_planning',
            name: allocation.category,
            amount: (allocation.suggested_minor / 100).toFixed(2),
            description: '',
            category_id: allocation.category_id
                ? String(allocation.category_id)
                : '',
            target_date: '',
            request_id: suggestion ? String(suggestion.meta.request_id) : '',
        });
        applyForm.clearErrors();
    };

    const submitApply = (event: React.FormEvent) => {
        event.preventDefault();
        applyForm.post(accept().url, {
            preserveScroll: true,
            onSuccess: () => {
                setApplying(null);
                setGoalOpen(false);
            },
        });
    };

    return (
        <>
            <Head title="AI Assistant" />

            <div className="flex flex-1 flex-col gap-6 p-4 md:p-6">
                <div className="flex flex-wrap items-start justify-between gap-3">
                    <Heading
                        title="AI Assistant"
                        description="Optional, privacy-preserving planning help. Every number is a draft until you accept it."
                    />
                    <div className="flex gap-2">
                        {ai.can_manage && (
                            <Button variant="outline" size="sm" asChild>
                                <a href={aiSettings().url}>AI settings</a>
                            </Button>
                        )}
                        {ai.can_view_usage && (
                            <Button variant="outline" size="sm" asChild>
                                <a href={usageIndex().url}>Usage</a>
                            </Button>
                        )}
                    </div>
                </div>

                <AiSetupWarning configured={configured} canManage={ai.can_manage} />

                {aiError && (
                    <div className="flex items-start gap-3 rounded-xl border border-rose-200 bg-rose-50 p-4 text-sm text-rose-800">
                        <CircleAlert className="mt-0.5 size-5 shrink-0" />
                        <div>
                            <p className="font-medium">
                                The assistant could not complete this request
                            </p>
                            <p className="mt-1 opacity-80">{aiError}</p>
                        </div>
                    </div>
                )}

                {pendingRequest && (
                    <div className="flex items-start gap-3 rounded-xl border border-indigo-200 bg-indigo-50 p-4 text-sm text-indigo-800">
                        <Sparkles className="mt-0.5 size-5 shrink-0 animate-pulse" />
                        <div>
                            <p className="font-medium">
                                {pendingRequest.task} is{' '}
                                {pendingRequest.status.toLowerCase()}
                            </p>
                            <p className="mt-1 opacity-80">
                                The request runs in the background. This
                                page refreshes automatically when the draft
                                is ready.
                            </p>
                        </div>
                    </div>
                )}

                <div className="grid gap-3 sm:grid-cols-3">
                    <StatCard
                        label="Planning requests"
                        value={usage.planning_requests.toLocaleString()}
                        icon={Sparkles}
                        tone="accent"
                    />
                    <StatCard
                        label="Failures"
                        value={usage.failures.toLocaleString()}
                        icon={CircleAlert}
                        tone={usage.failures > 0 ? 'warning' : 'default'}
                    />
                    <StatCard
                        label="Privacy policy"
                        value={policyVersion}
                        hint="Aggregate-only planning payloads"
                        icon={Lock}
                    />
                </div>

                <div className="grid gap-4 lg:grid-cols-[1.4fr_1fr]">
                    <section className="space-y-4 rounded-xl border bg-card p-5">
                        <div>
                            <h2 className="font-semibold">
                                Generate a planning draft
                            </h2>
                            <p className="mt-1 text-sm text-muted-foreground">
                                Only expense category labels and aggregate
                                income, expense and net totals leave the
                                application. No accounts, transactions,
                                merchants, statements, names or credentials.
                            </p>
                        </div>

                        <div className="flex flex-wrap items-end gap-3">
                            <div className="space-y-1">
                                <label className="text-xs font-medium text-muted-foreground">
                                    Period
                                </label>
                                <Select
                                    value={period}
                                    onChange={(event) =>
                                        setPeriod(event.target.value)
                                    }
                                    className="w-48"
                                >
                                    <option value="monthly">This month</option>
                                    <option value="next_quarter">
                                        Next 3 months
                                    </option>
                                    <option value="year_to_date">
                                        Year to date
                                    </option>
                                </Select>
                            </div>
                        </div>

                        <div className="grid gap-2 sm:grid-cols-3">
                            {planningTasks.map((task) => {
                                const disabled =
                                    !configured ||
                                    !task.routed ||
                                    generating;
                                const icon =
                                    task.value === 'goal_planning'
                                        ? Target
                                        : task.value === 'investment_planning'
                                          ? TrendingUp
                                          : Banknote;

                                const Icon = icon;

                                return (
                                    <button
                                        type="button"
                                        key={task.value}
                                        disabled={disabled}
                                        onClick={() => run(task.value)}
                                        className={cn(
                                            'flex flex-col items-start gap-2 rounded-xl border p-4 text-left transition',
                                            disabled
                                                ? 'cursor-not-allowed opacity-50'
                                                : 'hover:border-indigo-300 hover:bg-indigo-50/50 dark:hover:bg-indigo-950/30',
                                        )}
                                    >
                                        <Icon className="size-5 text-indigo-600" />
                                        <span className="text-sm font-medium">
                                            {task.label}
                                        </span>
                                        <span className="text-xs text-muted-foreground">
                                            {task.routed
                                                ? task.allow_hosted
                                                    ? 'Local or hosted'
                                                    : 'Local only'
                                                : 'No route configured'}
                                        </span>
                                    </button>
                                );
                            })}
                        </div>

                        {!canUse && (
                            <p className="flex items-center gap-2 rounded-lg border border-dashed px-3 py-2 text-xs text-muted-foreground">
                                <CircleAlert className="size-3.5" />
                                Add an enabled provider and route a planning task
                                to use the assistant.
                            </p>
                        )}

                        <div className="rounded-lg bg-muted/50 p-3 text-xs text-muted-foreground">
                            <p className="font-medium text-foreground">
                                What is shared
                            </p>
                            <ul className="mt-1 list-inside list-disc space-y-0.5">
                                {Object.values(privacyFields).map((field) => (
                                    <li key={field}>{field}</li>
                                ))}
                            </ul>
                        </div>
                    </section>

                    <section className="space-y-3 rounded-xl border bg-card p-5">
                        <h2 className="font-semibold">Recent planning runs</h2>
                        {recentRequests.length === 0 ? (
                            <p className="text-sm text-muted-foreground">
                                No planning requests yet.
                            </p>
                        ) : (
                            <ul className="space-y-2">
                                {recentRequests.map((row) => (
                                    <li
                                        key={row.id}
                                        className="rounded-lg border p-3 text-sm"
                                    >
                                        <div className="flex items-center justify-between gap-2">
                                            <span className="font-medium">
                                                {row.task}
                                            </span>
                                            <Badge
                                                variant="outline"
                                                className={
                                                    statusToneClasses[
                                                        row.status_tone
                                                    ] ??
                                                    statusToneClasses.default
                                                }
                                            >
                                                {row.status_label}
                                            </Badge>
                                        </div>
                                        <p className="mt-1 text-xs text-muted-foreground">
                                            {row.provider ?? '—'} ·{' '}
                                            {row.model ?? '—'} ·{' '}
                                            {row.duration_ms ?? 0}ms
                                        </p>
                                        <p className="text-xs text-muted-foreground">
                                            {row.created_at} ·{' '}
                                            {row.tokens.toLocaleString()} tokens
                                        </p>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </section>
                </div>

                {suggestion && (
                    <section className="space-y-4 rounded-xl border bg-card p-5">
                        <div className="flex flex-wrap items-start justify-between gap-3">
                            <div>
                                <h2 className="flex items-center gap-2 text-lg font-semibold">
                                    <Wand2 className="size-5 text-indigo-600" />
                                    {suggestion.task_label} ·{' '}
                                    {suggestion.period}
                                </h2>
                                <p className="mt-1 text-xs text-muted-foreground">
                                    {suggestion.meta.provider} ·{' '}
                                    {suggestion.meta.model} · policy{' '}
                                    {suggestion.meta.policy_version}
                                    {suggestion.meta.fallback_used
                                        ? ' · fallback used'
                                        : ''}
                                </p>
                            </div>
                            <Badge
                                variant="outline"
                                className="border-amber-200 bg-amber-50 text-amber-700"
                            >
                                Draft · not applied
                            </Badge>
                        </div>

                        <p className="text-sm">{suggestion.summary}</p>

                        <div className="grid gap-3 sm:grid-cols-3">
                            <div className="rounded-lg bg-muted/50 p-3 text-sm">
                                <p className="text-xs text-muted-foreground">
                                    Income
                                </p>
                                <p className="font-semibold">
                                    {formatMoney(
                                        suggestion.payload_preview.totals
                                            .income_minor,
                                        suggestion.currency,
                                    )}
                                </p>
                            </div>
                            <div className="rounded-lg bg-muted/50 p-3 text-sm">
                                <p className="text-xs text-muted-foreground">
                                    Expenses
                                </p>
                                <p className="font-semibold">
                                    {formatMoney(
                                        suggestion.payload_preview.totals
                                            .expenses_minor,
                                        suggestion.currency,
                                    )}
                                </p>
                            </div>
                            <div className="rounded-lg bg-muted/50 p-3 text-sm">
                                <p className="text-xs text-muted-foreground">
                                    Net
                                </p>
                                <p className="font-semibold">
                                    {formatMoney(
                                        suggestion.payload_preview.totals
                                            .net_minor,
                                        suggestion.currency,
                                    )}
                                </p>
                            </div>
                        </div>

                        <div className="overflow-hidden rounded-lg border">
                            <table className="w-full text-sm">
                                <thead className="bg-muted/50 text-left text-xs text-muted-foreground">
                                    <tr>
                                        <th className="px-3 py-2 font-medium">
                                            Category
                                        </th>
                                        <th className="px-3 py-2 font-medium">
                                            Current
                                        </th>
                                        <th className="px-3 py-2 font-medium">
                                            Suggested
                                        </th>
                                        <th className="px-3 py-2" />
                                    </tr>
                                </thead>
                                <tbody className="divide-y">
                                    {suggestion.allocations.map(
                                        (allocation) => (
                                            <tr key={allocation.category}>
                                                <td className="px-3 py-2">
                                                    {allocation.category}
                                                </td>
                                                <td className="px-3 py-2 text-muted-foreground">
                                                    {formatMoney(
                                                        allocation.current_minor,
                                                        suggestion.currency,
                                                    )}
                                                </td>
                                                <td className="px-3 py-2 font-medium">
                                                    {formatMoney(
                                                        allocation.suggested_minor,
                                                        suggestion.currency,
                                                    )}
                                                </td>
                                                <td className="px-3 py-2 text-right">
                                                    {suggestion.task ===
                                                        'budget_planning' && (
                                                        <Button
                                                            size="sm"
                                                            variant="outline"
                                                            onClick={() =>
                                                                openApply(
                                                                    allocation,
                                                                )
                                                            }
                                                        >
                                                            Create budget
                                                        </Button>
                                                    )}
                                                </td>
                                            </tr>
                                        ),
                                    )}
                                </tbody>
                            </table>
                        </div>

                        {suggestion.insights.length > 0 && (
                            <ul className="space-y-1 text-sm">
                                {suggestion.insights.map((insight) => (
                                    <li
                                        key={insight}
                                        className="flex items-start gap-2"
                                    >
                                        <CircleCheck className="mt-0.5 size-4 text-emerald-500" />
                                        {insight}
                                    </li>
                                ))}
                            </ul>
                        )}

                        <p className="text-xs text-muted-foreground">
                            {suggestion.limitations}
                        </p>

                        {suggestion.task === 'goal_planning' && (
                            <Button
                                variant="outline"
                                onClick={() => {
                                    const first = suggestion.allocations[0];
                                    setGoalOpen(true);
                                    applyForm.setData({
                                        task: 'goal_planning',
                                        name: first?.category ?? '',
                                        amount: first
                                            ? (first.suggested_minor / 100).toFixed(
                                                  2,
                                              )
                                            : '',
                                        description: suggestion.summary,
                                        category_id: '',
                                        target_date: '',
                                        request_id: String(
                                            suggestion.meta.request_id,
                                        ),
                                    });
                                }}
                            >
                                <Target className="size-4" />
                                Create goal from draft
                            </Button>
                        )}

                        <p className="flex items-center gap-2 text-xs text-muted-foreground">
                            <Coins className="size-3.5" />
                            This draft is informational. Accepting a row is the
                            only action that creates a record.
                        </p>
                    </section>
                )}
            </div>

            <Dialog
                open={applying !== null}
                onOpenChange={(open) => !open && setApplying(null)}
            >
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Create budget from suggestion</DialogTitle>
                        <DialogDescription>
                            You are explicitly accepting the AI suggestion for{' '}
                            {applying?.category}. Edit the amount before saving.
                        </DialogDescription>
                    </DialogHeader>
                    <form onSubmit={submitApply} className="space-y-4">
                        <div className="space-y-2">
                            <Label htmlFor="apply-name">Budget name</Label>
                            <Input
                                id="apply-name"
                                value={applyForm.data.name}
                                onChange={(event) =>
                                    applyForm.setData(
                                        'name',
                                        event.target.value,
                                    )
                                }
                            />
                            <InputError message={applyForm.errors.name} />
                        </div>
                        <div className="space-y-2">
                            <Label htmlFor="apply-amount">
                                Monthly amount ({currency})
                            </Label>
                            <Input
                                id="apply-amount"
                                type="number"
                                step="0.01"
                                min="0"
                                value={applyForm.data.amount}
                                onChange={(event) =>
                                    applyForm.setData(
                                        'amount',
                                        event.target.value,
                                    )
                                }
                            />
                            <InputError message={applyForm.errors.amount} />
                        </div>
                        <div className="space-y-2">
                            <Label htmlFor="apply-category">Category</Label>
                            <Select
                                id="apply-category"
                                value={applyForm.data.category_id}
                                onChange={(event) =>
                                    applyForm.setData(
                                        'category_id',
                                        event.target.value,
                                    )
                                }
                            >
                                <option value="">No category</option>
                                {categories.map((category) => (
                                    <option
                                        key={category.id}
                                        value={category.id}
                                    >
                                        {category.name}
                                    </option>
                                ))}
                            </Select>
                            <InputError
                                message={applyForm.errors.category_id}
                            />
                        </div>
                        <DialogFooter>
                            <Button
                                type="submit"
                                disabled={applyForm.processing}
                            >
                                Create budget
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            <Dialog open={goalOpen} onOpenChange={setGoalOpen}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Create goal from suggestion</DialogTitle>
                        <DialogDescription>
                            This creates a goal when you confirm it. Nothing is
                            saved automatically.
                        </DialogDescription>
                    </DialogHeader>
                    <form onSubmit={submitApply} className="space-y-4">
                        <div className="space-y-2">
                            <Label htmlFor="goal-name">Goal name</Label>
                            <Input
                                id="goal-name"
                                value={applyForm.data.name}
                                onChange={(event) =>
                                    applyForm.setData(
                                        'name',
                                        event.target.value,
                                    )
                                }
                            />
                            <InputError message={applyForm.errors.name} />
                        </div>
                        <div className="space-y-2">
                            <Label htmlFor="goal-amount">
                                Target amount ({currency})
                            </Label>
                            <Input
                                id="goal-amount"
                                type="number"
                                step="0.01"
                                min="0"
                                value={applyForm.data.amount}
                                onChange={(event) =>
                                    applyForm.setData(
                                        'amount',
                                        event.target.value,
                                    )
                                }
                            />
                            <InputError message={applyForm.errors.amount} />
                        </div>
                        <div className="space-y-2">
                            <Label htmlFor="goal-target">
                                Target date (optional)
                            </Label>
                            <Input
                                id="goal-target"
                                type="date"
                                value={applyForm.data.target_date}
                                onChange={(event) =>
                                    applyForm.setData(
                                        'target_date',
                                        event.target.value,
                                    )
                                }
                            />
                            <InputError
                                message={applyForm.errors.target_date}
                            />
                        </div>
                        <div className="space-y-2">
                            <Label htmlFor="goal-description">
                                Description
                            </Label>
                            <Textarea
                                id="goal-description"
                                value={applyForm.data.description}
                                onChange={(event) =>
                                    applyForm.setData(
                                        'description',
                                        event.target.value,
                                    )
                                }
                            />
                        </div>
                        <DialogFooter>
                            <Button
                                type="submit"
                                disabled={applyForm.processing}
                            >
                                Create goal
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </>
    );
}
