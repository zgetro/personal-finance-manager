import { Head, router, useForm } from '@inertiajs/react';
import { Pencil, PiggyBank, Plus, Trash2, Wallet } from 'lucide-react';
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

            <div className="flex flex-1 flex-col gap-6 p-4 md:p-6">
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
                    <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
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
                                    <div className="flex gap-1">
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
