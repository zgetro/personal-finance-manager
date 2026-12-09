import { Head, useForm } from '@inertiajs/react';
import {
    CircleAlert,
    Cloud,
    Laptop,
    Megaphone,
    ShieldCheck,
    Sparkles,
} from 'lucide-react';
import { useMemo } from 'react';
import Heading from '@/components/heading';
import { Select } from '@/components/finance/form-controls';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { index as aiSettings } from '@/routes/settings/ai';
import { index as rulesIndex } from '@/routes/settings/ai/rules';
import { update } from '@/routes/settings/ai/routing';

type Model = { model_id: string; display_name: string };

type Connection = {
    id: number;
    name: string;
    provider: string | null;
    provider_key: string | null;
    is_local: boolean;
    default_model: string | null;
    capabilities: string[];
    models: Model[];
};

type RouteRow = {
    connection_id: number | null;
    model_override: string | null;
    is_enabled: boolean;
    allow_hosted: boolean;
    allow_transaction_detail: boolean;
    policy_version: string;
};

type Task = {
    task: string;
    label: string;
    group: string;
    data_class: string;
    capabilities: string[];
    default_allow_hosted: boolean;
    route: RouteRow;
};

type Props = {
    connections: Connection[];
    tasks: Task[];
    policyVersion: string;
};

export default function AiRouting({ connections, tasks, policyVersion }: Props) {
    const form = useForm({
        tasks: tasks.map((task) => ({
            task: task.task,
            connection_id: task.route.connection_id
                ? String(task.route.connection_id)
                : '',
            model_override: task.route.model_override ?? '',
            is_enabled: task.route.is_enabled,
            allow_hosted: task.route.allow_hosted,
            allow_transaction_detail: task.route.allow_transaction_detail,
        })),
    });

    const groups = useMemo(() => {
        const result = new Map<string, Task[]>();

        for (const task of tasks) {
            result.set(task.group, [...(result.get(task.group) ?? []), task]);
        }

        return [...result.entries()];
    }, [tasks]);

    const updateRow = (
        index: number,
        patch: Partial<(typeof form.data.tasks)[number]>,
    ) => {
        const next = form.data.tasks.map((row, rowIndex) =>
            rowIndex === index ? { ...row, ...patch } : row,
        );

        form.setData('tasks', next);
    };

    const submit = (event: React.FormEvent) => {
        event.preventDefault();
        form.patch(update().url, { preserveScroll: true });
    };

    return (
        <>
            <Head title="AI Task Routing" />

            <form onSubmit={submit} className="space-y-6">
                <div className="flex flex-wrap items-start justify-between gap-3">
                    <Heading
                        title="AI Task Routing"
                        description="Choose which provider serves each task and what data class it may receive. A task with no route stays unavailable."
                    />
                    <div className="flex gap-2">
                        <Button variant="outline" size="sm" asChild>
                            <a href={aiSettings().url}>Connections</a>
                        </Button>
                        <Button variant="outline" size="sm" asChild>
                            <a href={rulesIndex().url}>Rules</a>
                        </Button>
                    </div>
                </div>

                <div className="rounded-xl border border-indigo-200 bg-indigo-50 p-4 text-sm text-indigo-900 dark:border-indigo-900/60 dark:bg-indigo-950/40 dark:text-indigo-200">
                    <div className="flex items-start gap-3">
                        <ShieldCheck className="mt-0.5 size-5 shrink-0" />
                        <div className="space-y-1">
                            <p className="font-medium">
                                Privacy gateway · policy {policyVersion}
                            </p>
                            <p className="opacity-80">
                                Planning tasks only ever receive aggregate
                                totals and category labels. Transaction-level
                                tasks receive no merchant, account, statement or
                                identity fields unless you explicitly allow them
                                for a local provider. Hosted providers are
                                blocked for transaction data by default.
                            </p>
                        </div>
                    </div>
                </div>

                {connections.length === 0 && (
                    <div className="rounded-xl border border-dashed p-6 text-sm text-muted-foreground">
                        No usable connections. Add and enable a provider before
                        routing tasks.
                    </div>
                )}

                {groups.map(([group, groupTasks]) => (
                    <section key={group} className="space-y-3">
                        <h2 className="text-sm font-semibold tracking-wide text-muted-foreground uppercase">
                            {group}
                        </h2>
                        <div className="space-y-3">
                            {groupTasks.map((task) => {
                                const index = tasks.findIndex(
                                    (candidate) => candidate.task === task.task,
                                );
                                const row = form.data.tasks[index];
                                const connection = connections.find(
                                    (candidate) =>
                                        String(candidate.id) ===
                                        row.connection_id,
                                );
                                const isTransaction =
                                    task.data_class === 'transaction';
                                const hostedRisk =
                                    isTransaction &&
                                    connection !== undefined &&
                                    !connection.is_local &&
                                    row.allow_hosted;

                                return (
                                    <div
                                        key={task.task}
                                        className="rounded-xl border bg-card p-4 shadow-sm"
                                    >
                                        <div className="flex flex-wrap items-start justify-between gap-3">
                                            <div>
                                                <div className="flex flex-wrap items-center gap-2">
                                                    <h3 className="font-medium">
                                                        {task.label}
                                                    </h3>
                                                    <Badge variant="outline">
                                                        {task.data_class}
                                                    </Badge>
                                                    {row.is_enabled &&
                                                    row.connection_id ? (
                                                        <Badge
                                                            variant="outline"
                                                            className="border-emerald-200 bg-emerald-50 text-emerald-700"
                                                        >
                                                            Routed
                                                        </Badge>
                                                    ) : (
                                                        <Badge
                                                            variant="outline"
                                                            className="border-slate-200 bg-slate-50 text-slate-600"
                                                        >
                                                            Unavailable
                                                        </Badge>
                                                    )}
                                                </div>
                                                <p className="mt-1 text-xs text-muted-foreground">
                                                    Requires:{' '}
                                                    {task.capabilities.join(
                                                        ', ',
                                                    )}
                                                </p>
                                            </div>

                                            <label className="flex items-center gap-2 text-sm">
                                                <input
                                                    type="checkbox"
                                                    checked={row.is_enabled}
                                                    onChange={(event) =>
                                                        updateRow(index, {
                                                            is_enabled:
                                                                event.target
                                                                    .checked,
                                                        })
                                                    }
                                                />
                                                Enable this route
                                            </label>
                                        </div>

                                        <div className="mt-4 grid gap-4 lg:grid-cols-2">
                                            <div className="space-y-2">
                                                <Label>
                                                    Provider connection
                                                </Label>
                                                <Select
                                                    value={row.connection_id}
                                                    onChange={(event) =>
                                                        updateRow(index, {
                                                            connection_id:
                                                                event.target
                                                                    .value,
                                                            model_override: '',
                                                        })
                                                    }
                                                >
                                                    <option value="">
                                                        No provider
                                                    </option>
                                                    {connections.map(
                                                        (candidate) => (
                                                            <option
                                                                key={
                                                                    candidate.id
                                                                }
                                                                value={
                                                                    candidate.id
                                                                }
                                                            >
                                                                {candidate.name}
                                                                {candidate.is_local
                                                                    ? ' · local'
                                                                    : ' · hosted'}
                                                            </option>
                                                        ),
                                                    )}
                                                </Select>
                                                {connection && (
                                                    <p className="flex items-center gap-1 text-xs text-muted-foreground">
                                                        {connection.is_local ? (
                                                            <Laptop className="size-3" />
                                                        ) : (
                                                            <Cloud className="size-3" />
                                                        )}
                                                        {connection.provider} ·{' '}
                                                        {connection.default_model ??
                                                            'no default model'}
                                                    </p>
                                                )}
                                            </div>

                                            <div className="space-y-2">
                                                <Label>Model override</Label>
                                                <Select
                                                    value={row.model_override}
                                                    onChange={(event) =>
                                                        updateRow(index, {
                                                            model_override:
                                                                event.target
                                                                    .value,
                                                        })
                                                    }
                                                    disabled={!connection}
                                                >
                                                    <option value="">
                                                        Use connection default
                                                    </option>
                                                    {connection?.models.map(
                                                        (model) => (
                                                            <option
                                                                key={
                                                                    model.model_id
                                                                }
                                                                value={
                                                                    model.model_id
                                                                }
                                                            >
                                                                {
                                                                    model.display_name
                                                                }
                                                            </option>
                                                        ),
                                                    )}
                                                </Select>
                                            </div>
                                        </div>

                                        <div className="mt-4 flex flex-wrap gap-6">
                                            <label className="flex items-center gap-2 text-sm">
                                                <input
                                                    type="checkbox"
                                                    checked={row.allow_hosted}
                                                    onChange={(event) =>
                                                        updateRow(index, {
                                                            allow_hosted:
                                                                event.target
                                                                    .checked,
                                                        })
                                                    }
                                                />
                                                Allow hosted providers
                                            </label>

                                            {isTransaction && (
                                                <label className="flex items-center gap-2 text-sm">
                                                    <input
                                                        type="checkbox"
                                                        checked={
                                                            row.allow_transaction_detail
                                                        }
                                                        onChange={(event) =>
                                                            updateRow(index, {
                                                                allow_transaction_detail:
                                                                    event.target
                                                                        .checked,
                                                            })
                                                        }
                                                    />
                                                    Allow merchant pattern detail
                                                    (local only)
                                                </label>
                                            )}
                                        </div>

                                        {hostedRisk && (
                                            <p className="mt-3 flex items-start gap-2 rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-xs text-amber-800">
                                                <CircleAlert className="mt-0.5 size-3.5 shrink-0" />
                                                Transaction-level data going to a
                                                hosted provider is a privacy
                                                risk. Only enable this if you
                                                understand the provider's data
                                                handling.
                                            </p>
                                        )}
                                    </div>
                                );
                            })}
                        </div>
                    </section>
                ))}

                <div className="flex flex-wrap items-center justify-between gap-3 rounded-xl border bg-card p-4">
                    <p className="flex items-center gap-2 text-xs text-muted-foreground">
                        <Sparkles className="size-4" />
                        <Megaphone className="size-4" />
                        Changing routing never rewrites historical usage
                        records.
                    </p>
                    <Button type="submit" disabled={form.processing}>
                        Save routing
                    </Button>
                </div>
            </form>
        </>
    );
}
