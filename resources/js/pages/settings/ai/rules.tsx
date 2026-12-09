import { Head, router, useForm } from '@inertiajs/react';
import {
    CheckCircle2,
    CircleAlert,
    CircleSlash,
    FileCheck2,
    PlayCircle,
    RotateCcw,
    ShieldCheck,
    Sparkles,
    XCircle,
} from 'lucide-react';
import { useEffect, useState } from 'react';
import InputError from '@/components/input-error';
import Heading from '@/components/heading';
import { Select, Textarea } from '@/components/finance/form-controls';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import { cn } from '@/lib/utils';
import { index as aiSettings } from '@/routes/settings/ai';
import { index as routingIndex } from '@/routes/settings/ai/routing';
import {
    disable,
    dryRun,
    generate,
    publish,
    review,
    rollback,
} from '@/routes/settings/ai/rules';

type ReviewRow = {
    id: number;
    decision: string;
    decision_label: string;
    reviewer: string;
    reason: string | null;
    notes: string | null;
    version: number;
    reviewed_at: string;
};

type TestRun = {
    matched_count: number;
    sample_count: number;
    passed: boolean;
    ran_at: string;
};

type Candidate = {
    id: number;
    title: string;
    rule_type: string;
    task: string;
    task_label: string;
    condition: { field?: string; operator?: string; value?: unknown };
    action: Record<string, unknown>;
    scope: string | null;
    rationale: string;
    evidence: unknown;
    confidence: number | null;
    version: number;
    status: string;
    status_label: string;
    status_tone: string;
    creator: string;
    reviewer: string | null;
    created_at: string | null;
    reviewed_at: string | null;
    is_reviewable: boolean;
    can_publish: boolean;
    latest_test: TestRun | null;
    reviews: ReviewRow[];
    published_rule_id: number | null;
};

type Rule = {
    id: number;
    title: string;
    rule_type: string;
    condition: { field?: string; operator?: string; value?: unknown };
    action: Record<string, unknown>;
    version: number;
    status: string;
    status_label: string;
    status_tone: string;
    published_at: string | null;
    previous_rule_id: number | null;
    can_disable: boolean;
    can_rollback: boolean;
    candidate_id: number | null;
};

type Props = {
    candidates: Candidate[];
    rules: Rule[];
    reviews: ReviewRow[];
    pendingRequests?: { id: number; status: string; created_at: string | null }[];
    categories: { id: number; name: string; type: string; color: string }[];
    transactions: {
        id: number;
        description: string;
        merchant: string | null;
        amount_minor: number;
        currency_code: string;
        transaction_date: string | null;
        category: string | null;
    }[];
    canApprove: boolean;
    policyVersion?: string;
};

const statusToneClasses: Record<string, string> = {
    positive: 'border-emerald-200 bg-emerald-50 text-emerald-700',
    negative: 'border-rose-200 bg-rose-50 text-rose-700',
    warning: 'border-amber-200 bg-amber-50 text-amber-700',
    default: 'border-slate-200 bg-slate-50 text-slate-600',
};

function describeCondition(condition: Candidate['condition']) {
    if (!condition.field) {
        return 'No condition';
    }

    return `${condition.field} ${condition.operator ?? 'equals'} ${String(
        condition.value ?? '',
    )}`;
}

export default function AiRules({
    candidates,
    rules,
    reviews,
    pendingRequests = [],
    categories,
    transactions,
    canApprove,
}: Props) {
    const [reviewing, setReviewing] = useState<Candidate | null>(null);
    const [generating, setGenerating] = useState(false);

    useEffect(() => {
        if (pendingRequests.length === 0) {
            return;
        }

        const poll = router.poll(3000, {
            only: ['candidates', 'rules', 'reviews', 'pendingRequests'],
        });

        return () => poll.destroy();
    }, [pendingRequests.length]);

    const reviewForm = useForm({
        decision: 'approved',
        reason: '',
        notes: '',
    });

    const generateForm = useForm({
        transaction_id: '',
    });

    const pending = candidates.filter((candidate) => candidate.is_reviewable);
    const decided = candidates.filter((candidate) => !candidate.is_reviewable);

    const openReview = (candidate: Candidate) => {
        setReviewing(candidate);
        reviewForm.setData({ decision: 'approved', reason: '', notes: '' });
        reviewForm.clearErrors();
    };

    const submitReview = (event: React.FormEvent) => {
        event.preventDefault();

        if (!reviewing) {
            return;
        }

        reviewForm.post(review(reviewing.id).url, {
            preserveScroll: true,
            onSuccess: () => setReviewing(null),
        });
    };

    const submitGenerate = (event: React.FormEvent) => {
        event.preventDefault();
        generateForm.post(generate().url, {
            preserveScroll: true,
            onSuccess: () => {
                setGenerating(false);
                generateForm.reset();
            },
        });
    };

    const categoryName = (action: Record<string, unknown>) => {
        const id = action.category_id;

        if (typeof id !== 'number') {
            return null;
        }

        return categories.find((category) => category.id === id)?.name ?? null;
    };

    return (
        <>
            <Head title="AI Rules" />

            <div className="space-y-6">
                <div className="flex flex-wrap items-start justify-between gap-3">
                    <Heading
                        title="AI Rules"
                        description="AI can propose rules, but a person must review, approve and dry-run every rule before publication. Nothing is applied automatically."
                    />
                    <div className="flex gap-2">
                        <Button variant="outline" size="sm" asChild>
                            <a href={aiSettings().url}>Connections</a>
                        </Button>
                        <Button variant="outline" size="sm" asChild>
                            <a href={routingIndex().url}>Task routing</a>
                        </Button>
                        {canApprove && (
                            <Button
                                size="sm"
                                onClick={() => setGenerating(true)}
                            >
                                <Sparkles className="size-4" />
                                Propose rule
                            </Button>
                        )}
                    </div>
                </div>

                <div className="rounded-xl border border-indigo-200 bg-indigo-50 p-4 text-sm text-indigo-900 dark:border-indigo-900/60 dark:bg-indigo-950/40 dark:text-indigo-200">
                    <div className="flex items-start gap-3">
                        <ShieldCheck className="mt-0.5 size-5 shrink-0" />
                        <p className="opacity-90">
                            Rule candidates are append-only suggestions tied to
                            the request that produced them. Every review,
                            dry-run and publication is audited with the
                            reviewer and content hash.
                        </p>
                    </div>
                </div>

                {pendingRequests.length > 0 && (
                    <div className="rounded-xl border border-indigo-200 bg-indigo-50 p-4 text-sm text-indigo-900 dark:border-indigo-900/60 dark:bg-indigo-950/40 dark:text-indigo-200">
                        <div className="flex items-start gap-3">
                            <Sparkles className="mt-0.5 size-5 shrink-0 animate-pulse" />
                            <p className="opacity-90">
                                {pendingRequests.length} rule{' '}
                                {pendingRequests.length === 1
                                    ? 'proposal is'
                                    : 'proposals are'}{' '}
                                running in the background. This page
                                refreshes automatically when a candidate is
                                ready for review.
                            </p>
                        </div>
                    </div>
                )}

                <section className="space-y-3">
                    <h2 className="flex items-center gap-2 text-lg font-semibold">
                        <Sparkles className="size-4" />
                        Pending review ({pending.length})
                    </h2>

                    {pending.length === 0 && (
                        <div className="rounded-xl border border-dashed p-8 text-center text-sm text-muted-foreground">
                            No candidates are waiting for review.
                        </div>
                    )}

                    {pending.map((candidate) => (
                        <CandidateCard
                            key={candidate.id}
                            candidate={candidate}
                            categoryName={categoryName}
                            canApprove={canApprove}
                            onReview={() => openReview(candidate)}
                        />
                    ))}
                </section>

                <section className="space-y-3">
                    <h2 className="flex items-center gap-2 text-lg font-semibold">
                        <FileCheck2 className="size-4" />
                        Reviewed candidates ({decided.length})
                    </h2>

                    {decided.length === 0 && (
                        <div className="rounded-xl border border-dashed p-8 text-center text-sm text-muted-foreground">
                            No reviewed candidates yet.
                        </div>
                    )}

                    {decided.map((candidate) => (
                        <CandidateCard
                            key={candidate.id}
                            candidate={candidate}
                            categoryName={categoryName}
                            canApprove={canApprove}
                            onReview={() => openReview(candidate)}
                        />
                    ))}
                </section>

                <section className="space-y-3">
                    <h2 className="flex items-center gap-2 text-lg font-semibold">
                        <CheckCircle2 className="size-4" />
                        Published rules ({rules.length})
                    </h2>

                    {rules.length === 0 && (
                        <div className="rounded-xl border border-dashed p-8 text-center text-sm text-muted-foreground">
                            No rules have been published yet.
                        </div>
                    )}

                    {rules.map((rule) => (
                        <div
                            key={rule.id}
                            className="rounded-xl border bg-card p-4 shadow-sm"
                        >
                            <div className="flex flex-wrap items-start justify-between gap-3">
                                <div>
                                    <div className="flex flex-wrap items-center gap-2">
                                        <h3 className="font-medium">
                                            {rule.title}
                                        </h3>
                                        <Badge variant="outline">
                                            v{rule.version}
                                        </Badge>
                                        <Badge
                                            variant="outline"
                                            className={cn(
                                                statusToneClasses[
                                                    rule.status_tone
                                                ] ??
                                                    statusToneClasses.default,
                                            )}
                                        >
                                            {rule.status_label}
                                        </Badge>
                                    </div>
                                    <p className="mt-1 font-mono text-xs text-muted-foreground">
                                        {describeCondition(rule.condition)}
                                        {categoryName(rule.action)
                                            ? ` → ${categoryName(rule.action)}`
                                            : ''}
                                    </p>
                                    <p className="mt-1 text-xs text-muted-foreground">
                                        Published {rule.published_at ?? '—'}
                                    </p>
                                </div>
                                <div className="flex flex-wrap gap-2">
                                    {rule.can_disable && canApprove && (
                                        <Button
                                            size="sm"
                                            variant="outline"
                                            onClick={() =>
                                                router.post(
                                                    disable(rule.id).url,
                                                )
                                            }
                                        >
                                            <CircleSlash className="size-4" />
                                            Disable
                                        </Button>
                                    )}
                                    {rule.can_rollback && canApprove && (
                                        <Button
                                            size="sm"
                                            variant="outline"
                                            onClick={() =>
                                                router.post(
                                                    rollback(rule.id).url,
                                                )
                                            }
                                        >
                                            <RotateCcw className="size-4" />
                                            Roll back
                                        </Button>
                                    )}
                                </div>
                            </div>
                        </div>
                    ))}
                </section>

                {reviews.length > 0 && (
                    <section className="space-y-3">
                        <h2 className="text-lg font-semibold">
                            Review history
                        </h2>
                        <div className="overflow-hidden rounded-xl border bg-card">
                            <table className="w-full text-sm">
                                <thead className="bg-muted/50 text-left text-xs text-muted-foreground">
                                    <tr>
                                        <th className="px-4 py-3 font-medium">
                                            Candidate
                                        </th>
                                        <th className="px-4 py-3 font-medium">
                                            Decision
                                        </th>
                                        <th className="px-4 py-3 font-medium">
                                            Reviewer
                                        </th>
                                        <th className="px-4 py-3 font-medium">
                                            Reason
                                        </th>
                                        <th className="px-4 py-3 font-medium">
                                            When
                                        </th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y">
                                    {reviews.map((row) => (
                                        <tr key={row.id}>
                                            <td className="px-4 py-3">
                                                #{row.id}
                                            </td>
                                            <td className="px-4 py-3">
                                                {row.decision_label}
                                            </td>
                                            <td className="px-4 py-3">
                                                {row.reviewer}
                                            </td>
                                            <td className="px-4 py-3 text-xs text-muted-foreground">
                                                {row.reason ?? '—'}
                                            </td>
                                            <td className="px-4 py-3 text-xs text-muted-foreground">
                                                {row.reviewed_at}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </section>
                )}
            </div>

            <Dialog open={generating} onOpenChange={setGenerating}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Propose a rule from a transaction</DialogTitle>
                        <DialogDescription>
                            The routed provider receives only the permitted
                            transaction fields. It proposes a candidate; nothing
                            is applied and a person must review the result.
                        </DialogDescription>
                    </DialogHeader>
                    <form onSubmit={submitGenerate} className="space-y-4">
                        <div className="space-y-2">
                            <Label htmlFor="generate-transaction">
                                Transaction
                            </Label>
                            <Select
                                id="generate-transaction"
                                value={generateForm.data.transaction_id}
                                onChange={(event) =>
                                    generateForm.setData(
                                        'transaction_id',
                                        event.target.value,
                                    )
                                }
                            >
                                <option value="">Choose a transaction</option>
                                {transactions.map((transaction) => (
                                    <option
                                        key={transaction.id}
                                        value={transaction.id}
                                    >
                                        {transaction.transaction_date} ·{' '}
                                        {transaction.merchant ??
                                            transaction.description}{' '}
                                        · {transaction.category ?? 'Uncategorised'}
                                    </option>
                                ))}
                            </Select>
                            <InputError
                                message={generateForm.errors.transaction_id}
                            />
                        </div>
                        <DialogFooter>
                            <Button
                                type="submit"
                                disabled={
                                    generateForm.processing ||
                                    generateForm.data.transaction_id === ''
                                }
                            >
                                Propose candidate
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            <Dialog
                open={reviewing !== null}
                onOpenChange={(open) => !open && setReviewing(null)}
            >
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Review rule candidate</DialogTitle>
                        <DialogDescription>
                            {reviewing?.title}. Approval does not publish the
                            rule: a passing dry-run is still required.
                        </DialogDescription>
                    </DialogHeader>
                    <form onSubmit={submitReview} className="space-y-4">
                        <div className="space-y-2">
                            <Label htmlFor="review-decision">Decision</Label>
                            <Select
                                id="review-decision"
                                value={reviewForm.data.decision}
                                onChange={(event) =>
                                    reviewForm.setData(
                                        'decision',
                                        event.target.value,
                                    )
                                }
                            >
                                <option value="approved">Approve</option>
                                <option value="rejected">Reject</option>
                            </Select>
                            <InputError
                                message={reviewForm.errors.decision}
                            />
                        </div>
                        <div className="space-y-2">
                            <Label htmlFor="review-reason">
                                Reason {reviewForm.data.decision === 'rejected'
                                    ? '(required)'
                                    : '(optional)'}
                            </Label>
                            <Textarea
                                id="review-reason"
                                value={reviewForm.data.reason}
                                onChange={(event) =>
                                    reviewForm.setData(
                                        'reason',
                                        event.target.value,
                                    )
                                }
                                placeholder="Why this rule is safe or unsafe"
                            />
                            <InputError message={reviewForm.errors.reason} />
                        </div>
                        <div className="space-y-2">
                            <Label htmlFor="review-notes">
                                Review notes (optional)
                            </Label>
                            <Textarea
                                id="review-notes"
                                value={reviewForm.data.notes}
                                onChange={(event) =>
                                    reviewForm.setData(
                                        'notes',
                                        event.target.value,
                                    )
                                }
                            />
                            <InputError message={reviewForm.errors.notes} />
                        </div>
                        <DialogFooter>
                            <Button
                                type="submit"
                                disabled={reviewForm.processing}
                            >
                                Record decision
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </>
    );
}

function CandidateCard({
    candidate,
    categoryName,
    canApprove,
    onReview,
}: {
    candidate: Candidate;
    categoryName: (action: Record<string, unknown>) => string | null;
    canApprove: boolean;
    onReview: () => void;
}) {
    const target = categoryName(candidate.action);

    return (
        <div className="rounded-xl border bg-card p-4 shadow-sm">
            <div className="flex flex-wrap items-start justify-between gap-3">
                <div className="space-y-1">
                    <div className="flex flex-wrap items-center gap-2">
                        <h3 className="font-medium">{candidate.title}</h3>
                        <Badge
                            variant="outline"
                            className={cn(
                                statusToneClasses[candidate.status_tone] ??
                                    statusToneClasses.default,
                            )}
                        >
                            {candidate.status_label}
                        </Badge>
                        <Badge variant="outline">
                            v{candidate.version}
                        </Badge>
                        {candidate.confidence !== null && (
                            <Badge variant="secondary">
                                {candidate.confidence}% confidence
                            </Badge>
                        )}
                    </div>
                    <p className="font-mono text-xs text-muted-foreground">
                        {describeCondition(candidate.condition)}
                        {target ? ` → ${target}` : ''}
                    </p>
                    <p className="max-w-2xl text-sm text-muted-foreground">
                        {candidate.rationale}
                    </p>
                    <p className="text-xs text-muted-foreground">
                        Proposed by {candidate.creator} · {candidate.created_at}
                    </p>
                </div>

                {canApprove && (
                    <div className="flex flex-wrap gap-2">
                        {candidate.is_reviewable && (
                            <Button size="sm" variant="outline" onClick={onReview}>
                                Review
                            </Button>
                        )}
                        {(candidate.status === 'approved' ||
                            candidate.status === 'dry_run_passed') && (
                            <Button
                                size="sm"
                                variant="outline"
                                onClick={() =>
                                    router.post(dryRun(candidate.id).url)
                                }
                            >
                                <PlayCircle className="size-4" />
                                Dry run
                            </Button>
                        )}
                        {candidate.can_publish && (
                            <Button
                                size="sm"
                                onClick={() =>
                                    router.post(publish(candidate.id).url)
                                }
                            >
                                <CheckCircle2 className="size-4" />
                                Publish
                            </Button>
                        )}
                    </div>
                )}
            </div>

            {candidate.latest_test && (
                <p
                    className={cn(
                        'mt-3 flex items-center gap-2 rounded-lg border px-3 py-2 text-xs',
                        candidate.latest_test.passed
                            ? 'border-emerald-200 bg-emerald-50 text-emerald-800'
                            : 'border-rose-200 bg-rose-50 text-rose-800',
                    )}
                >
                    {candidate.latest_test.passed ? (
                        <CheckCircle2 className="size-3.5" />
                    ) : (
                        <XCircle className="size-3.5" />
                    )}
                    Dry-run matched {candidate.latest_test.matched_count} of{' '}
                    {candidate.latest_test.sample_count} sampled transactions ·{' '}
                    {candidate.latest_test.ran_at}
                </p>
            )}

            {candidate.reviews.length > 0 && (
                <div className="mt-3 space-y-1 border-t pt-3">
                    {candidate.reviews.map((row) => (
                        <p
                            key={row.id}
                            className="flex items-start gap-2 text-xs text-muted-foreground"
                        >
                            {row.decision === 'approved' ? (
                                <CheckCircle2 className="mt-0.5 size-3 text-emerald-500" />
                            ) : (
                                <CircleAlert className="mt-0.5 size-3 text-rose-500" />
                            )}
                            <span>
                                <span className="font-medium text-foreground">
                                    {row.reviewer}
                                </span>{' '}
                                {row.decision_label.toLowerCase()} v{row.version}
                                {row.reason ? `: ${row.reason}` : ''} ·{' '}
                                {row.reviewed_at}
                            </span>
                        </p>
                    ))}
                </div>
            )}
        </div>
    );
}
