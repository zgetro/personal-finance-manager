import { Head, useForm } from '@inertiajs/react';
import { Lock, ShieldCheck, ShieldOff, Sparkles } from 'lucide-react';
import Heading from '@/components/heading';
import { StatusBadge } from '@/components/finance/status-badge';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { edit, update } from '@/routes/settings/privacy';

type Consent = {
    value: string;
    label: string;
    description: string;
    granted: boolean;
    granted_at: string | null;
    revoked_at: string | null;
};

type HistoryEntry = {
    id: number;
    action: string;
    user: string;
    at: string;
    values: Record<string, unknown> | null;
};

type Props = {
    consents: Consent[];
    history: HistoryEntry[];
    policyVersion: string;
    outboundEnabled: boolean;
};

export default function PrivacySettings({
    consents,
    history,
    policyVersion,
    outboundEnabled,
}: Props) {
    const form = useForm<{ consents: Record<string, boolean> }>({
        consents: Object.fromEntries(
            consents.map((consent) => [consent.value, consent.granted]),
        ),
    });

    const toggle = (value: string) => {
        form.setData('consents', {
            ...form.data.consents,
            [value]: !form.data.consents[value],
        });
    };

    const submit = (event: React.FormEvent) => {
        event.preventDefault();
        form.patch(update().url, { preserveScroll: true });
    };

    return (
        <>
            <Head title="Privacy settings" />

            <h1 className="sr-only">Privacy settings</h1>

            <div className="space-y-8">
                <div className="space-y-4">
                    <Heading
                        variant="small"
                        title="Privacy controls"
                        description="You decide what leaves this installation. Core finance features never require any of these."
                    />

                    <div className="flex items-start gap-3 rounded-xl border border-emerald-200 bg-emerald-50 p-4 text-sm text-emerald-900 dark:border-emerald-900 dark:bg-emerald-950/50 dark:text-emerald-200">
                        <ShieldCheck className="mt-0.5 size-5 shrink-0" />
                        <div>
                            <p className="font-medium">
                                Privacy-first by default
                            </p>
                            <p className="mt-1 text-emerald-800/90 dark:text-emerald-300">
                                Everything stays on this server. Outbound
                                telemetry is currently{' '}
                                {outboundEnabled
                                    ? 'enabled'
                                    : 'disabled at the platform level'}{' '}
                                (kill switch). Banking credentials are never
                                stored.
                            </p>
                            <div className="mt-2 flex flex-wrap gap-2">
                                <Badge variant="outline">
                                    Policy v{policyVersion}
                                </Badge>
                                <Badge variant="outline">
                                    {outboundEnabled
                                        ? 'Outbound enabled'
                                        : 'Outbound disabled'}
                                </Badge>
                            </div>
                        </div>
                    </div>

                    <form onSubmit={submit} className="space-y-3">
                        {consents.map((consent) => (
                            <label
                                key={consent.value}
                                className="flex cursor-pointer items-start gap-3 rounded-xl border p-4 transition hover:bg-muted/40"
                            >
                                <input
                                    type="checkbox"
                                    className="mt-1 size-4"
                                    checked={
                                        form.data.consents[consent.value] ??
                                        false
                                    }
                                    onChange={() => toggle(consent.value)}
                                />
                                <div className="flex-1">
                                    <div className="flex flex-wrap items-center gap-2">
                                        <p className="text-sm font-medium">
                                            {consent.label}
                                        </p>
                                        <StatusBadge
                                            status={
                                                form.data.consents[
                                                    consent.value
                                                ]
                                                    ? 'verified'
                                                    : 'rejected'
                                            }
                                            label={
                                                form.data.consents[
                                                    consent.value
                                                ]
                                                    ? 'Allowed'
                                                    : 'Not allowed'
                                            }
                                        />
                                    </div>
                                    <p className="mt-1 text-sm text-muted-foreground">
                                        {consent.description}
                                    </p>
                                    {consent.granted_at && (
                                        <p className="mt-1 text-xs text-muted-foreground">
                                            Granted {consent.granted_at}
                                            {consent.revoked_at
                                                ? ` · revoked ${consent.revoked_at}`
                                                : ''}
                                        </p>
                                    )}
                                </div>
                            </label>
                        ))}

                        <div className="flex justify-end">
                            <Button type="submit" disabled={form.processing}>
                                Save preferences
                            </Button>
                        </div>
                    </form>
                </div>

                <div className="space-y-4">
                    <Heading
                        variant="small"
                        title="Consent history"
                        description="Every change is written to the audit trail with the policy version."
                    />

                    {history.length === 0 ? (
                        <p className="rounded-lg bg-muted/60 p-3 text-xs text-muted-foreground">
                            No consent changes recorded yet.
                        </p>
                    ) : (
                        <ol className="space-y-3 border-l pl-5">
                            {history.map((entry) => (
                                <li key={entry.id} className="relative text-sm">
                                    <span className="absolute top-1.5 -left-[1.4rem] size-2.5 rounded-full border-2 border-background bg-primary" />
                                    <p className="flex items-center gap-2 font-medium">
                                        {entry.action === 'consent.revoked' ? (
                                            <ShieldOff className="size-3.5 text-rose-600" />
                                        ) : (
                                            <Lock className="size-3.5 text-emerald-600" />
                                        )}
                                        {entry.action === 'consent.revoked'
                                            ? 'Consent revoked'
                                            : 'Consent updated'}
                                    </p>
                                    <p className="text-xs text-muted-foreground">
                                        {entry.at} · {entry.user}
                                        {entry.values
                                            ? ` · ${Object.entries(entry.values)
                                                  .map(
                                                      ([key, value]) =>
                                                          `${key}: ${String(value)}`,
                                                  )
                                                  .join(' · ')}`
                                            : ''}
                                    </p>
                                </li>
                            ))}
                        </ol>
                    )}
                </div>

                <div className="rounded-xl border border-dashed p-4 text-xs text-muted-foreground">
                    <p className="flex items-center gap-2 font-medium text-foreground">
                        <Sparkles className="size-4" />
                        What this means
                    </p>
                    <p className="mt-2">
                        Optional AI categorisation, product analytics and
                        service recommendations are off unless you opt in here.
                        Declining never removes access to budgeting, imports,
                        reports or your data. You can export or delete your data
                        at any time.
                    </p>
                </div>
            </div>
        </>
    );
}

PrivacySettings.layout = {
    breadcrumbs: [
        {
            title: 'Privacy settings',
            href: edit(),
        },
    ],
};
