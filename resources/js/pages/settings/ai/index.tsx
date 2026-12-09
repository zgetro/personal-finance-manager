import { Head, router, useForm } from '@inertiajs/react';
import {
    CircleCheck,
    CircleX,
    KeyRound,
    Pencil,
    PlugZap,
    Plus,
    RefreshCw,
    ShieldCheck,
    Sparkles,
    Trash2,
    Wifi,
    WifiOff,
} from 'lucide-react';
import { useState } from 'react';
import { AiSetupWarning } from '@/components/ai/ai-setup-warning';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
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
import {
    destroy,
    disable,
    enable,
    models,
    store,
    test,
    update,
} from '@/routes/settings/ai/providers';
import { index as routingIndex } from '@/routes/settings/ai/routing';
import { index as aiIndex } from '@/routes/settings/ai';
import { index as usageIndex } from '@/routes/settings/ai/usage';

type ProviderType = {
    value: string;
    label: string;
    description: string;
    family: string;
    is_local: boolean;
    requires_api_key: boolean;
    base_url: string | null;
    capabilities: string[];
};

type Model = {
    id: number;
    model_id: string;
    display_name: string;
    is_default: boolean;
};

type LastTest = {
    status: string;
    status_label: string;
    message: string | null;
    model: string | null;
    latency_ms: number | null;
    tested_at: string;
};

type Connection = {
    id: number;
    name: string;
    provider_key: string;
    provider_name: string | null;
    family: string | null;
    is_local: boolean;
    base_url: string | null;
    organisation: string | null;
    default_model: string | null;
    masked_api_key: string | null;
    requires_api_key: boolean;
    status: string;
    status_label: string;
    status_tone: string;
    is_enabled: boolean;
    last_tested_at: string | null;
    capabilities: string[];
    timeout_seconds: number;
    max_retries: number;
    models: Model[];
    last_test: LastTest | null;
};

type Usage = {
    requests: number;
    input_tokens: number;
    output_tokens: number;
    total_tokens: number;
    failures: number;
    blocked: number;
    cost_minor: number;
};

type Props = {
    connections: Connection[];
    providerTypes: ProviderType[];
    tasks: { value: string; label: string }[];
    usage: Usage;
    routedTasks: number;
    policyVersion: string;
    defaults: { timeout_seconds: number; max_retries: number };
};

const statusToneClasses: Record<string, string> = {
    positive: 'border-emerald-200 bg-emerald-50 text-emerald-700',
    negative: 'border-rose-200 bg-rose-50 text-rose-700',
    warning: 'border-amber-200 bg-amber-50 text-amber-700',
    default: 'border-slate-200 bg-slate-50 text-slate-600',
};

export default function AiIntegrationsIndex({
    connections,
    providerTypes,
    usage,
    routedTasks,
    policyVersion,
    defaults,
}: Props) {
    const [createOpen, setCreateOpen] = useState(false);
    const [editing, setEditing] = useState<Connection | null>(null);

    const createForm = useForm({
        provider_key: 'ollama',
        name: '',
        base_url: '',
        api_key: '',
        organisation: '',
        default_model: '',
        timeout_seconds: defaults.timeout_seconds,
        max_retries: defaults.max_retries,
    });

    const editForm = useForm({
        name: '',
        base_url: '',
        api_key: '',
        remove_api_key: false,
        organisation: '',
        default_model: '',
        timeout_seconds: defaults.timeout_seconds,
        max_retries: defaults.max_retries,
    });

    const selectedType = providerTypes.find(
        (type) => type.value === createForm.data.provider_key,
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

    const openEdit = (connection: Connection) => {
        setEditing(connection);
        editForm.setData({
            name: connection.name,
            base_url: connection.base_url ?? '',
            api_key: '',
            remove_api_key: false,
            organisation: connection.organisation ?? '',
            default_model: connection.default_model ?? '',
            timeout_seconds: connection.timeout_seconds,
            max_retries: connection.max_retries,
        });
        editForm.clearErrors();
    };

    const submitEdit = (event: React.FormEvent) => {
        event.preventDefault();

        if (!editing) {
            return;
        }

        editForm.patch(update({ connection: editing.id }).url, {
            preserveScroll: true,
            onSuccess: () => setEditing(null),
        });
    };

    return (
        <>
            <Head title="AI Integrations" />

            <div className="space-y-6">
                <div className="flex flex-wrap items-start justify-between gap-3">
                    <Heading
                        title="AI Integrations"
                        description="Connect optional AI providers, test them, and route tasks. Financial records are never changed automatically."
                    />
                    <div className="flex gap-2">
                        <Button variant="outline" size="sm" asChild>
                            <a href={aiIndex().url}>
                                <Sparkles className="size-4" />
                                Open assistant
                            </a>
                        </Button>
                        <Button variant="outline" size="sm" asChild>
                            <a href={usageIndex().url}>Usage</a>
                        </Button>
                    </div>
                </div>

                <AiSetupWarning
                    configured={connections.some(
                        (connection) => connection.is_enabled,
                    )}
                    canManage
                />

                <div className="grid gap-3 sm:grid-cols-3">
                    <div className="rounded-xl border bg-card p-4">
                        <p className="text-xs font-medium text-muted-foreground">
                            Connections
                        </p>
                        <p className="mt-1 text-2xl font-semibold">
                            {connections.length}
                        </p>
                    </div>
                    <div className="rounded-xl border bg-card p-4">
                        <p className="text-xs font-medium text-muted-foreground">
                            Routed tasks
                        </p>
                        <p className="mt-1 text-2xl font-semibold">
                            {routedTasks}
                        </p>
                    </div>
                    <div className="rounded-xl border bg-card p-4">
                        <p className="text-xs font-medium text-muted-foreground">
                            Requests / tokens
                        </p>
                        <p className="mt-1 text-2xl font-semibold">
                            {usage.requests}
                            <span className="ml-2 text-sm font-normal text-muted-foreground">
                                {usage.total_tokens.toLocaleString()} tokens
                            </span>
                        </p>
                    </div>
                </div>

                <div className="flex flex-wrap items-center justify-between gap-3">
                    <h2 className="text-lg font-semibold">
                        Provider connections
                    </h2>
                    <div className="flex gap-2">
                        <Button variant="outline" size="sm" asChild>
                            <a href={routingIndex().url}>Task routing</a>
                        </Button>
                        <Dialog
                            open={createOpen}
                            onOpenChange={(open) => {
                                setCreateOpen(open);

                                if (!open) {
                                    createForm.reset();
                                }
                            }}
                        >
                            <DialogTrigger asChild>
                                <Button size="sm">
                                    <Plus className="size-4" />
                                    Add provider
                                </Button>
                            </DialogTrigger>
                            <DialogContent className="max-h-[85vh] overflow-y-auto sm:max-w-lg">
                                <DialogHeader>
                                    <DialogTitle>
                                        Add a provider connection
                                    </DialogTitle>
                                    <DialogDescription>
                                        Credentials are encrypted at rest and
                                        never sent to the browser. Connections
                                        stay disabled until you test and enable
                                        them.
                                    </DialogDescription>
                                </DialogHeader>
                                <form
                                    onSubmit={submitCreate}
                                    className="space-y-4"
                                >
                                    <div className="space-y-2">
                                        <Label htmlFor="new-provider">
                                            Provider type
                                        </Label>
                                        <Select
                                            id="new-provider"
                                            value={
                                                createForm.data.provider_key
                                            }
                                            onChange={(event) => {
                                                const type =
                                                    providerTypes.find(
                                                        (candidate) =>
                                                            candidate.value ===
                                                            event.target.value,
                                                    );

                                                createForm.setData({
                                                    ...createForm.data,
                                                    provider_key:
                                                        event.target.value,
                                                    base_url:
                                                        type?.base_url ?? '',
                                                });
                                            }}
                                        >
                                            {providerTypes.map((type) => (
                                                <option
                                                    key={type.value}
                                                    value={type.value}
                                                >
                                                    {type.label}
                                                </option>
                                            ))}
                                        </Select>
                                        {selectedType && (
                                            <p className="text-xs text-muted-foreground">
                                                {selectedType.description}
                                            </p>
                                        )}
                                        <InputError
                                            message={
                                                createForm.errors.provider_key
                                            }
                                        />
                                    </div>

                                    <div className="space-y-2">
                                        <Label htmlFor="new-name">
                                            Display name
                                        </Label>
                                        <Input
                                            id="new-name"
                                            value={createForm.data.name}
                                            onChange={(event) =>
                                                createForm.setData(
                                                    'name',
                                                    event.target.value,
                                                )
                                            }
                                            placeholder="Household local model"
                                        />
                                        <InputError
                                            message={createForm.errors.name}
                                        />
                                    </div>

                                    <div className="space-y-2">
                                        <Label htmlFor="new-base-url">
                                            Base URL
                                        </Label>
                                        <Input
                                            id="new-base-url"
                                            value={createForm.data.base_url}
                                            onChange={(event) =>
                                                createForm.setData(
                                                    'base_url',
                                                    event.target.value,
                                                )
                                            }
                                            placeholder={
                                                selectedType?.base_url ??
                                                'https://…'
                                            }
                                        />
                                        <InputError
                                            message={createForm.errors.base_url}
                                        />
                                    </div>

                                    {selectedType?.requires_api_key && (
                                        <div className="space-y-2">
                                            <Label htmlFor="new-api-key">
                                                API key
                                            </Label>
                                            <Input
                                                id="new-api-key"
                                                type="password"
                                                autoComplete="off"
                                                value={createForm.data.api_key}
                                                onChange={(event) =>
                                                    createForm.setData(
                                                        'api_key',
                                                        event.target.value,
                                                    )
                                                }
                                                placeholder="Encrypted at rest"
                                            />
                                            <InputError
                                                message={
                                                    createForm.errors.api_key
                                                }
                                            />
                                        </div>
                                    )}

                                    <div className="space-y-2">
                                        <Label htmlFor="new-model">
                                            Default model
                                        </Label>
                                        <Input
                                            id="new-model"
                                            value={
                                                createForm.data.default_model
                                            }
                                            onChange={(event) =>
                                                createForm.setData(
                                                    'default_model',
                                                    event.target.value,
                                                )
                                            }
                                            placeholder="llama3.1:8b"
                                        />
                                        <InputError
                                            message={
                                                createForm.errors.default_model
                                            }
                                        />
                                    </div>

                                    <div className="grid gap-3 sm:grid-cols-2">
                                        <div className="space-y-2">
                                            <Label htmlFor="new-timeout">
                                                Timeout (seconds)
                                            </Label>
                                            <Input
                                                id="new-timeout"
                                                type="number"
                                                min={5}
                                                max={120}
                                                value={
                                                    createForm.data
                                                        .timeout_seconds
                                                }
                                                onChange={(event) =>
                                                    createForm.setData(
                                                        'timeout_seconds',
                                                        Number(
                                                            event.target.value,
                                                        ),
                                                    )
                                                }
                                            />
                                        </div>
                                        <div className="space-y-2">
                                            <Label htmlFor="new-retries">
                                                Max retries
                                            </Label>
                                            <Input
                                                id="new-retries"
                                                type="number"
                                                min={0}
                                                max={3}
                                                value={
                                                    createForm.data.max_retries
                                                }
                                                onChange={(event) =>
                                                    createForm.setData(
                                                        'max_retries',
                                                        Number(
                                                            event.target.value,
                                                        ),
                                                    )
                                                }
                                            />
                                        </div>
                                    </div>

                                    <DialogFooter>
                                        <Button
                                            type="submit"
                                            disabled={createForm.processing}
                                        >
                                            Save connection
                                        </Button>
                                    </DialogFooter>
                                </form>
                            </DialogContent>
                        </Dialog>
                    </div>
                </div>

                {connections.length === 0 ? (
                    <div className="rounded-xl border border-dashed p-10 text-center">
                        <PlugZap className="mx-auto size-8 text-muted-foreground" />
                        <p className="mt-3 font-medium">
                            No provider connections yet
                        </p>
                        <p className="mx-auto mt-1 max-w-md text-sm text-muted-foreground">
                            AI is optional. Add a local provider for
                            transaction-level tasks, or a hosted provider for
                            aggregate planning only.
                        </p>
                    </div>
                ) : (
                    <div className="grid gap-4">
                        {connections.map((connection) => (
                            <ConnectionCard
                                key={connection.id}
                                connection={connection}
                                onEdit={() => openEdit(connection)}
                            />
                        ))}
                    </div>
                )}

                <p className="text-xs text-muted-foreground">
                    Privacy policy {policyVersion}. Refer to the routing page
                    for per-task data classes. No financial record is ever
                    changed without an explicit confirmation.
                </p>
            </div>

            <Dialog
                open={editing !== null}
                onOpenChange={(open) => !open && setEditing(null)}
            >
                <DialogContent className="max-h-[85vh] overflow-y-auto sm:max-w-lg">
                    <DialogHeader>
                        <DialogTitle>Edit {editing?.name}</DialogTitle>
                        <DialogDescription>
                            Leave the API key blank to keep the existing
                            credential.
                        </DialogDescription>
                    </DialogHeader>
                    <form onSubmit={submitEdit} className="space-y-4">
                        <div className="space-y-2">
                            <Label htmlFor="edit-name">Display name</Label>
                            <Input
                                id="edit-name"
                                value={editForm.data.name}
                                onChange={(event) =>
                                    editForm.setData('name', event.target.value)
                                }
                            />
                            <InputError message={editForm.errors.name} />
                        </div>

                        <div className="space-y-2">
                            <Label htmlFor="edit-base-url">Base URL</Label>
                            <Input
                                id="edit-base-url"
                                value={editForm.data.base_url}
                                onChange={(event) =>
                                    editForm.setData(
                                        'base_url',
                                        event.target.value,
                                    )
                                }
                            />
                            <InputError message={editForm.errors.base_url} />
                        </div>

                        {editing?.requires_api_key && (
                            <div className="space-y-2">
                                <Label htmlFor="edit-api-key">
                                    Replace API key
                                </Label>
                                <Input
                                    id="edit-api-key"
                                    type="password"
                                    autoComplete="off"
                                    value={editForm.data.api_key}
                                    onChange={(event) =>
                                        editForm.setData(
                                            'api_key',
                                            event.target.value,
                                        )
                                    }
                                    placeholder={
                                        editing?.masked_api_key ??
                                        'No credential stored'
                                    }
                                />
                                <label className="flex items-center gap-2 text-sm text-muted-foreground">
                                    <input
                                        type="checkbox"
                                        checked={
                                            editForm.data.remove_api_key
                                        }
                                        onChange={(event) =>
                                            editForm.setData(
                                                'remove_api_key',
                                                event.target.checked,
                                            )
                                        }
                                    />
                                    Remove the stored credential
                                </label>
                                <InputError
                                    message={editForm.errors.api_key}
                                />
                            </div>
                        )}

                        <div className="space-y-2">
                            <Label htmlFor="edit-model">Default model</Label>
                            <Input
                                id="edit-model"
                                value={editForm.data.default_model}
                                onChange={(event) =>
                                    editForm.setData(
                                        'default_model',
                                        event.target.value,
                                    )
                                }
                            />
                            <InputError
                                message={editForm.errors.default_model}
                            />
                        </div>

                        <div className="space-y-2">
                            <Label htmlFor="edit-organisation">
                                Organisation / project (optional)
                            </Label>
                            <Input
                                id="edit-organisation"
                                value={editForm.data.organisation}
                                onChange={(event) =>
                                    editForm.setData(
                                        'organisation',
                                        event.target.value,
                                    )
                                }
                            />
                        </div>

                        <div className="grid gap-3 sm:grid-cols-2">
                            <div className="space-y-2">
                                <Label htmlFor="edit-timeout">
                                    Timeout (seconds)
                                </Label>
                                <Input
                                    id="edit-timeout"
                                    type="number"
                                    min={5}
                                    max={120}
                                    value={editForm.data.timeout_seconds}
                                    onChange={(event) =>
                                        editForm.setData(
                                            'timeout_seconds',
                                            Number(event.target.value),
                                        )
                                    }
                                />
                            </div>
                            <div className="space-y-2">
                                <Label htmlFor="edit-retries">
                                    Max retries
                                </Label>
                                <Input
                                    id="edit-retries"
                                    type="number"
                                    min={0}
                                    max={3}
                                    value={editForm.data.max_retries}
                                    onChange={(event) =>
                                        editForm.setData(
                                            'max_retries',
                                            Number(event.target.value),
                                        )
                                    }
                                />
                            </div>
                        </div>

                        <DialogFooter>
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

function ConnectionCard({
    connection,
    onEdit,
}: {
    connection: Connection;
    onEdit: () => void;
}) {
    return (
        <div className="rounded-xl border bg-card p-5 shadow-sm">
            <div className="flex flex-wrap items-start justify-between gap-3">
                <div className="space-y-1">
                    <div className="flex flex-wrap items-center gap-2">
                        <h3 className="font-semibold">{connection.name}</h3>
                        <Badge
                            variant="outline"
                            className={cn(
                                statusToneClasses[connection.status_tone] ??
                                    statusToneClasses.default,
                            )}
                        >
                            {connection.status_label}
                        </Badge>
                        {connection.is_local ? (
                            <Badge
                                variant="outline"
                                className="border-indigo-200 bg-indigo-50 text-indigo-700"
                            >
                                <WifiOff className="mr-1 size-3" />
                                Local
                            </Badge>
                        ) : (
                            <Badge
                                variant="outline"
                                className="border-sky-200 bg-sky-50 text-sky-700"
                            >
                                <Wifi className="mr-1 size-3" />
                                Hosted
                            </Badge>
                        )}
                        {connection.is_enabled ? (
                            <Badge
                                variant="outline"
                                className="border-emerald-200 bg-emerald-50 text-emerald-700"
                            >
                                <CircleCheck className="mr-1 size-3" />
                                Enabled
                            </Badge>
                        ) : (
                            <Badge
                                variant="outline"
                                className="border-slate-200 bg-slate-50 text-slate-600"
                            >
                                <CircleX className="mr-1 size-3" />
                                Disabled
                            </Badge>
                        )}
                    </div>
                    <p className="text-sm text-muted-foreground">
                        {connection.provider_name}
                        {connection.default_model
                            ? ` · ${connection.default_model}`
                            : ''}
                    </p>
                    <p className="break-all text-xs text-muted-foreground">
                        {connection.base_url ?? 'No base URL'}
                    </p>
                </div>

                <div className="flex flex-wrap gap-2">
                    <Button
                        size="sm"
                        variant="outline"
                        onClick={() =>
                            router.post(test({ connection: connection.id }).url)
                        }
                    >
                        <RefreshCw className="size-4" />
                        Test
                    </Button>
                    <Button size="sm" variant="outline" onClick={onEdit}>
                        <Pencil className="size-4" />
                        Edit
                    </Button>
                    {connection.is_enabled ? (
                        <Button
                            size="sm"
                            variant="outline"
                            onClick={() =>
                                router.post(
                                    disable({ connection: connection.id })
                                        .url,
                                )
                            }
                        >
                            <CircleX className="size-4" />
                            Disable
                        </Button>
                    ) : (
                        <Button
                            size="sm"
                            onClick={() =>
                                router.post(
                                    enable({ connection: connection.id }).url,
                                )
                            }
                        >
                            <CircleCheck className="size-4" />
                            Enable
                        </Button>
                    )}
                    <Button
                        size="sm"
                        variant="ghost"
                        className="text-rose-600"
                        onClick={() => {
                            if (
                                window.confirm(
                                    'Unlink this provider? The credential is deleted but historical usage is kept.',
                                )
                            ) {
                                router.delete(
                                    destroy({ connection: connection.id })
                                        .url,
                                );
                            }
                        }}
                    >
                        <Trash2 className="size-4" />
                        Unlink
                    </Button>
                </div>
            </div>

            <div className="mt-4 grid gap-3 text-xs sm:grid-cols-2 lg:grid-cols-4">
                <div className="rounded-lg bg-muted/50 p-3">
                    <p className="font-medium text-muted-foreground">
                        Credential
                    </p>
                    <p className="mt-1 flex items-center gap-1 font-mono">
                        <KeyRound className="size-3" />
                        {connection.masked_api_key ?? 'Not required / none'}
                    </p>
                </div>
                <div className="rounded-lg bg-muted/50 p-3">
                    <p className="font-medium text-muted-foreground">
                        Capabilities
                    </p>
                    <p className="mt-1">{connection.capabilities.join(', ')}</p>
                </div>
                <div className="rounded-lg bg-muted/50 p-3">
                    <p className="font-medium text-muted-foreground">
                        Last test
                    </p>
                    <p className="mt-1">
                        {connection.last_tested_at ?? 'Never tested'}
                    </p>
                </div>
                <div className="rounded-lg bg-muted/50 p-3">
                    <p className="font-medium text-muted-foreground">
                        Models
                    </p>
                    <p className="mt-1">
                        {connection.models.length} known
                    </p>
                </div>
            </div>

            {connection.last_test?.message && (
                <p
                    className={cn(
                        'mt-3 rounded-lg border px-3 py-2 text-sm',
                        connection.last_test.status === 'success'
                            ? 'border-emerald-200 bg-emerald-50 text-emerald-800'
                            : 'border-rose-200 bg-rose-50 text-rose-800',
                    )}
                >
                    {connection.last_test.message}
                    {connection.last_test.latency_ms !== null
                        ? ` · ${connection.last_test.latency_ms}ms`
                        : ''}
                </p>
            )}

            {connection.models.length > 0 && (
                <div className="mt-4 flex flex-wrap items-center gap-2">
                    <span className="text-xs font-medium text-muted-foreground">
                        Known models:
                    </span>
                    {connection.models.map((model) => (
                        <Badge
                            key={model.id}
                            variant="secondary"
                            className="font-mono text-[11px]"
                        >
                            {model.model_id}
                            {model.is_default ? ' · default' : ''}
                        </Badge>
                    ))}
                    <Button
                        size="sm"
                        variant="ghost"
                        onClick={() =>
                            router.post(
                                models({ connection: connection.id }).url,
                            )
                        }
                    >
                        <RefreshCw className="size-3" />
                        Refresh
                    </Button>
                </div>
            )}

            <div className="mt-3 flex items-center gap-2 text-xs text-muted-foreground">
                <ShieldCheck className="size-3" />
                Timeout {connection.timeout_seconds}s · Retries{' '}
                {connection.max_retries}
            </div>
        </div>
    );
}
