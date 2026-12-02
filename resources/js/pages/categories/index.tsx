import { Head, router, useForm } from '@inertiajs/react';
import {
    Pencil,
    Plus,
    Sparkles,
    Tags,
    Trash2,
    Wand2,
} from 'lucide-react';
import { useMemo, useState } from 'react';
import InputError from '@/components/input-error';
import { EmptyState } from '@/components/finance/empty-state';
import { Select } from '@/components/finance/form-controls';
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
import { cn } from '@/lib/utils';
import { index, store, update, destroy } from '@/routes/categories';
import {
    destroy as destroyRule,
    store as storeRule,
} from '@/routes/categories/rules';

type Category = {
    id: number;
    name: string;
    type: string;
    type_label: string;
    color: string;
    icon: string | null;
    is_system: boolean;
    is_active: boolean;
    transactions_count: number;
};

type Rule = {
    id: number;
    name: string;
    match_field: string;
    match_type: string;
    match_value: string;
    category: string;
    category_color: string | null;
    priority: number;
    is_active: boolean;
    times_applied: number;
};

type Option = { value: string; label: string };

type Props = {
    categories: Category[];
    rules: Rule[];
    types: Option[];
    matchFields: Option[];
    matchTypes: Option[];
};

export default function CategoriesIndex({
    categories,
    rules,
    types,
    matchFields,
    matchTypes,
}: Props) {
    const [createOpen, setCreateOpen] = useState(false);
    const [ruleOpen, setRuleOpen] = useState(false);
    const [editing, setEditing] = useState<Category | null>(null);

    const createForm = useForm({
        name: '',
        type: 'expense',
        color: '#64748b',
        icon: 'tag',
    });

    const editForm = useForm({
        name: '',
        color: '#64748b',
        is_active: true,
    });

    const ruleForm = useForm({
        name: '',
        match_field: 'description',
        match_type: 'contains',
        match_value: '',
        category_id: '',
        priority: '10',
    });

    const groups = useMemo(() => {
        return categories.reduce<Record<string, Category[]>>((acc, category) => {
            acc[category.type_label] = acc[category.type_label] ?? [];
            acc[category.type_label].push(category);

            return acc;
        }, {});
    }, [categories]);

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

    const openEdit = (category: Category) => {
        setEditing(category);
        editForm.setData({
            name: category.name,
            color: category.color,
            is_active: category.is_active,
        });
        editForm.clearErrors();
    };

    const submitEdit = (event: React.FormEvent) => {
        event.preventDefault();

        if (!editing) {
            return;
        }

        editForm.patch(update({ category: editing.id }).url, {
            preserveScroll: true,
            onSuccess: () => setEditing(null),
        });
    };

    const submitRule = (event: React.FormEvent) => {
        event.preventDefault();
        ruleForm.post(storeRule().url, {
            preserveScroll: true,
            onSuccess: () => {
                setRuleOpen(false);
                ruleForm.reset();
            },
        });
    };

    const expenseCategories = categories.filter(
        (category) => category.type === 'expense',
    );

    return (
        <>
            <Head title="Categories" />

            <div className="flex flex-1 flex-col gap-6 p-4 md:p-6">
                <div className="flex flex-col justify-between gap-4 sm:flex-row sm:items-end">
                    <div>
                        <h1 className="text-2xl font-semibold tracking-tight">
                            Categories & rules
                        </h1>
                        <p className="mt-1 text-sm text-muted-foreground">
                            Deterministic keyword rules run locally during
                            imports. Suggestions show their source and are never
                            auto-posted.
                        </p>
                    </div>

                    <Dialog open={createOpen} onOpenChange={setCreateOpen}>
                        <DialogTrigger asChild>
                            <Button>
                                <Plus className="size-4" />
                                New category
                            </Button>
                        </DialogTrigger>
                        <DialogContent className="sm:max-w-md">
                            <DialogHeader>
                                <DialogTitle>Add a category</DialogTitle>
                                <DialogDescription>
                                    Categories are scoped to your household.
                                </DialogDescription>
                            </DialogHeader>

                            <form onSubmit={submitCreate} className="space-y-4">
                                <div className="grid gap-2">
                                    <Label htmlFor="category-name">Name</Label>
                                    <Input
                                        id="category-name"
                                        value={createForm.data.name}
                                        onChange={(event) =>
                                            createForm.setData(
                                                'name',
                                                event.target.value,
                                            )
                                        }
                                        placeholder="Groceries"
                                    />
                                    <InputError
                                        message={createForm.errors.name}
                                    />
                                </div>

                                <div className="grid gap-4 sm:grid-cols-2">
                                    <div className="grid gap-2">
                                        <Label htmlFor="category-type">
                                            Type
                                        </Label>
                                        <Select
                                            id="category-type"
                                            value={createForm.data.type}
                                            onChange={(event) =>
                                                createForm.setData(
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
                                        <InputError
                                            message={createForm.errors.type}
                                        />
                                    </div>

                                    <div className="grid gap-2">
                                        <Label htmlFor="category-color">
                                            Colour
                                        </Label>
                                        <Input
                                            id="category-color"
                                            type="color"
                                            className="h-9 w-full cursor-pointer p-1"
                                            value={createForm.data.color}
                                            onChange={(event) =>
                                                createForm.setData(
                                                    'color',
                                                    event.target.value,
                                                )
                                            }
                                        />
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
                                        Add category
                                    </Button>
                                </DialogFooter>
                            </form>
                        </DialogContent>
                    </Dialog>
                </div>

                <div className="grid gap-4 sm:grid-cols-3">
                    <div className="rounded-xl border bg-card p-5 shadow-sm">
                        <p className="text-sm text-muted-foreground">
                            Categories
                        </p>
                        <p className="mt-1 text-2xl font-semibold">
                            {categories.length}
                        </p>
                        <p className="mt-1 text-xs text-muted-foreground">
                            {expenseCategories.length} spending categories
                        </p>
                    </div>
                    <div className="rounded-xl border bg-card p-5 shadow-sm">
                        <p className="text-sm text-muted-foreground">
                            Active rules
                        </p>
                        <p className="mt-1 text-2xl font-semibold">
                            {rules.filter((rule) => rule.is_active).length}
                        </p>
                        <p className="mt-1 text-xs text-muted-foreground">
                            Applied to future imports only
                        </p>
                    </div>
                    <div className="rounded-xl border bg-card p-5 shadow-sm">
                        <p className="text-sm text-muted-foreground">
                            Categorised entries
                        </p>
                        <p className="mt-1 text-2xl font-semibold">
                            {categories.reduce(
                                (total, category) =>
                                    total + category.transactions_count,
                                0,
                            )}
                        </p>
                        <p className="mt-1 text-xs text-muted-foreground">
                            Across all categories
                        </p>
                    </div>
                </div>

                <section className="rounded-xl border bg-card shadow-sm">
                    <div className="border-b px-5 py-4">
                        <h2 className="flex items-center gap-2 font-semibold">
                            <Tags className="size-4" />
                            Categories
                        </h2>
                        <p className="text-sm text-muted-foreground">
                            System categories can be renamed or deactivated but
                            not deleted while in use.
                        </p>
                    </div>

                    {categories.length === 0 ? (
                        <div className="p-5">
                            <EmptyState
                                icon={Tags}
                                title="No categories yet"
                                description="Create your first category to organise spending and income."
                            />
                        </div>
                    ) : (
                        <div className="divide-y">
                            {Object.entries(groups).map(
                                ([label, group]) => (
                                    <div key={label} className="px-5 py-4">
                                        <p className="mb-3 text-xs font-medium tracking-wide text-muted-foreground uppercase">
                                            {label}
                                        </p>
                                        <div className="grid gap-2 sm:grid-cols-2 xl:grid-cols-3">
                                            {group.map((category) => (
                                                <div
                                                    key={category.id}
                                                    className={cn(
                                                        'flex items-center justify-between gap-3 rounded-lg border px-3 py-2.5',
                                                        !category.is_active &&
                                                            'opacity-60',
                                                    )}
                                                >
                                                    <div className="flex min-w-0 items-center gap-3">
                                                        <span
                                                            className="size-3 shrink-0 rounded-full"
                                                            style={{
                                                                backgroundColor:
                                                                    category.color,
                                                            }}
                                                        />
                                                        <div className="min-w-0">
                                                            <p className="flex items-center gap-2 truncate text-sm font-medium">
                                                                {
                                                                    category.name
                                                                }
                                                                {category.is_system && (
                                                                    <Badge
                                                                        variant="outline"
                                                                        className="text-[10px]"
                                                                    >
                                                                        System
                                                                    </Badge>
                                                                )}
                                                                {!category.is_active && (
                                                                    <Badge
                                                                        variant="secondary"
                                                                        className="text-[10px]"
                                                                    >
                                                                        Inactive
                                                                    </Badge>
                                                                )}
                                                            </p>
                                                            <p className="text-xs text-muted-foreground">
                                                                {
                                                                    category.transactions_count
                                                                }{' '}
                                                                transaction(s)
                                                            </p>
                                                        </div>
                                                    </div>

                                                    <div className="flex items-center gap-1">
                                                        <Button
                                                            variant="ghost"
                                                            size="icon"
                                                            onClick={() =>
                                                                openEdit(
                                                                    category,
                                                                )
                                                            }
                                                            aria-label={`Edit ${category.name}`}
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
                                                                        `Delete ${category.name}? If it is in use it will be deactivated instead.`,
                                                                    )
                                                                ) {
                                                                    router.delete(
                                                                        destroy(
                                                                            {
                                                                                category:
                                                                                    category.id,
                                                                            },
                                                                        ).url,
                                                                        {
                                                                            preserveScroll: true,
                                                                        },
                                                                    );
                                                                }
                                                            }}
                                                            aria-label={`Delete ${category.name}`}
                                                        >
                                                            <Trash2 className="size-4" />
                                                        </Button>
                                                    </div>
                                                </div>
                                            ))}
                                        </div>
                                    </div>
                                ),
                            )}
                        </div>
                    )}
                </section>

                <section className="rounded-xl border bg-card shadow-sm">
                    <div className="flex flex-wrap items-center justify-between gap-3 border-b px-5 py-4">
                        <div>
                            <h2 className="flex items-center gap-2 font-semibold">
                                <Wand2 className="size-4" />
                                Categorisation rules
                            </h2>
                            <p className="text-sm text-muted-foreground">
                                Local keyword matching — no cloud model is
                                involved.
                            </p>
                        </div>

                        <Dialog open={ruleOpen} onOpenChange={setRuleOpen}>
                            <DialogTrigger asChild>
                                <Button variant="outline" size="sm">
                                    <Plus className="size-4" />
                                    New rule
                                </Button>
                            </DialogTrigger>
                            <DialogContent className="sm:max-w-md">
                                <DialogHeader>
                                    <DialogTitle>
                                        Create a categorisation rule
                                    </DialogTitle>
                                    <DialogDescription>
                                        Rules are applied to newly imported rows
                                        before you review them.
                                    </DialogDescription>
                                </DialogHeader>

                                <form
                                    onSubmit={submitRule}
                                    className="space-y-4"
                                >
                                    <div className="grid gap-2">
                                        <Label htmlFor="rule-name">Name</Label>
                                        <Input
                                            id="rule-name"
                                            value={ruleForm.data.name}
                                            onChange={(event) =>
                                                ruleForm.setData(
                                                    'name',
                                                    event.target.value,
                                                )
                                            }
                                            placeholder="Swiggy orders"
                                        />
                                        <InputError
                                            message={ruleForm.errors.name}
                                        />
                                    </div>

                                    <div className="grid gap-4 sm:grid-cols-2">
                                        <div className="grid gap-2">
                                            <Label htmlFor="rule-field">
                                                Field
                                            </Label>
                                            <Select
                                                id="rule-field"
                                                value={
                                                    ruleForm.data.match_field
                                                }
                                                onChange={(event) =>
                                                    ruleForm.setData(
                                                        'match_field',
                                                        event.target.value,
                                                    )
                                                }
                                            >
                                                {matchFields.map((field) => (
                                                    <option
                                                        key={field.value}
                                                        value={field.value}
                                                    >
                                                        {field.label}
                                                    </option>
                                                ))}
                                            </Select>
                                        </div>
                                        <div className="grid gap-2">
                                            <Label htmlFor="rule-type">
                                                Match
                                            </Label>
                                            <Select
                                                id="rule-type"
                                                value={ruleForm.data.match_type}
                                                onChange={(event) =>
                                                    ruleForm.setData(
                                                        'match_type',
                                                        event.target.value,
                                                    )
                                                }
                                            >
                                                {matchTypes.map((type) => (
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
                                        <Label htmlFor="rule-value">
                                            Value
                                        </Label>
                                        <Input
                                            id="rule-value"
                                            value={ruleForm.data.match_value}
                                            onChange={(event) =>
                                                ruleForm.setData(
                                                    'match_value',
                                                    event.target.value,
                                                )
                                            }
                                            placeholder="swiggy"
                                        />
                                        <InputError
                                            message={
                                                ruleForm.errors.match_value
                                            }
                                        />
                                    </div>

                                    <div className="grid gap-2">
                                        <Label htmlFor="rule-category">
                                            Assign category
                                        </Label>
                                        <Select
                                            id="rule-category"
                                            value={ruleForm.data.category_id}
                                            onChange={(event) =>
                                                ruleForm.setData(
                                                    'category_id',
                                                    event.target.value,
                                                )
                                            }
                                        >
                                            <option value="">Choose…</option>
                                            {categories
                                                .filter(
                                                    (category) =>
                                                        category.is_active,
                                                )
                                                .map((category) => (
                                                    <option
                                                        key={category.id}
                                                        value={category.id}
                                                    >
                                                        {category.name}
                                                    </option>
                                                ))}
                                        </Select>
                                        <InputError
                                            message={
                                                ruleForm.errors.category_id
                                            }
                                        />
                                    </div>

                                    <div className="grid gap-2">
                                        <Label htmlFor="rule-priority">
                                            Priority
                                        </Label>
                                        <Input
                                            id="rule-priority"
                                            type="number"
                                            min={0}
                                            max={100}
                                            value={ruleForm.data.priority}
                                            onChange={(event) =>
                                                ruleForm.setData(
                                                    'priority',
                                                    event.target.value,
                                                )
                                            }
                                        />
                                        <InputError
                                            message={
                                                ruleForm.errors.priority
                                            }
                                        />
                                    </div>

                                    <DialogFooter>
                                        <Button
                                            type="button"
                                            variant="outline"
                                            onClick={() => setRuleOpen(false)}
                                        >
                                            Cancel
                                        </Button>
                                        <Button
                                            type="submit"
                                            disabled={ruleForm.processing}
                                        >
                                            Create rule
                                        </Button>
                                    </DialogFooter>
                                </form>
                            </DialogContent>
                        </Dialog>
                    </div>

                    {rules.length === 0 ? (
                        <div className="p-5">
                            <EmptyState
                                icon={Sparkles}
                                title="No rules yet"
                                description="Add keyword rules to suggest categories automatically during imports."
                            />
                        </div>
                    ) : (
                        <div className="divide-y">
                            {rules.map((rule) => (
                                <div
                                    key={rule.id}
                                    className="flex flex-wrap items-center justify-between gap-3 px-5 py-3"
                                >
                                    <div className="min-w-0">
                                        <p className="truncate text-sm font-medium">
                                            {rule.name}
                                        </p>
                                        <p className="text-xs text-muted-foreground">
                                            {rule.match_field}{' '}
                                            {rule.match_type.replace('_', ' ')}{' '}
                                            “{rule.match_value}” → {rule.category}
                                        </p>
                                    </div>
                                    <div className="flex items-center gap-3">
                                        <span className="flex items-center gap-1.5 text-xs text-muted-foreground">
                                            <span
                                                className="size-2.5 rounded-full"
                                                style={{
                                                    backgroundColor:
                                                        rule.category_color ??
                                                        '#94a3b8',
                                                }}
                                            />
                                            {rule.category}
                                        </span>
                                        <Badge variant="outline">
                                            Priority {rule.priority}
                                        </Badge>
                                        <span className="text-xs text-muted-foreground">
                                            {rule.times_applied} applied
                                        </span>
                                        <Button
                                            variant="ghost"
                                            size="icon"
                                            className="text-rose-600 hover:text-rose-700"
                                            onClick={() =>
                                                router.delete(
                                                    destroyRule({
                                                        rule: rule.id,
                                                    }).url,
                                                    { preserveScroll: true },
                                                )
                                            }
                                            aria-label={`Delete ${rule.name}`}
                                        >
                                            <Trash2 className="size-4" />
                                        </Button>
                                    </div>
                                </div>
                            ))}
                        </div>
                    )}
                </section>
            </div>

            <Dialog
                open={editing !== null}
                onOpenChange={(open) => !open && setEditing(null)}
            >
                <DialogContent className="sm:max-w-md">
                    <DialogHeader>
                        <DialogTitle>Edit category</DialogTitle>
                        <DialogDescription>
                            Deactivating keeps historical transactions intact.
                        </DialogDescription>
                    </DialogHeader>

                    <form onSubmit={submitEdit} className="space-y-4">
                        <div className="grid gap-2">
                            <Label htmlFor="edit-name">Name</Label>
                            <Input
                                id="edit-name"
                                value={editForm.data.name}
                                onChange={(event) =>
                                    editForm.setData(
                                        'name',
                                        event.target.value,
                                    )
                                }
                            />
                            <InputError message={editForm.errors.name} />
                        </div>

                        <div className="grid gap-4 sm:grid-cols-2">
                            <div className="grid gap-2">
                                <Label htmlFor="edit-color">Colour</Label>
                                <Input
                                    id="edit-color"
                                    type="color"
                                    className="h-9 w-full cursor-pointer p-1"
                                    value={editForm.data.color}
                                    onChange={(event) =>
                                        editForm.setData(
                                            'color',
                                            event.target.value,
                                        )
                                    }
                                />
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="edit-active">Status</Label>
                                <Select
                                    id="edit-active"
                                    value={
                                        editForm.data.is_active ? '1' : '0'
                                    }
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

CategoriesIndex.layout = {
    breadcrumbs: [
        {
            title: 'Categories',
            href: index(),
        },
    ],
};
