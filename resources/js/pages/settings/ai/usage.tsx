import { Head, Link, router } from '@inertiajs/react';
import {
    Activity,
    ArrowRight,
    Ban,
    CircleAlert,
    Coins,
    Filter,
    ShieldCheck,
} from 'lucide-react';
import { StatCard } from '@/components/finance/stat-card';
import { Select } from '@/components/finance/form-controls';
import { Pagination } from '@/components/finance/pagination';
import Heading from '@/components/heading';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { formatMoney } from '@/lib/format';
import { cn } from '@/lib/utils';
import { index as aiSettings } from '@/routes/settings/ai';
import { index, show } from '@/routes/settings/ai/usage';

type Option = { value: string; label: string };

type RequestRow = {
    id: number;
    task: string;
    task_label: string;
    status: string;
    status_label: string;
    status_tone: string;
    connection: string | null;
    provider: string | null;
    provider_key: string | null;
    is_local: boolean;
    requested_model: string | null;
    actual_model: string | null;
    model: string | null;
    user: string;
    duration_ms: number | null;
    fallback_used: boolean;
    policy_version: string | null;
    policy_decision: string | null;
    error_category: string | null;
    error_message: string | null;
    created_at: string | null;
    tokens: {
        input: number;
        output: number;
        total: number;
        source: string;
        source_label: string;
        cost_minor: number | null;
    };
};

type Paginator = {
    data: RequestRow[];
    links: { url: string | null; label: string; active: boolean }[];
    current_page: number;
    last_page: number;
    total: number;
};

type Summary = {
    requests: number;
    input_tokens: number;
    output_tokens: number;
    total_tokens: number;
    failures: number;
    blocked: number;
    cost_minor: number;
};

type Filters = {
    task?: string;
    status?: string;
    token_source?: string;
    from?: string;
    to?: string;
    scope?: string;
    connection_id?: string;
    q?: string;
};

type Connection = {
    id: number;
    name: string;
    provider: string | null;
    is_local: boolean;
};

type Props = {
    requests: Paginator;
    summary: Summary;
    filters: Filters;
    tasks: Option[];
    statuses: Option[];
    tokenSources: Option[];
    connections: Connection[];
    currency: string;
};

const statusToneClasses: Record<string, string> = {
    positive: 'border-emerald-200 bg-emerald-50 text-emerald-700',
    negative: 'border-rose-200 bg-rose-50 text-rose-700',
    warning: 'border-amber-200 bg-amber-50 text-amber-700',
    default: 'border-slate-200 bg-slate-50 text-slate-600',
};

export default function AiUsage({
    requests,
    summary,
    filters,
    tasks,
    statuses,
    tokenSources,
    connections,
    currency,
}: Props) {
    const applyFilters = (event: React.FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        const data = new FormData(event.currentTarget);
        const query: Record<string, string> = {};

        data.forEach((value, key) => {
            if (String(value).trim() !== '') {
                query[key] = String(value);
            }
        });

        router.get(index().url, query, { preserveState: true, replace: true });
    };

    const clearFilters = () => router.get(index().url);

    return (
        <>
            <Head title="AI Usage" />

            <div className="space-y-6">
                <div className="flex flex-wrap items-start justify-between gap-3">
                    <Heading
                        title="AI Usage"
                        description="Every outbound AI request, its provider and model attribution, policy decision and token accounting."
                    />
                    <Button variant="outline" size="sm" asChild>
                        <a href={aiSettings().url}>Connections</a>
                    </Button>
                </div>

                <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                    <StatCard
                        label="Requests"
                        value={summary.requests.toLocaleString()}
                        icon={Activity}
                    />
                    <StatCard
                        label="Total tokens"
                        value={summary.total_tokens.toLocaleString()}
                        hint={`${summary.input_tokens.toLocaleString()} in · ${summary.output_tokens.toLocaleString()} out`}
                        icon={Coins}
                    />
                    <StatCard
                        label="Failures"
                        value={summary.failures.toLocaleString()}
                        icon={CircleAlert}
                        tone="negative"
                    />
                    <StatCard
                        label="Blocked by policy"
                        value={summary.blocked.toLocaleString()}
                        icon={Ban}
                        tone="warning"
                    />
                </div>

                <form
                    onSubmit={applyFilters}
                    className="grid gap-3 rounded-xl border bg-card p-4 md:grid-cols-3 lg:grid-cols-6"
                >
                    <div className="space-y-1">
                        <label className="text-xs font-medium text-muted-foreground">
                            Task
                        </label>
                        <Select name="task" defaultValue={filters.task ?? ''}>
                            <option value="">All tasks</option>
                            {tasks.map((task) => (
                                <option key={task.value} value={task.value}>
                                    {task.label}
                                </option>
                            ))}
                        </Select>
                    </div>
                    <div className="space-y-1">
                        <label className="text-xs font-medium text-muted-foreground">
                            Status
                        </label>
                        <Select
                            name="status"
                            defaultValue={filters.status ?? ''}
                        >
                            <option value="">All statuses</option>
                            {statuses.map((status) => (
                                <option key={status.value} value={status.value}>
                                    {status.label}
                                </option>
                            ))}
                        </Select>
                    </div>
                    <div className="space-y-1">
                        <label className="text-xs font-medium text-muted-foreground">
                            Connection
                        </label>
                        <Select
                            name="connection_id"
                            defaultValue={filters.connection_id ?? ''}
                        >
                            <option value="">All connections</option>
                            {connections.map((connection) => (
                                <option
                                    key={connection.id}
                                    value={connection.id}
                                >
                                    {connection.name}
                                </option>
                            ))}
                        </Select>
                    </div>
                    <div className="space-y-1">
                        <label className="text-xs font-medium text-muted-foreground">
                            Token source
                        </label>
                        <Select
                            name="token_source"
                            defaultValue={filters.token_source ?? ''}
                        >
                            <option value="">Any</option>
                            {tokenSources.map((source) => (
                                <option key={source.value} value={source.value}>
                                    {source.label}
                                </option>
                            ))}
                        </Select>
                    </div>
                    <div className="space-y-1">
                        <label className="text-xs font-medium text-muted-foreground">
                            From
                        </label>
                        <Input
                            type="date"
                            name="from"
                            defaultValue={filters.from ?? ''}
                        />
                    </div>
                    <div className="space-y-1">
                        <label className="text-xs font-medium text-muted-foreground">
                            To
                        </label>
                        <Input
                            type="date"
                            name="to"
                            defaultValue={filters.to ?? ''}
                        />
                    </div>
                    <div className="space-y-1">
                        <label className="text-xs font-medium text-muted-foreground">
                            Data location
                        </label>
                        <Select name="scope" defaultValue={filters.scope ?? ''}>
                            <option value="">Local & hosted</option>
                            <option value="local">Local only</option>
                            <option value="hosted">Hosted only</option>
                        </Select>
                    </div>
                    <div className="space-y-1 md:col-span-2">
                        <label className="text-xs font-medium text-muted-foreground">
                            Search
                        </label>
                        <Input
                            name="q"
                            defaultValue={filters.q ?? ''}
                            placeholder="Model, provider or user"
                        />
                    </div>
                    <div className="flex items-end gap-2">
                        <Button type="submit" size="sm">
                            <Filter className="size-4" />
                            Apply
                        </Button>
                        <Button
                            type="button"
                            size="sm"
                            variant="ghost"
                            onClick={clearFilters}
                        >
                            Clear
                        </Button>
                    </div>
                </form>

                <div className="overflow-hidden rounded-xl border bg-card">
                    <div className="overflow-x-auto">
                        <table className="w-full text-sm">
                            <thead className="bg-muted/50 text-left text-xs text-muted-foreground">
                                <tr>
                                    <th className="px-4 py-3 font-medium">
                                        Task
                                    </th>
                                    <th className="px-4 py-3 font-medium">
                                        Provider / model
                                    </th>
                                    <th className="px-4 py-3 font-medium">
                                        Status
                                    </th>
                                    <th className="px-4 py-3 font-medium">
                                        Tokens
                                    </th>
                                    <th className="px-4 py-3 font-medium">
                                        When
                                    </th>
                                    <th className="px-4 py-3" />
                                </tr>
                            </thead>
                            <tbody className="divide-y">
                                {requests.data.length === 0 && (
                                    <tr>
                                        <td
                                            colSpan={6}
                                            className="px-4 py-10 text-center text-sm text-muted-foreground"
                                        >
                                            No AI requests match these filters.
                                        </td>
                                    </tr>
                                )}
                                {requests.data.map((row) => (
                                    <tr key={row.id} className="align-top">
                                        <td className="px-4 py-3">
                                            <p className="font-medium">
                                                {row.task_label}
                                            </p>
                                            <p className="text-xs text-muted-foreground">
                                                {row.user}
                                            </p>
                                        </td>
                                        <td className="px-4 py-3">
                                            <p>{row.provider ?? '—'}</p>
                                            <p className="font-mono text-xs text-muted-foreground">
                                                {row.actual_model ??
                                                    row.model ??
                                                    '—'}
                                            </p>
                                            {row.fallback_used && (
                                                <Badge
                                                    variant="outline"
                                                    className="mt-1 border-amber-200 bg-amber-50 text-[10px] text-amber-700"
                                                >
                                                    Fallback
                                                </Badge>
                                            )}
                                        </td>
                                        <td className="px-4 py-3">
                                            <Badge
                                                variant="outline"
                                                className={cn(
                                                    statusToneClasses[
                                                        row.status_tone
                                                    ] ??
                                                        statusToneClasses.default,
                                                )}
                                            >
                                                {row.status_label}
                                            </Badge>
                                            {row.error_category && (
                                                <p className="mt-1 text-xs text-rose-600">
                                                    {row.error_category}
                                                </p>
                                            )}
                                        </td>
                                        <td className="px-4 py-3 tabular-nums">
                                            {row.tokens.total.toLocaleString()}
                                            <p className="text-xs text-muted-foreground">
                                                {row.tokens.source_label}
                                            </p>
                                        </td>
                                        <td className="px-4 py-3 text-xs text-muted-foreground">
                                            {row.created_at ?? '—'}
                                            {row.duration_ms !== null && (
                                                <p>{row.duration_ms}ms</p>
                                            )}
                                        </td>
                                        <td className="px-4 py-3 text-right">
                                            <Button
                                                size="sm"
                                                variant="ghost"
                                                asChild
                                            >
                                                <Link
                                                    href={
                                                        show({
                                                            aiRequest: row.id,
                                                        }).url
                                                    }
                                                >
                                                    <ArrowRight className="size-4" />
                                                </Link>
                                            </Button>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </div>

                <div className="flex flex-wrap items-center justify-between gap-3">
                    <p className="flex items-center gap-2 text-xs text-muted-foreground">
                        <ShieldCheck className="size-4" />
                        {requests.total.toLocaleString()} requests · cost{' '}
                        {formatMoney(summary.cost_minor, currency)}
                    </p>
                    <Pagination links={requests.links} />
                </div>
            </div>
        </>
    );
}
