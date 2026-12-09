import { Head, Link } from '@inertiajs/react';
import { ArrowLeft, Clock, Cpu, Fingerprint, ShieldCheck } from 'lucide-react';
import Heading from '@/components/heading';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { index as usageIndex } from '@/routes/settings/ai/usage';

type RequestDetail = {
    id: number;
    task: string;
    task_label: string;
    status: string;
    status_label: string;
    status_tone: string;
    connection: string | null;
    provider: string | null;
    requested_provider: string | null;
    requested_model: string | null;
    actual_provider: string | null;
    actual_model: string | null;
    user: string;
    duration_ms: number | null;
    fallback_used: boolean;
    policy_version: string | null;
    policy_decision: string | null;
    payload_fingerprint: string | null;
    error_category: string | null;
    error_message: string | null;
    created_at: string | null;
    completed_at: string | null;
    tokens: {
        input: number;
        output: number;
        total: number;
        source: string;
        source_label: string;
        cost_minor: number | null;
    };
};

const statusToneClasses: Record<string, string> = {
    positive: 'border-emerald-200 bg-emerald-50 text-emerald-700',
    negative: 'border-rose-200 bg-rose-50 text-rose-700',
    warning: 'border-amber-200 bg-amber-50 text-amber-700',
    default: 'border-slate-200 bg-slate-50 text-slate-600',
};

export default function AiUsageShow({ request }: { request: RequestDetail }) {
    return (
        <>
            <Head title={`AI request #${request.id}`} />

            <div className="space-y-6">
                <div className="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <Button variant="ghost" size="sm" asChild>
                            <Link href={usageIndex().url}>
                                <ArrowLeft className="size-4" />
                                Back to usage
                            </Link>
                        </Button>
                        <Heading
                            title={`${request.task_label} · request #${request.id}`}
                            description="Provider attribution and policy audit for a single AI request."
                        />
                    </div>
                    <Badge
                        variant="outline"
                        className={
                            statusToneClasses[request.status_tone] ??
                            statusToneClasses.default
                        }
                    >
                        {request.status_label}
                    </Badge>
                </div>

                {request.error_message && (
                    <div className="rounded-xl border border-rose-200 bg-rose-50 p-4 text-sm text-rose-800">
                        <p className="font-medium">
                            {request.error_category ?? 'Provider error'}
                        </p>
                        <p className="mt-1 opacity-80">{request.error_message}</p>
                    </div>
                )}

                <div className="grid gap-4 lg:grid-cols-2">
                    <section className="rounded-xl border bg-card p-5">
                        <h2 className="flex items-center gap-2 font-semibold">
                            <Cpu className="size-4" />
                            Provider & model attribution
                        </h2>
                        <dl className="mt-4 space-y-3 text-sm">
                            <Row
                                label="Connection"
                                value={request.connection ?? '—'}
                            />
                            <Row
                                label="Actual provider"
                                value={request.actual_provider ?? '—'}
                            />
                            <Row
                                label="Actual model"
                                value={request.actual_model ?? '—'}
                            />
                            <Row
                                label="Requested provider"
                                value={request.requested_provider ?? '—'}
                            />
                            <Row
                                label="Requested model"
                                value={request.requested_model ?? '—'}
                            />
                            <Row
                                label="Fallback used"
                                value={request.fallback_used ? 'Yes' : 'No'}
                            />
                        </dl>
                    </section>

                    <section className="rounded-xl border bg-card p-5">
                        <h2 className="flex items-center gap-2 font-semibold">
                            <ShieldCheck className="size-4" />
                            Policy & privacy
                        </h2>
                        <dl className="mt-4 space-y-3 text-sm">
                            <Row
                                label="Policy version"
                                value={request.policy_version ?? '—'}
                            />
                            <Row
                                label="Decision"
                                value={request.policy_decision ?? '—'}
                            />
                            <Row
                                label="Privacy class"
                                value={request.task}
                            />
                            <div className="flex items-start justify-between gap-4">
                                <dt className="text-muted-foreground">
                                    Payload fingerprint
                                </dt>
                                <dd className="flex items-center gap-2 font-mono text-xs">
                                    <Fingerprint className="size-3" />
                                    {request.payload_fingerprint ?? '—'}
                                </dd>
                            </div>
                        </dl>
                    </section>

                    <section className="rounded-xl border bg-card p-5">
                        <h2 className="flex items-center gap-2 font-semibold">
                            <Clock className="size-4" />
                            Timing
                        </h2>
                        <dl className="mt-4 space-y-3 text-sm">
                            <Row
                                label="Created"
                                value={request.created_at ?? '—'}
                            />
                            <Row
                                label="Completed"
                                value={request.completed_at ?? '—'}
                            />
                            <Row
                                label="Duration"
                                value={
                                    request.duration_ms !== null
                                        ? `${request.duration_ms}ms`
                                        : '—'
                                }
                            />
                            <Row label="User" value={request.user} />
                        </dl>
                    </section>

                    <section className="rounded-xl border bg-card p-5">
                        <h2 className="flex items-center gap-2 font-semibold">
                            <Cpu className="size-4" />
                            Token accounting
                        </h2>
                        <dl className="mt-4 space-y-3 text-sm">
                            <Row
                                label="Input"
                                value={request.tokens.input.toLocaleString()}
                            />
                            <Row
                                label="Output"
                                value={request.tokens.output.toLocaleString()}
                            />
                            <Row
                                label="Total"
                                value={request.tokens.total.toLocaleString()}
                            />
                            <Row
                                label="Source"
                                value={request.tokens.source_label}
                            />
                            <Row
                                label="Cost (minor)"
                                value={
                                    request.tokens.cost_minor !== null
                                        ? request.tokens.cost_minor.toLocaleString()
                                        : 'Not tracked'
                                }
                            />
                        </dl>
                    </section>
                </div>
            </div>
        </>
    );
}

function Row({ label, value }: { label: string; value: string }) {
    return (
        <div className="flex items-start justify-between gap-4">
            <dt className="text-muted-foreground">{label}</dt>
            <dd className="break-all text-right">{value}</dd>
        </div>
    );
}
