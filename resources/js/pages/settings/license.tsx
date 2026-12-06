import { Head, router, useForm } from '@inertiajs/react';
import {
    CalendarClock,
    Check,
    Copy,
    Fingerprint,
    KeyRound,
    Lock,
    ShieldAlert,
    ShieldCheck,
    Trash2,
} from 'lucide-react';
import { useState } from 'react';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { destroy, index, store } from '@/routes/settings/license';

type Entitlement = {
    key: string;
    term: 'perpetual' | 'fixed';
    term_label: string;
    expires_at: string | null;
    status: string;
};

type License = {
    license_id: string;
    key_id: string;
    status: string;
    issued_at: string | null;
    not_before: string | null;
    expires_at: string | null;
    activated_at: string | null;
    last_verified_at: string | null;
    modules: Entitlement[];
};

type Module = {
    key: string;
    name: string;
    description: string;
    version: string;
    license_required: boolean;
    term: 'perpetual' | 'fixed' | null;
    term_label: string | null;
    entitled: boolean;
    entitlement: Entitlement | null;
    is_enabled: boolean;
};

type Props = {
    configured: boolean;
    install_id: string;
    can_manage: boolean;
    license: License | null;
    modules: Module[];
};

const statusStyles: Record<string, string> = {
    active: 'border-emerald-200 bg-emerald-50 text-emerald-700 dark:border-emerald-900 dark:bg-emerald-950 dark:text-emerald-300',
    expired:
        'border-amber-200 bg-amber-50 text-amber-700 dark:border-amber-900 dark:bg-amber-950 dark:text-amber-300',
    invalid:
        'border-rose-200 bg-rose-50 text-rose-700 dark:border-rose-900 dark:bg-rose-950 dark:text-rose-300',
};

const statusLabels: Record<string, string> = {
    active: 'Active',
    expired: 'Expired',
    invalid: 'Verification failed',
};

function StatusPill({ status }: { status: string }) {
    return (
        <span
            className={`inline-flex items-center rounded-full border px-2.5 py-1 text-xs font-medium ${
                statusStyles[status] ??
                'border-border bg-muted text-muted-foreground'
            }`}
        >
            {statusLabels[status] ?? status}
        </span>
    );
}

export default function LicenseSettings({
    configured,
    install_id,
    can_manage,
    license,
    modules,
}: Props) {
    const [copied, setCopied] = useState(false);

    const form = useForm<{ activation_key: string }>({
        activation_key: '',
    });

    const submit = (event: React.FormEvent) => {
        event.preventDefault();
        form.post(store().url, {
            preserveScroll: true,
            onSuccess: () => form.reset(),
        });
    };

    const copyInstallId = async () => {
        try {
            await navigator.clipboard.writeText(install_id);
            setCopied(true);
            window.setTimeout(() => setCopied(false), 2000);
        } catch {
            setCopied(false);
        }
    };

    const deactivate = () => {
        if (
            !window.confirm(
                'Deactivate this license? Licensed modules will be locked until a valid key is activated again. Module data is not deleted.',
            )
        ) {
            return;
        }

        router.delete(destroy().url, { preserveScroll: true });
    };

    return (
        <>
            <Head title="License & activation" />

            <h1 className="sr-only">License and activation</h1>

            <div className="space-y-8">
                <Heading
                    variant="small"
                    title="License & activation"
                    description="Unlock paid modules with the activation key issued by the business portal. Verification happens on this server — no call-home is required."
                />

                {!configured && (
                    <div className="flex items-start gap-3 rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900 dark:border-amber-900 dark:bg-amber-950/50 dark:text-amber-200">
                        <ShieldAlert className="mt-0.5 size-5 shrink-0" />
                        <div>
                            <p className="font-medium">
                                Licensing is not configured
                            </p>
                            <p className="mt-1 text-amber-800/90 dark:text-amber-300">
                                Set <code>LICENSE_PUBLIC_KEY</code> and{' '}
                                <code>LICENSE_KEY_ID</code> in the server
                                environment to verify activation keys. Free
                                modules keep working without a license.
                            </p>
                        </div>
                    </div>
                )}

                {configured && license === null && (
                    <div className="flex items-start gap-3 rounded-xl border bg-muted/40 p-4 text-sm">
                        <KeyRound className="mt-0.5 size-5 shrink-0 text-muted-foreground" />
                        <div>
                            <p className="font-medium">No license activated</p>
                            <p className="mt-1 text-muted-foreground">
                                Modules marked “License required” stay locked
                                until you activate a key. Modules included with
                                this build are available without a license.
                            </p>
                        </div>
                    </div>
                )}

                {license !== null && (
                    <div
                        className={`flex items-start gap-3 rounded-xl border p-4 text-sm ${
                            license.status === 'active'
                                ? 'border-emerald-200 bg-emerald-50 text-emerald-900 dark:border-emerald-900 dark:bg-emerald-950/50 dark:text-emerald-200'
                                : 'border-rose-200 bg-rose-50 text-rose-900 dark:border-rose-900 dark:bg-rose-950/50 dark:text-rose-200'
                        }`}
                    >
                        {license.status === 'active' ? (
                            <ShieldCheck className="mt-0.5 size-5 shrink-0" />
                        ) : (
                            <ShieldAlert className="mt-0.5 size-5 shrink-0" />
                        )}
                        <div className="flex-1">
                            <div className="flex flex-wrap items-center gap-2">
                                <p className="font-medium">
                                    {license.status === 'active'
                                        ? 'License active'
                                        : 'License needs attention'}
                                </p>
                                <StatusPill status={license.status} />
                            </div>
                            <p className="mt-1 font-mono text-xs opacity-80">
                                {license.license_id}
                            </p>
                            <div className="mt-2 flex flex-wrap gap-x-4 gap-y-1 text-xs opacity-80">
                                {license.issued_at && (
                                    <span>Issued {license.issued_at}</span>
                                )}
                                {license.expires_at && (
                                    <span>Expires {license.expires_at}</span>
                                )}
                                {license.last_verified_at && (
                                    <span>
                                        Verified {license.last_verified_at}
                                    </span>
                                )}
                            </div>
                        </div>
                    </div>
                )}

                <div className="space-y-3">
                    <Heading
                        variant="small"
                        title="This installation"
                        description="Activation keys are bound to this installation and household, so a key cannot be reused on another server."
                    />

                    <div className="flex flex-wrap items-center gap-3 rounded-xl border bg-muted/20 p-4">
                        <Fingerprint className="size-5 shrink-0 text-muted-foreground" />
                        <div className="min-w-0 flex-1">
                            <p className="text-xs text-muted-foreground">
                                Installation ID
                            </p>
                            <p className="truncate font-mono text-sm">
                                {install_id}
                            </p>
                        </div>
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            onClick={copyInstallId}
                        >
                            {copied ? (
                                <Check className="size-3.5" />
                            ) : (
                                <Copy className="size-3.5" />
                            )}
                            {copied ? 'Copied' : 'Copy'}
                        </Button>
                    </div>
                </div>

                {can_manage ? (
                    <form onSubmit={submit} className="space-y-3">
                        <Heading
                            variant="small"
                            title={
                                license === null
                                    ? 'Activate a key'
                                    : 'Replace the key'
                            }
                            description={
                                license === null
                                    ? 'Paste the complete activation key from the business portal.'
                                    : 'A newer key replaces the current one. Older keys are rejected so an expired license cannot be replayed.'
                            }
                        />

                        <div className="grid gap-2">
                            <Label htmlFor="activation_key">
                                Activation key
                            </Label>
                            <textarea
                                id="activation_key"
                                name="activation_key"
                                rows={4}
                                spellCheck={false}
                                autoComplete="off"
                                value={form.data.activation_key}
                                onChange={(event) =>
                                    form.setData(
                                        'activation_key',
                                        event.target.value,
                                    )
                                }
                                placeholder="PFL1.…"
                                className="w-full rounded-md border border-input bg-transparent px-3 py-2 font-mono text-xs shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 dark:bg-input/30"
                            />
                            <InputError message={form.errors.activation_key} />
                        </div>

                        <div className="flex flex-wrap items-center justify-between gap-3">
                            <p className="flex items-center gap-1.5 text-xs text-muted-foreground">
                                <Lock className="size-3.5" />
                                Keys are verified offline with the vendor
                                public key. The private key never leaves the
                                business portal.
                            </p>
                            <Button
                                type="submit"
                                disabled={
                                    form.processing ||
                                    form.data.activation_key.trim() === ''
                                }
                            >
                                <KeyRound className="size-4" />
                                {license === null
                                    ? 'Activate license'
                                    : 'Replace license'}
                            </Button>
                        </div>
                    </form>
                ) : (
                    <p className="rounded-lg bg-muted/60 p-3 text-xs text-muted-foreground">
                        Only a household owner or admin can activate or replace
                        a license.
                    </p>
                )}

                <div className="space-y-3">
                    <Heading
                        variant="small"
                        title="Modules"
                        description="A license unlocks modules; enabling them is still a separate family decision."
                    />

                    <div className="divide-y rounded-xl border">
                        {modules.map((module) => (
                            <div
                                key={module.key}
                                className="flex flex-wrap items-start justify-between gap-3 p-4"
                            >
                                <div className="min-w-0 flex-1">
                                    <div className="flex flex-wrap items-center gap-2">
                                        <p className="text-sm font-medium">
                                            {module.name}
                                        </p>
                                        <Badge variant="outline">
                                            v{module.version}
                                        </Badge>
                                        {module.license_required ? (
                                            module.entitled ? (
                                                <Badge
                                                    variant="secondary"
                                                    className="border-emerald-200 bg-emerald-50 text-emerald-700"
                                                >
                                                    Licensed
                                                </Badge>
                                            ) : (
                                                <Badge variant="destructive">
                                                    License required
                                                </Badge>
                                            )
                                        ) : (
                                            <Badge variant="secondary">
                                                Included
                                            </Badge>
                                        )}
                                        {module.is_enabled && (
                                            <Badge variant="outline">
                                                Enabled
                                            </Badge>
                                        )}
                                    </div>
                                    <p className="mt-1 text-xs text-muted-foreground">
                                        {module.description}
                                    </p>
                                </div>

                                <div className="text-right text-xs text-muted-foreground">
                                    {module.license_required &&
                                        module.term_label && (
                                            <p className="flex items-center justify-end gap-1.5">
                                                <CalendarClock className="size-3.5" />
                                                {module.term_label}
                                            </p>
                                        )}
                                    {module.entitlement?.expires_at && (
                                        <p>
                                            Expires{' '}
                                            {module.entitlement.expires_at}
                                        </p>
                                    )}
                                    {module.entitlement && (
                                        <p className="mt-0.5">
                                            <StatusPill
                                                status={
                                                    module.entitlement.status
                                                }
                                            />
                                        </p>
                                    )}
                                </div>
                            </div>
                        ))}
                    </div>
                </div>

                {can_manage && license !== null && (
                    <div className="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-dashed p-4">
                        <div className="text-xs text-muted-foreground">
                            <p className="font-medium text-foreground">
                                Deactivate this installation
                            </p>
                            <p className="mt-1">
                                Removes the local license and locks licensed
                                modules. Your module data is not deleted, and the
                                key can be activated again later.
                            </p>
                        </div>
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            className="text-rose-600 hover:text-rose-700"
                            onClick={deactivate}
                        >
                            <Trash2 className="size-3.5" />
                            Deactivate
                        </Button>
                    </div>
                )}
            </div>
        </>
    );
}

LicenseSettings.layout = {
    breadcrumbs: [
        {
            title: 'License',
            href: index(),
        },
    ],
};
