import { Head, Link, router, useForm } from '@inertiajs/react';
import {
    Activity,
    CircleAlert,
    CircleCheck,
    CircleX,
    DatabaseBackup,
    ExternalLink,
    KeyRound,
    PlugZap,
    Puzzle,
    RefreshCw,
    ShieldCheck,
    Trash2,
} from 'lucide-react';
import InputError from '@/components/input-error';
import Heading from '@/components/heading';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { index as backupsIndex } from '@/routes/settings/backups';
import { check, index, toggle } from '@/routes/settings/plugins';
import {
    destroy as destroyApiKey,
    store as storeApiKey,
} from '@/routes/settings/plugins/dependencies/key';

type Dependency = {
    key: string;
    name: string;
    provider: string | null;
    endpoint: string | null;
    is_third_party: boolean;
    is_free: boolean;
    requires_api_key: boolean;
    registration_url: string | null;
    docs_url: string | null;
    has_api_key: boolean;
    api_key_hint: string | null;
    api_key_set_at: string | null;
    status: string;
    status_message: string | null;
    last_checked_at: string | null;
};

type UsageEntry = {
    id: number;
    dependency_key: string;
    method: string;
    endpoint: string;
    status_code: number | null;
    success: boolean;
    duration_ms: number | null;
    api_key_fingerprint: string | null;
    occurred_at: string | null;
};

type Usage = {
    calls_24h: number;
    failures_24h: number;
    last_call_at: string | null;
    recent: UsageEntry[];
};

type Plugin = {
    id: number;
    key: string;
    name: string;
    description: string;
    version: string;
    provider: string | null;
    is_third_party: boolean;
    is_enabled: boolean;
    status: string;
    status_message: string | null;
    last_checked_at: string | null;
    dependencies: Dependency[];
    usage: Usage;
    last_rate_update: string | null;
    stored_pairs: number | null;
};

type Props = {
    plugins: Plugin[];
    canManage: boolean;
    baseCurrency: string;
    supportedCurrencies: { value: string; label: string }[];
};

const statusStyles: Record<string, string> = {
    healthy: 'border-emerald-200 bg-emerald-50 text-emerald-700',
    degraded: 'border-amber-200 bg-amber-50 text-amber-700',
    unavailable: 'border-rose-200 bg-rose-50 text-rose-700',
    disabled: 'border-slate-200 bg-slate-50 text-slate-600',
    unknown: 'border-slate-200 bg-slate-50 text-slate-600',
};

const statusLabels: Record<string, string> = {
    healthy: 'Healthy',
    degraded: 'Degraded',
    unavailable: 'Unavailable',
    disabled: 'Disabled',
    unknown: 'Not checked yet',
};

function StatusIcon({ status }: { status: string }) {
    if (status === 'healthy') {
        return <CircleCheck className="size-4" />;
    }

    if (status === 'unavailable') {
        return <CircleX className="size-4" />;
    }

    return <CircleAlert className="size-4" />;
}

function StatusPill({
    status,
    message,
}: {
    status: string;
    message?: string | null;
}) {
    return (
        <span
            className={`inline-flex items-center gap-1.5 rounded-full border px-2.5 py-1 text-xs font-medium ${statusStyles[status] ?? statusStyles.unknown}`}
        >
            <StatusIcon status={status} />
            {message || statusLabels[status] || status.replace('_', ' ')}
        </span>
    );
}

function DependencyCard({
    pluginKey,
    dependency,
    canManage,
    pluginEnabled,
}: {
    pluginKey: string;
    dependency: Dependency;
    canManage: boolean;
    pluginEnabled: boolean;
}) {
    const keyForm = useForm({ api_key: '' });

    const saveKey = (event: React.FormEvent) => {
        event.preventDefault();
        keyForm.put(
            storeApiKey({ key: pluginKey, dependency: dependency.key }).url,
            {
                preserveScroll: true,
                onSuccess: () => keyForm.reset(),
            },
        );
    };

    const removeKey = () => {
        if (
            !window.confirm(`Remove the saved API key for ${dependency.name}?`)
        ) {
            return;
        }

        router.delete(
            destroyApiKey({ key: pluginKey, dependency: dependency.key }).url,
            { preserveScroll: true },
        );
    };

    return (
        <div className="rounded-lg border bg-muted/20 p-4">
            <div className="flex flex-wrap items-start justify-between gap-2">
                <div>
                    <p className="flex flex-wrap items-center gap-2 text-sm font-medium">
                        {dependency.name}
                        {dependency.is_third_party && (
                            <Badge variant="secondary">Third-party</Badge>
                        )}
                        <Badge
                            variant={
                                dependency.is_free ? 'outline' : 'destructive'
                            }
                        >
                            {dependency.is_free ? 'Free tier' : 'Paid API'}
                        </Badge>
                        {dependency.requires_api_key ? (
                            <Badge variant="outline">API key required</Badge>
                        ) : (
                            <Badge variant="outline">No key needed</Badge>
                        )}
                    </p>
                    <p className="mt-1 text-xs text-muted-foreground">
                        {dependency.provider ?? 'Unknown provider'}
                        {dependency.endpoint && (
                            <span className="mt-0.5 block font-mono text-[11px] break-all text-muted-foreground/80">
                                {dependency.endpoint}
                            </span>
                        )}
                    </p>
                </div>

                <StatusPill
                    status={dependency.status}
                    message={dependency.status_message}
                />
            </div>

            <p className="mt-2 text-xs text-muted-foreground">
                Last checked: {dependency.last_checked_at ?? 'Never'}
            </p>

            {dependency.docs_url && (
                <a
                    href={dependency.docs_url}
                    target="_blank"
                    rel="noreferrer"
                    className="mt-1 inline-flex items-center gap-1 text-xs text-primary hover:underline"
                >
                    Provider docs
                    <ExternalLink className="size-3" />
                </a>
            )}

            {dependency.requires_api_key || dependency.has_api_key ? (
                <div className="mt-3 rounded-md border bg-background p-3">
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <p className="flex items-center gap-1.5 text-xs font-medium">
                            <KeyRound className="size-3.5" />
                            API key
                        </p>
                        {dependency.has_api_key ? (
                            <span className="text-xs text-muted-foreground">
                                {dependency.api_key_hint} · saved{' '}
                                {dependency.api_key_set_at ?? 'recently'}
                            </span>
                        ) : (
                            <span className="text-xs text-muted-foreground">
                                No key saved
                            </span>
                        )}
                    </div>

                    {dependency.registration_url && (
                        <a
                            href={dependency.registration_url}
                            target="_blank"
                            rel="noreferrer"
                            className="mt-1 inline-flex items-center gap-1 text-xs text-primary hover:underline"
                        >
                            Register for a key
                            <ExternalLink className="size-3" />
                        </a>
                    )}

                    {canManage && (
                        <form
                            onSubmit={saveKey}
                            className="mt-3 flex flex-wrap items-end gap-2"
                        >
                            <div className="grid min-w-52 flex-1 gap-2">
                                <Label
                                    htmlFor={`api-key-${pluginKey}-${dependency.key}`}
                                    className="text-xs"
                                >
                                    {dependency.has_api_key
                                        ? 'Replace key'
                                        : 'Add key'}
                                </Label>
                                <Input
                                    id={`api-key-${pluginKey}-${dependency.key}`}
                                    type="password"
                                    autoComplete="off"
                                    value={keyForm.data.api_key}
                                    onChange={(event) =>
                                        keyForm.setData(
                                            'api_key',
                                            event.target.value,
                                        )
                                    }
                                    placeholder="Paste the provider API key"
                                />
                                <InputError message={keyForm.errors.api_key} />
                            </div>
                            <Button
                                type="submit"
                                size="sm"
                                disabled={keyForm.processing}
                            >
                                Save key
                            </Button>
                            {dependency.has_api_key && (
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    className="text-rose-600 hover:text-rose-700"
                                    onClick={removeKey}
                                >
                                    <Trash2 className="size-3.5" />
                                    Remove
                                </Button>
                            )}
                        </form>
                    )}
                </div>
            ) : (
                <p className="mt-2 flex items-center gap-1.5 text-xs text-muted-foreground">
                    <ShieldCheck className="size-3.5" />
                    This provider is free and does not require credentials.
                </p>
            )}

            <p className="mt-2 flex items-center gap-1.5 text-[11px] text-muted-foreground">
                <Activity className="size-3" />
                API calls for this dependency are logged with status, latency
                and a key fingerprint — never the key itself.
            </p>

            {!pluginEnabled && (
                <p className="mt-2 text-[11px] text-muted-foreground">
                    Enable the plugin to run live status checks.
                </p>
            )}
        </div>
    );
}

export default function PluginsSettings({
    plugins,
    canManage,
    baseCurrency,
    supportedCurrencies,
}: Props) {
    const setEnabled = (plugin: Plugin, enabled: boolean) => {
        router.patch(
            toggle({ key: plugin.key }).url,
            { enabled },
            { preserveScroll: true },
        );
    };

    const runCheck = (plugin: Plugin) => {
        router.post(
            check({ key: plugin.key }).url,
            {},
            { preserveScroll: true },
        );
    };

    return (
        <>
            <Head title="Plugins" />

            <div className="space-y-8">
                <Heading
                    variant="small"
                    title="Plugins"
                    description="Optional capabilities that extend the household. Plugins are opt-in, can be switched off at any time, and declare any third-party APIs they depend on."
                />

                <p className="rounded-lg bg-muted/60 p-3 text-xs text-muted-foreground">
                    Your base currency is <strong>{baseCurrency}</strong>. The
                    multi-currency plugin supports{' '}
                    {supportedCurrencies
                        .map((currency) => currency.value)
                        .join(', ')}
                    . Third-party dependencies can be free or paid, may require
                    an API key, and every request is logged below.
                </p>

                <div className="space-y-6">
                    {plugins.map((plugin) => (
                        <section
                            key={plugin.key}
                            className="rounded-xl border bg-card p-5 shadow-sm"
                        >
                            <div className="flex flex-wrap items-start justify-between gap-3">
                                <div className="flex items-start gap-3">
                                    <span className="mt-0.5 flex size-9 shrink-0 items-center justify-center rounded-lg bg-muted">
                                        <Puzzle className="size-4" />
                                    </span>
                                    <div>
                                        <h2 className="flex flex-wrap items-center gap-2 font-semibold">
                                            {plugin.name}
                                            <Badge variant="outline">
                                                v{plugin.version}
                                            </Badge>
                                            <Badge
                                                variant={
                                                    plugin.is_third_party
                                                        ? 'secondary'
                                                        : 'outline'
                                                }
                                            >
                                                {plugin.is_third_party
                                                    ? 'Third-party plugin'
                                                    : 'Built-in plugin'}
                                            </Badge>
                                        </h2>
                                        <p className="mt-1 max-w-xl text-sm text-muted-foreground">
                                            {plugin.description}
                                        </p>
                                    </div>
                                </div>

                                <label className="flex cursor-pointer items-center gap-2 text-sm">
                                    <input
                                        type="checkbox"
                                        className="size-4 accent-slate-900 dark:accent-slate-100"
                                        checked={plugin.is_enabled}
                                        disabled={!canManage}
                                        onChange={(event) =>
                                            setEnabled(
                                                plugin,
                                                event.target.checked,
                                            )
                                        }
                                    />
                                    {plugin.is_enabled ? 'Enabled' : 'Disabled'}
                                </label>
                            </div>

                            <dl className="mt-4 grid gap-3 text-xs sm:grid-cols-2 lg:grid-cols-4">
                                <div>
                                    <dt className="text-muted-foreground">
                                        Status
                                    </dt>
                                    <dd className="mt-0.5 font-medium">
                                        {statusLabels[plugin.status] ??
                                            plugin.status}
                                    </dd>
                                </div>
                                <div>
                                    <dt className="text-muted-foreground">
                                        Last checked
                                    </dt>
                                    <dd className="mt-0.5 font-medium">
                                        {plugin.last_checked_at ?? 'Never'}
                                    </dd>
                                </div>
                                {plugin.stored_pairs !== null ? (
                                    <>
                                        <div>
                                            <dt className="text-muted-foreground">
                                                Rates updated
                                            </dt>
                                            <dd className="mt-0.5 font-medium">
                                                {plugin.last_rate_update ??
                                                    'No rates stored'}
                                            </dd>
                                        </div>
                                        <div>
                                            <dt className="text-muted-foreground">
                                                Stored pairs
                                            </dt>
                                            <dd className="mt-0.5 font-medium">
                                                {plugin.stored_pairs}
                                            </dd>
                                        </div>
                                    </>
                                ) : (
                                    <div>
                                        <dt className="text-muted-foreground">
                                            Type
                                        </dt>
                                        <dd className="mt-0.5 font-medium">
                                            {plugin.is_third_party
                                                ? 'External'
                                                : 'Internal'}
                                        </dd>
                                    </div>
                                )}
                            </dl>

                            <div className="mt-4 flex flex-wrap items-center justify-between gap-3 border-t pt-4">
                                <StatusPill
                                    status={plugin.status}
                                    message={plugin.status_message}
                                />

                                {canManage && (
                                    <div className="flex flex-wrap gap-2">
                                        {plugin.key === 'backups-snapshots' &&
                                            plugin.is_enabled && (
                                                <Button
                                                    variant="outline"
                                                    size="sm"
                                                    asChild
                                                >
                                                    <Link href={backupsIndex()}>
                                                        <DatabaseBackup className="size-3.5" />
                                                        Open backups
                                                    </Link>
                                                </Button>
                                            )}
                                        <Button
                                            variant="outline"
                                            size="sm"
                                            disabled={!plugin.is_enabled}
                                            onClick={() => runCheck(plugin)}
                                        >
                                            <RefreshCw className="size-3.5" />
                                            Check API status
                                        </Button>
                                    </div>
                                )}
                            </div>

                            {!plugin.is_enabled && (
                                <p className="mt-3 flex items-center gap-1.5 text-xs text-muted-foreground">
                                    <PlugZap className="size-3.5" />
                                    Enable this plugin to use it in accounts,
                                    budgets, goals, investments and reports.
                                </p>
                            )}

                            {plugin.dependencies.length > 0 && (
                                <div className="mt-6 space-y-3">
                                    <div className="flex items-center justify-between">
                                        <h3 className="text-sm font-semibold">
                                            Third-party dependencies
                                        </h3>
                                        <span className="text-xs text-muted-foreground">
                                            {plugin.dependencies.length}{' '}
                                            dependency
                                            {plugin.dependencies.length === 1
                                                ? ''
                                                : 'ies'}
                                        </span>
                                    </div>

                                    {plugin.dependencies.map((dependency) => (
                                        <DependencyCard
                                            key={dependency.key}
                                            pluginKey={plugin.key}
                                            dependency={dependency}
                                            canManage={canManage}
                                            pluginEnabled={plugin.is_enabled}
                                        />
                                    ))}
                                </div>
                            )}

                            <div className="mt-6 space-y-3 border-t pt-4">
                                <div className="flex flex-wrap items-center justify-between gap-2">
                                    <h3 className="flex items-center gap-1.5 text-sm font-semibold">
                                        <Activity className="size-4" />
                                        API usage log
                                    </h3>
                                    <div className="flex flex-wrap items-center gap-2 text-xs text-muted-foreground">
                                        <span className="rounded-full border px-2 py-0.5">
                                            {plugin.usage.calls_24h} calls / 24h
                                        </span>
                                        <span className="rounded-full border px-2 py-0.5">
                                            {plugin.usage.failures_24h} failed /
                                            24h
                                        </span>
                                        <span>
                                            Last call:{' '}
                                            {plugin.usage.last_call_at ??
                                                'Never'}
                                        </span>
                                    </div>
                                </div>

                                {plugin.usage.recent.length === 0 ? (
                                    <p className="text-xs text-muted-foreground">
                                        No API calls logged yet. Enabling the
                                        plugin or checking its status makes the
                                        first request.
                                    </p>
                                ) : (
                                    <div className="overflow-x-auto">
                                        <table className="w-full text-left text-xs">
                                            <thead className="text-muted-foreground">
                                                <tr>
                                                    <th className="pb-2 font-medium">
                                                        Time
                                                    </th>
                                                    <th className="pb-2 font-medium">
                                                        Dependency
                                                    </th>
                                                    <th className="pb-2 font-medium">
                                                        Request
                                                    </th>
                                                    <th className="pb-2 text-right font-medium">
                                                        Result
                                                    </th>
                                                    <th className="pb-2 text-right font-medium">
                                                        Latency
                                                    </th>
                                                    <th className="pb-2 text-right font-medium">
                                                        Key
                                                    </th>
                                                </tr>
                                            </thead>
                                            <tbody className="divide-y">
                                                {plugin.usage.recent.map(
                                                    (entry) => (
                                                        <tr key={entry.id}>
                                                            <td className="py-2 whitespace-nowrap">
                                                                {entry.occurred_at ??
                                                                    '—'}
                                                            </td>
                                                            <td className="py-2">
                                                                {
                                                                    entry.dependency_key
                                                                }
                                                            </td>
                                                            <td className="max-w-64 truncate py-2 font-mono text-[11px]">
                                                                {entry.method}{' '}
                                                                {entry.endpoint}
                                                            </td>
                                                            <td className="py-2 text-right">
                                                                <span
                                                                    className={
                                                                        entry.success
                                                                            ? 'text-emerald-600'
                                                                            : 'text-rose-600'
                                                                    }
                                                                >
                                                                    {entry.status_code ??
                                                                        'ERR'}
                                                                </span>
                                                            </td>
                                                            <td className="py-2 text-right tabular-nums">
                                                                {entry.duration_ms !==
                                                                null
                                                                    ? `${entry.duration_ms} ms`
                                                                    : '—'}
                                                            </td>
                                                            <td className="py-2 text-right font-mono text-[11px]">
                                                                {entry.api_key_fingerprint ??
                                                                    'none'}
                                                            </td>
                                                        </tr>
                                                    ),
                                                )}
                                            </tbody>
                                        </table>
                                    </div>
                                )}

                                <p className="text-[11px] text-muted-foreground">
                                    Logs record the endpoint, HTTP status,
                                    latency and a one-way key fingerprint. API
                                    keys are encrypted at rest and never shown
                                    in full.
                                </p>
                            </div>
                        </section>
                    ))}
                </div>
            </div>
        </>
    );
}

PluginsSettings.layout = {
    breadcrumbs: [
        {
            title: 'Plugins',
            href: index(),
        },
    ],
};
