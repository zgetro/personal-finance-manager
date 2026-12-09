<?php

namespace App\Http\Controllers\Settings;

use App\Enums\AiRequestStatus;
use App\Enums\AiRuleDecision;
use App\Enums\AiRuleStatus;
use App\Enums\AiTask;
use App\Http\Controllers\Controller;
use App\Models\AiRule;
use App\Models\AiRuleCandidate;
use App\Models\AiRuleReview;
use App\Models\AiRuleTestRun;
use App\Models\Transaction;
use App\Services\Ai\AiRuleGenerator;
use App\Services\Ai\AiRuleService;
use App\Services\Ai\Exceptions\AiPolicyViolationException;
use App\Services\Ai\Exceptions\AiUnavailableException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class AiRuleController extends Controller
{
    public function index(Request $request): Response
    {
        $household = $this->household($request);
        $this->authorizeAiReview($request);

        $candidates = $household->aiRuleCandidates()
            ->with([
                'creator',
                'reviewer',
                'reviews' => fn ($query) => $query->latest('reviewed_at'),
                'testRuns' => fn ($query) => $query->latest('ran_at'),
                'publishedRule',
            ])
            ->orderByDesc('created_at')
            ->get()
            ->map(fn (AiRuleCandidate $candidate) => $this->presentCandidate($candidate));

        $rules = $household->aiRules()
            ->with(['previous'])
            ->orderByDesc('published_at')
            ->orderByDesc('id')
            ->limit(50)
            ->get()
            ->map(fn (AiRule $rule) => $this->presentRule($rule));

        $reviews = AiRuleReview::query()
            ->with(['reviewer', 'candidate'])
            ->whereHas('candidate', fn ($query) => $query->where('household_id', $household->id))
            ->latest('reviewed_at')
            ->limit(25)
            ->get()
            ->map(fn (AiRuleReview $review) => [
                'id' => $review->id,
                'candidate_id' => $review->ai_rule_candidate_id,
                'candidate_title' => $review->candidate?->title,
                'decision' => $review->decision->value,
                'decision_label' => $review->decision->label(),
                'reviewer' => $review->reviewer?->name ?? 'Deleted user',
                'reason' => $review->reason,
                'notes' => $review->notes,
                'version' => $review->rule_version,
                'reviewed_at' => $review->reviewed_at->format('d M Y, H:i'),
            ]);

        return Inertia::render('settings/ai/rules', [
            'candidates' => $candidates,
            'rules' => $rules,
            'reviews' => $reviews,
            'pendingRequests' => $household->aiRequests()
                ->where('task', AiTask::RuleGeneration->value)
                ->whereIn('status', [AiRequestStatus::Queued->value, AiRequestStatus::Running->value])
                ->latest('created_at')
                ->get()
                ->map(fn ($aiRequest) => [
                    'id' => $aiRequest->id,
                    'status' => $aiRequest->status->label(),
                    'created_at' => $aiRequest->created_at?->diffForHumans(),
                ])
                ->values(),
            'tasks' => AiTask::options(),
            'categories' => $household->categories()->orderBy('name')->get(['id', 'name', 'type', 'color']),
            'transactions' => $household->transactions()
                ->with('category')
                ->orderByDesc('transaction_date')
                ->orderByDesc('id')
                ->limit(50)
                ->get()
                ->map(fn (Transaction $transaction) => [
                    'id' => $transaction->id,
                    'description' => $transaction->description,
                    'merchant' => $transaction->merchant,
                    'amount_minor' => $transaction->amount_minor,
                    'currency_code' => $transaction->currency_code,
                    'transaction_date' => $transaction->transaction_date?->format('d M Y'),
                    'category' => $transaction->category?->name,
                ]),
            'canApprove' => $this->membership($request)->canReviewAiRules(),
        ]);
    }

    public function generate(Request $request, AiRuleGenerator $generator): RedirectResponse
    {
        $household = $this->household($request);
        $this->authorizeAiReview($request);

        $validated = $request->validate([
            'transaction_id' => ['required', 'integer'],
        ]);

        $transaction = $household->transactions()->findOrFail($validated['transaction_id']);

        try {
            $aiRequest = $generator->request($household, $request->user(), $transaction);
        } catch (AiUnavailableException $exception) {
            Inertia::flash('toast', ['type' => 'error', 'message' => $exception->safeMessage]);

            return back();
        } catch (AiPolicyViolationException $exception) {
            Inertia::flash('toast', [
                'type' => 'error',
                'message' => 'The routed provider is not allowed to receive this transaction data. Route the task to a local provider first.',
            ]);

            return back();
        }

        $aiRequest->refresh();

        if ($aiRequest->status === AiRequestStatus::Success) {
            Inertia::flash('toast', ['type' => 'success', 'message' => 'Rule candidate proposed. Review it before approval.']);
        } elseif ($aiRequest->status->isPending()) {
            Inertia::flash('toast', ['type' => 'success', 'message' => 'Rule proposal queued. It will appear here when ready.']);
        } else {
            Inertia::flash('toast', [
                'type' => 'error',
                'message' => $aiRequest->error_message ?? 'The rule proposal could not be completed.',
            ]);
        }

        return back();
    }

    public function review(Request $request, AiRuleCandidate $candidate, AiRuleService $rules): RedirectResponse
    {
        $household = $this->household($request);
        $this->authorizeAiReview($request);
        abort_unless($candidate->household_id === $household->id, 404);

        $validated = $request->validate([
            'decision' => ['required', Rule::enum(AiRuleDecision::class)],
            'reason' => ['nullable', 'string', 'max:500'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $rules->review(
            $candidate,
            $request->user(),
            AiRuleDecision::from($validated['decision']),
            $validated['reason'] ?? null,
            $validated['notes'] ?? null,
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Review decision recorded.']);

        return back();
    }

    public function dryRun(Request $request, AiRuleCandidate $candidate, AiRuleService $rules): RedirectResponse
    {
        $household = $this->household($request);
        $this->authorizeAiReview($request);
        abort_unless($candidate->household_id === $household->id, 404);

        $run = $rules->dryRun($candidate, $request->user());

        Inertia::flash('toast', [
            'type' => $run->passed ? 'success' : 'error',
            'message' => sprintf('Dry-run matched %d of %d sampled transactions.', $run->matched_count, $run->sample_count),
        ]);

        return back();
    }

    public function publish(Request $request, AiRuleCandidate $candidate, AiRuleService $rules): RedirectResponse
    {
        $household = $this->household($request);
        $this->authorizeAiReview($request);
        abort_unless($candidate->household_id === $household->id, 404);

        $rules->publish($candidate, $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Rule published and versioned.']);

        return back();
    }

    public function disable(Request $request, AiRule $rule, AiRuleService $rules): RedirectResponse
    {
        $household = $this->household($request);
        $this->authorizeAiReview($request);
        abort_unless($rule->household_id === $household->id, 404);

        $rules->disable($rule, $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Rule disabled.']);

        return back();
    }

    public function rollback(Request $request, AiRule $rule, AiRuleService $rules): RedirectResponse
    {
        $household = $this->household($request);
        $this->authorizeAiReview($request);
        abort_unless($rule->household_id === $household->id, 404);

        $restored = $rules->rollback($rule, $request->user());

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => sprintf('Restored rule version %d.', $restored->version),
        ]);

        return back();
    }

    /**
     * @return array<string, mixed>
     */
    private function presentCandidate(AiRuleCandidate $candidate): array
    {
        $latestTest = $candidate->testRuns->sortByDesc('ran_at')->first();

        return [
            'id' => $candidate->id,
            'title' => $candidate->title,
            'rule_type' => $candidate->rule_type,
            'task' => $candidate->task->value,
            'task_label' => $candidate->task->label(),
            'condition' => $candidate->condition,
            'action' => $candidate->action,
            'scope' => $candidate->scope,
            'rationale' => $candidate->rationale,
            'evidence' => $candidate->evidence,
            'confidence' => $candidate->confidence,
            'version' => $candidate->version,
            'status' => $candidate->status->value,
            'status_label' => $candidate->status->label(),
            'status_tone' => $candidate->status->tone(),
            'creator' => $candidate->creator?->name ?? 'System',
            'reviewer' => $candidate->reviewer?->name,
            'created_at' => $candidate->created_at?->format('d M Y, H:i'),
            'reviewed_at' => $candidate->reviewed_at?->format('d M Y, H:i'),
            'is_reviewable' => $candidate->status->isReviewable(),
            'can_publish' => $candidate->status->canBePublished()
                && $candidate->testRuns->contains(fn (AiRuleTestRun $run) => $run->passed)
                && $candidate->publishedRule === null,
            'latest_test' => $latestTest ? [
                'matched_count' => $latestTest->matched_count,
                'sample_count' => $latestTest->sample_count,
                'passed' => $latestTest->passed,
                'ran_at' => $latestTest->ran_at->format('d M Y, H:i'),
            ] : null,
            'reviews' => $candidate->reviews
                ->map(fn (AiRuleReview $review) => [
                    'id' => $review->id,
                    'decision' => $review->decision->value,
                    'decision_label' => $review->decision->label(),
                    'reviewer' => $review->reviewer?->name ?? 'Deleted user',
                    'reason' => $review->reason,
                    'notes' => $review->notes,
                    'version' => $review->rule_version,
                    'reviewed_at' => $review->reviewed_at->format('d M Y, H:i'),
                ])
                ->values(),
            'published_rule_id' => $candidate->publishedRule?->id,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function presentRule(AiRule $rule): array
    {
        return [
            'id' => $rule->id,
            'title' => $rule->title,
            'rule_type' => $rule->rule_type,
            'condition' => $rule->condition,
            'action' => $rule->action,
            'scope' => $rule->scope,
            'version' => $rule->version,
            'status' => $rule->status->value,
            'status_label' => $rule->status->label(),
            'status_tone' => $rule->status->tone(),
            'published_at' => $rule->published_at?->format('d M Y, H:i'),
            'previous_rule_id' => $rule->previous_rule_id,
            'can_disable' => $rule->status === AiRuleStatus::Published,
            'can_rollback' => $rule->status === AiRuleStatus::Published && $rule->previous_rule_id !== null,
            'candidate_id' => $rule->ai_rule_candidate_id,
        ];
    }
}
