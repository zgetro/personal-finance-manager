import { Head, router, useForm, usePage } from '@inertiajs/react';
import { Copy, KeyRound, Plus, ShieldOff, Trash2 } from 'lucide-react';
import { useState } from 'react';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { EmptyState } from '@/components/finance/empty-state';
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
import { index, store, destroy } from '@/routes/settings/api-tokens';

type Token = {
    id: number;
    name: string;
    abilities: string[];
    last_used_at: string | null;
    expires_at: string | null;
    revoked_at: string | null;
    is_active: boolean;
    created_at: string;
};

type Props = {
    tokens: Token[];
    abilities: { value: string; label: string }[];
    householdCurrency: string;
};

export default function ApiTokensSettings({
    tokens,
    abilities,
    householdCurrency,
}: Props) {
    const { newToken } = usePage<{ newToken: string | null }>().props;
    const [open, setOpen] = useState(false);
    const [copied, setCopied] = useState(false);

    const form = useForm<{ name: string; abilities: string[] }>({
        name: '',
        abilities: ['read'],
    });

    const submit = (event: React.FormEvent) => {
        event.preventDefault();
        form.post(store().url, {
            preserveScroll: true,
            onSuccess: () => {
                setOpen(false);
                form.reset();
            },
        });
    };

    const toggleAbility = (value: string) => {
        form.setData(
            'abilities',
            form.data.abilities.includes(value)
                ? form.data.abilities.filter((ability) => ability !== value)
                : [...form.data.abilities, value],
        );
    };

    const copyToken = async () => {
        if (!newToken) {
            return;
        }

        try {
            await navigator.clipboard.writeText(newToken);
            setCopied(true);
            window.setTimeout(() => setCopied(false), 2000);
        } catch {
            window.prompt('Copy your API token', newToken);
        }
    };

    return (
        <>
            <Head title="API tokens" />

            <h1 className="sr-only">API tokens</h1>

            <div className="space-y-6">
                <Heading
                    variant="small"
                    title="API tokens"
                    description="Personal access tokens for the local read-only API. Tokens are hashed and shown only once."
                />

                {newToken && (
                    <div className="rounded-xl border border-emerald-200 bg-emerald-50 p-4 text-sm dark:border-emerald-900 dark:bg-emerald-950/50">
                        <p className="font-medium text-emerald-900 dark:text-emerald-200">
                            Copy your new token now
                        </p>
                        <p className="mt-1 text-xs text-emerald-800/80 dark:text-emerald-300">
                            This is the only time it will be shown.
                        </p>
                        <div className="mt-3 flex items-center gap-2">
                            <code className="flex-1 overflow-x-auto rounded-md bg-background/80 px-3 py-2 font-mono text-xs">
                                {newToken}
                            </code>
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                onClick={copyToken}
                            >
                                <Copy className="size-3.5" />
                                {copied ? 'Copied' : 'Copy'}
                            </Button>
                        </div>
                    </div>
                )}

                <div className="flex justify-end">
                    <Dialog open={open} onOpenChange={setOpen}>
                        <DialogTrigger asChild>
                            <Button>
                                <Plus className="size-4" />
                                New token
                            </Button>
                        </DialogTrigger>
                        <DialogContent className="sm:max-w-md">
                            <DialogHeader>
                                <DialogTitle>Create an API token</DialogTitle>
                                <DialogDescription>
                                    Tokens are scoped to your user and this
                                    household.
                                </DialogDescription>
                            </DialogHeader>

                            <form onSubmit={submit} className="space-y-4">
                                <div className="grid gap-2">
                                    <Label htmlFor="token-name">
                                        Token name
                                    </Label>
                                    <Input
                                        id="token-name"
                                        value={form.data.name}
                                        onChange={(event) =>
                                            form.setData(
                                                'name',
                                                event.target.value,
                                            )
                                        }
                                        placeholder="Mobile app"
                                    />
                                    <InputError
                                        message={form.errors.name}
                                    />
                                </div>

                                <div className="space-y-2">
                                    <Label>Abilities</Label>
                                    {abilities.map((ability) => (
                                        <label
                                            key={ability.value}
                                            className="flex items-start gap-2 text-sm"
                                        >
                                            <input
                                                type="checkbox"
                                                className="mt-0.5 size-4"
                                                checked={form.data.abilities.includes(
                                                    ability.value,
                                                )}
                                                onChange={() =>
                                                    toggleAbility(ability.value)
                                                }
                                            />
                                            <span>
                                                <span className="font-medium">
                                                    {ability.value}
                                                </span>
                                                <span className="block text-xs text-muted-foreground">
                                                    {ability.label}
                                                </span>
                                            </span>
                                        </label>
                                    ))}
                                    <InputError
                                        message={form.errors.abilities}
                                    />
                                </div>

                                <DialogFooter>
                                    <Button
                                        type="button"
                                        variant="outline"
                                        onClick={() => setOpen(false)}
                                    >
                                        Cancel
                                    </Button>
                                    <Button
                                        type="submit"
                                        disabled={form.processing}
                                    >
                                        Create token
                                    </Button>
                                </DialogFooter>
                            </form>
                        </DialogContent>
                    </Dialog>
                </div>

                {tokens.length === 0 ? (
                    <EmptyState
                        icon={KeyRound}
                        title="No API tokens"
                        description="Create a scoped token to read your finances from a local script or mobile client."
                    />
                ) : (
                    <div className="space-y-2">
                        {tokens.map((token) => (
                            <div
                                key={token.id}
                                className="flex flex-wrap items-center justify-between gap-3 rounded-xl border p-4"
                            >
                                <div className="min-w-0">
                                    <p className="flex flex-wrap items-center gap-2 text-sm font-medium">
                                        {token.name}
                                        {token.is_active ? (
                                            <Badge variant="outline">
                                                Active
                                            </Badge>
                                        ) : (
                                            <Badge variant="secondary">
                                                Revoked
                                            </Badge>
                                        )}
                                    </p>
                                    <p className="mt-0.5 text-xs text-muted-foreground">
                                        {token.abilities.join(', ')} · created{' '}
                                        {token.created_at}
                                        {token.last_used_at
                                            ? ` · last used ${token.last_used_at}`
                                            : ' · never used'}
                                    </p>
                                </div>
                                {token.is_active && (
                                    <Button
                                        variant="destructive"
                                        size="sm"
                                        onClick={() => {
                                            if (
                                                window.confirm(
                                                    `Revoke ${token.name}?`,
                                                )
                                            ) {
                                                router.delete(
                                                    destroy({
                                                        token: token.id,
                                                    }).url,
                                                    { preserveScroll: true },
                                                );
                                            }
                                        }}
                                    >
                                        <Trash2 className="size-4" />
                                        Revoke
                                    </Button>
                                )}
                            </div>
                        ))}
                    </div>
                )}

                <div className="rounded-xl border border-dashed p-4 text-xs text-muted-foreground">
                    <p className="flex items-center gap-2 font-medium text-foreground">
                        <ShieldOff className="size-4" />
                        API usage
                    </p>
                    <p className="mt-2">
                        Send the token as{' '}
                        <code className="rounded bg-muted px-1">
                            Authorization: Bearer &lt;token&gt;
                        </code>{' '}
                        to{' '}
                        <code className="rounded bg-muted px-1">
                            /api/v1/accounts
                        </code>
                        ,{' '}
                        <code className="rounded bg-muted px-1">
                            /api/v1/transactions
                        </code>{' '}
                        or{' '}
                        <code className="rounded bg-muted px-1">
                            /api/v1/reports/summary
                        </code>
                        . Amounts are returned in integer minor units and{' '}
                        {householdCurrency}.
                    </p>
                </div>
            </div>
        </>
    );
}

ApiTokensSettings.layout = {
    breadcrumbs: [
        {
            title: 'API tokens',
            href: index(),
        },
    ],
};
