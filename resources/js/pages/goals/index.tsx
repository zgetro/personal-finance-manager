import { Head, router, useForm } from '@inertiajs/react';
import {
    CalendarDays,
    Plus,
    Target,
    Trash2,
    TrendingUp,
    Wallet,
} from 'lucide-react';
import { useState } from 'react';
import InputError from '@/components/input-error';
import { EmptyState } from '@/components/finance/empty-state';
import { ProgressBar } from '@/components/finance/progress-bar';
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
import { formatMoney, today } from '@/lib/format';
import { cn } from '@/lib/utils';
import { destroy, index, store, update } from '@/routes/goals';
import { store as storeContribution } from '@/routes/goals/contributions';

type Contribution = {
    id: number;
    amount_minor: number;
    date: string;
    notes: string | null;
};

type Goal = {
    id: number;
    name: string;
    description: string | null;
    target_minor: number;
    contributed_minor: number;
    remaining_minor: number;
    percent: number;
    currency_code: string;
    start_date: string;
    target_date: string | null;
    priority: string;
    status: string;
    member: string | null;
    contributions: Contribution[];
};

type Member = { value: number; label: string; role: string };
type Priority = { value: string; label: string };

type Props = {
    goals: Goal[];
    members: Member[];
    baseCurrency: string;
    priorities: Priority[];
};

const priorityTone: Record<string, string> = {
    high: 'border-rose-200 bg-rose-50 text-rose-700 dark:border-rose-900 dark:bg-rose-950 dark:text-rose-300',
    medium: 'border-amber-200 bg-amber-50 text-amber-700 dark:border-amber-900 dark:bg-amber-950 dark:text-amber-300',
    low: 'border-sky-200 bg-sky-50 text-sky-700 dark:border-sky-900 dark:bg-sky-950 dark:text-sky-300',
};

const statusTone: Record<string, string> = {
    active: 'border-emerald-200 bg-emerald-50 text-emerald-700 dark:border-emerald-900 dark:bg-emerald-950 dark:text-emerald-300',
    paused: 'border-amber-200 bg-amber-50 text-amber-700 dark:border-amber-900 dark:bg-amber-950 dark:text-amber-300',
    completed: 'border-sky-200 bg-sky-50 text-sky-700 dark:border-sky-900 dark:bg-sky-950 dark:text-sky-300',
};

export default function GoalsIndex({
    goals,
    members,
    baseCurrency,
    priorities,
}: Props) {
    const [createOpen, setCreateOpen] = useState(false);
    const [contributing, setContributing] = useState<Goal | null>(null);

    const createForm = useForm({
        name: '',
        description: '',
        target_amount: '',
        currency_code: baseCurrency,
        start_date: today(),
        target_date: '',
        priority: 'medium',
        member_id: '',
    });

    const contributionForm = useForm({
        amount: '',
        contributed_on: today(),
        notes: '',
    });

    const activeGoals = goals.filter((goal) => goal.status === 'active');
    const totalTarget = activeGoals.reduce(
        (total, goal) => total + goal.target_minor,
        0,
    );
    const totalContributed = activeGoals.reduce(
        (total, goal) => total + goal.contributed_minor,
        0,
    );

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

    const openContribution = (goal: Goal) => {
        setContributing(goal);
        contributionForm.reset();
        contributionForm.clearErrors();
    };

    const submitContribution = (event: React.FormEvent) => {
        event.preventDefault();

        if (!contributing) {
            return;
        }

        contributionForm.post(
            storeContribution({ goal: contributing.id }).url,
            {
                preserveScroll: true,
                onSuccess: () => setContributing(null),
            },
        );
    };

    return (
        <>
            <Head title="Goals" />

            <div className="flex flex-1 flex-col gap-6 p-4 md:p-6">
                <div className="flex flex-col justify-between gap-4 sm:flex-row sm:items-end">
                    <div>
                        <h1 className="text-2xl font-semibold tracking-tight">
                            Savings goals
                        </h1>
                        <p className="mt-1 text-sm text-muted-foreground">
                            Plan for what matters next. Contributions are
                            tracked separately from day-to-day spending.
                        </p>
                    </div>

                    <Dialog open={createOpen} onOpenChange={setCreateOpen}>
                        <DialogTrigger asChild>
                            <Button>
                                <Plus className="size-4" />
                                New goal
                            </Button>
                        </DialogTrigger>
                        <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-lg">
                            <DialogHeader>
                                <DialogTitle>Create a goal</DialogTitle>
                                <DialogDescription>
                                    Set a target and track contributions over
                                    time.
                                </DialogDescription>
                            </DialogHeader>

                            <form
                                onSubmit={submitCreate}
                                className="space-y-4"
                            >
                                <div className="grid gap-2">
                                    <Label htmlFor="goal-name">Name</Label>
                                    <Input
                                        id="goal-name"
                                        value={createForm.data.name}
                                        onChange={(event) =>
                                            createForm.setData(
                                                'name',
                                                event.target.value,
                                            )
                                        }
                                        placeholder="Emergency fund"
                                    />
                                    <InputError
                                        message={createForm.errors.name}
                                    />
                                </div>

                                <div className="grid gap-2">
                                    <Label htmlFor="goal-description">
                                        Description (optional)
                                    </Label>
                                    <Textarea
                                        id="goal-description"
                                        value={createForm.data.description}
                                        onChange={(event) =>
                                            createForm.setData(
                                                'description',
                                                event.target.value,
                                            )
                                        }
                                    />
                                </div>

                                <div className="grid gap-4 sm:grid-cols-2">
                                    <div className="grid gap-2">
                                        <Label htmlFor="goal-target">
                                            Target amount
                                        </Label>
                                        <Input
                                            id="goal-target"
                                            inputMode="decimal"
                                            value={
                                                createForm.data.target_amount
                                            }
                                            onChange={(event) =>
                                                createForm.setData(
                                                    'target_amount',
                                                    event.target.value,
                                                )
                                            }
                                            placeholder="0.00"
                                        />
                                        <InputError
                                            message={
                                                createForm.errors
                                                    .target_amount
                                            }
                                        />
                                    </div>
                                    <div className="grid gap-2">
                                        <Label htmlFor="goal-currency">
                                            Currency
                                        </Label>
                                        <Select
                                            id="goal-currency"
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

                                <div className="grid gap-4 sm:grid-cols-2">
                                    <div className="grid gap-2">
                                        <Label htmlFor="goal-start">
                                            Start date
                                        </Label>
                                        <Input
                                            id="goal-start"
                                            type="date"
                                            value={createForm.data.start_date}
                                            onChange={(event) =>
                                                createForm.setData(
                                                    'start_date',
                                                    event.target.value,
                                                )
                                            }
                                        />
                                        <InputError
                                            message={
                                                createForm.errors.start_date
                                            }
                                        />
                                    </div>
                                    <div className="grid gap-2">
                                        <Label htmlFor="goal-target-date">
                                            Target date (optional)
                                        </Label>
                                        <Input
                                            id="goal-target-date"
                                            type="date"
                                            value={createForm.data.target_date}
                                            onChange={(event) =>
                                                createForm.setData(
                                                    'target_date',
                                                    event.target.value,
                                                )
                                            }
                                        />
                                        <InputError
                                            message={
                                                createForm.errors.target_date
                                            }
                                        />
                                    </div>
                                </div>

                                <div className="grid gap-4 sm:grid-cols-2">
                                    <div className="grid gap-2">
                                        <Label htmlFor="goal-priority">
                                            Priority
                                        </Label>
                                        <Select
                                            id="goal-priority"
                                            value={createForm.data.priority}
                                            onChange={(event) =>
                                                createForm.setData(
                                                    'priority',
                                                    event.target.value,
                                                )
                                            }
                                        >
                                            {priorities.map((priority) => (
                                                <option
                                                    key={priority.value}
                                                    value={priority.value}
                                                >
                                                    {priority.label}
                                                </option>
                                            ))}
                                        </Select>
                                    </div>
                                    <div className="grid gap-2">
                                        <Label htmlFor="goal-member">
                                            Owner (optional)
                                        </Label>
                                        <Select
                                            id="goal-member"
                                            value={createForm.data.member_id}
                                            onChange={(event) =>
                                                createForm.setData(
                                                    'member_id',
                                                    event.target.value,
                                                )
                                            }
                                        >
                                            <option value="">
                                                Shared goal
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
                                        Create goal
                                    </Button>
                                </DialogFooter>
                            </form>
                        </DialogContent>
                    </Dialog>
                </div>

                <div className="grid gap-4 sm:grid-cols-3">
                    <StatCard
                        label="Active goals"
                        value={String(activeGoals.length)}
                        hint={`${goals.length} total`}
                        icon={Target}
                        tone="accent"
                    />
                    <StatCard
                        label="Target"
                        value={formatMoney(totalTarget, baseCurrency)}
                        icon={Wallet}
                    />
                    <StatCard
                        label="Contributed"
                        value={formatMoney(totalContributed, baseCurrency)}
                        hint={
                            totalTarget > 0
                                ? `${Math.round((totalContributed / totalTarget) * 100)}% funded`
                                : undefined
                        }
                        icon={TrendingUp}
                        tone="positive"
                    />
                </div>

                {goals.length === 0 ? (
                    <EmptyState
                        icon={Target}
                        title="No goals yet"
                        description="Create a savings goal and start tracking contributions towards it."
                        action={
                            <Button onClick={() => setCreateOpen(true)} size="sm">
                                Create your first goal
                            </Button>
                        }
                    />
                ) : (
                    <div className="grid gap-4 md:grid-cols-2">
                        {goals.map((goal) => (
                            <div
                                key={goal.id}
                                className={cn(
                                    'flex flex-col gap-4 rounded-xl border bg-card p-5 shadow-sm',
                                    goal.status !== 'active' && 'opacity-75',
                                )}
                            >
                                <div className="flex items-start justify-between gap-3">
                                    <div>
                                        <p className="font-semibold">
                                            {goal.name}
                                        </p>
                                        <div className="mt-1 flex flex-wrap gap-1.5">
                                            <Badge
                                                variant="outline"
                                                className={cn(
                                                    priorityTone[goal.priority],
                                                )}
                                            >
                                                {goal.priority}
                                            </Badge>
                                            <Badge
                                                variant="outline"
                                                className={cn(
                                                    statusTone[goal.status],
                                                )}
                                            >
                                                {goal.status}
                                            </Badge>
                                            {goal.member && (
                                                <Badge variant="outline">
                                                    {goal.member}
                                                </Badge>
                                            )}
                                        </div>
                                    </div>
                                    <Button
                                        variant="ghost"
                                        size="icon"
                                        className="text-rose-600 hover:text-rose-700"
                                        onClick={() => {
                                            if (
                                                window.confirm(
                                                    `Delete ${goal.name}?`,
                                                )
                                            ) {
                                                router.delete(
                                                    destroy({ goal: goal.id })
                                                        .url,
                                                    { preserveScroll: true },
                                                );
                                            }
                                        }}
                                        aria-label={`Delete ${goal.name}`}
                                    >
                                        <Trash2 className="size-4" />
                                    </Button>
                                </div>

                                {goal.description && (
                                    <p className="text-sm text-muted-foreground">
                                        {goal.description}
                                    </p>
                                )}

                                <div>
                                    <div className="flex items-baseline justify-between">
                                        <p className="text-2xl font-semibold tabular-nums">
                                            {formatMoney(
                                                goal.contributed_minor,
                                                goal.currency_code,
                                            )}
                                        </p>
                                        <p className="text-xs text-muted-foreground">
                                            of{' '}
                                            {formatMoney(
                                                goal.target_minor,
                                                goal.currency_code,
                                            )}
                                        </p>
                                    </div>
                                    <ProgressBar
                                        percent={goal.percent}
                                        className="mt-2"
                                    />
                                    <p className="mt-2 text-xs text-muted-foreground">
                                        {goal.percent}% ·{' '}
                                        {formatMoney(
                                            goal.remaining_minor,
                                            goal.currency_code,
                                        )}{' '}
                                        remaining
                                    </p>
                                </div>

                                <div className="flex flex-wrap items-center justify-between gap-2 text-xs text-muted-foreground">
                                    <span className="flex items-center gap-1.5">
                                        <CalendarDays className="size-3.5" />
                                        {goal.start_date}
                                        {goal.target_date
                                            ? ` → ${goal.target_date}`
                                            : ''}
                                    </span>
                                    <Select
                                        className="h-7 w-auto text-xs"
                                        value={goal.status}
                                        onChange={(event) =>
                                            router.patch(
                                                update({ goal: goal.id }).url,
                                                {
                                                    status: event.target.value,
                                                },
                                                { preserveScroll: true },
                                            )
                                        }
                                    >
                                        <option value="active">Active</option>
                                        <option value="paused">Paused</option>
                                        <option value="completed">
                                            Completed
                                        </option>
                                    </Select>
                                </div>

                                {goal.contributions.length > 0 && (
                                    <div className="space-y-1 border-t pt-3">
                                        <p className="text-xs font-medium text-muted-foreground">
                                            Recent contributions
                                        </p>
                                        {goal.contributions.map(
                                            (contribution) => (
                                                <div
                                                    key={contribution.id}
                                                    className="flex items-center justify-between text-xs"
                                                >
                                                    <span className="text-muted-foreground">
                                                        {contribution.date}
                                                        {contribution.notes
                                                            ? ` · ${contribution.notes}`
                                                            : ''}
                                                    </span>
                                                    <span className="font-medium tabular-nums">
                                                        {formatMoney(
                                                            contribution.amount_minor,
                                                            goal.currency_code,
                                                        )}
                                                    </span>
                                                </div>
                                            ),
                                        )}
                                    </div>
                                )}

                                <Button
                                    variant="outline"
                                    size="sm"
                                    className="mt-auto w-full"
                                    onClick={() => openContribution(goal)}
                                >
                                    <Plus className="size-4" />
                                    Add contribution
                                </Button>
                            </div>
                        ))}
                    </div>
                )}
            </div>

            <Dialog
                open={contributing !== null}
                onOpenChange={(open) => !open && setContributing(null)}
            >
                <DialogContent className="sm:max-w-md">
                    <DialogHeader>
                        <DialogTitle>
                            Contribute to {contributing?.name}
                        </DialogTitle>
                        <DialogDescription>
                            Contributions are recorded with the date you choose.
                        </DialogDescription>
                    </DialogHeader>

                    <form
                        onSubmit={submitContribution}
                        className="space-y-4"
                    >
                        <div className="grid gap-2">
                            <Label htmlFor="contribution-amount">
                                Amount ({contributing?.currency_code})
                            </Label>
                            <Input
                                id="contribution-amount"
                                inputMode="decimal"
                                value={contributionForm.data.amount}
                                onChange={(event) =>
                                    contributionForm.setData(
                                        'amount',
                                        event.target.value,
                                    )
                                }
                                placeholder="0.00"
                            />
                            <InputError
                                message={contributionForm.errors.amount}
                            />
                        </div>

                        <div className="grid gap-2">
                            <Label htmlFor="contribution-date">Date</Label>
                            <Input
                                id="contribution-date"
                                type="date"
                                value={
                                    contributionForm.data.contributed_on
                                }
                                onChange={(event) =>
                                    contributionForm.setData(
                                        'contributed_on',
                                        event.target.value,
                                    )
                                }
                            />
                            <InputError
                                message={
                                    contributionForm.errors.contributed_on
                                }
                            />
                        </div>

                        <div className="grid gap-2">
                            <Label htmlFor="contribution-notes">
                                Notes (optional)
                            </Label>
                            <Textarea
                                id="contribution-notes"
                                value={contributionForm.data.notes}
                                onChange={(event) =>
                                    contributionForm.setData(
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
                                onClick={() => setContributing(null)}
                            >
                                Cancel
                            </Button>
                            <Button
                                type="submit"
                                disabled={contributionForm.processing}
                            >
                                Record contribution
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </>
    );
}

GoalsIndex.layout = {
    breadcrumbs: [
        {
            title: 'Goals',
            href: index(),
        },
    ],
};
