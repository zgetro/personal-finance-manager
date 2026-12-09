<?php

namespace App\Services\Ai;

use App\Enums\AiRuleDecision;
use App\Enums\AiRuleStatus;
use App\Enums\AiTask;
use App\Models\AiRequest;
use App\Models\AiRule;
use App\Models\AiRuleCandidate;
use App\Models\AiRuleReview;
use App\Models\AiRuleTestRun;
use App\Models\Household;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AiRuleService
{
    private const CONDITION_FIELDS = ['merchant', 'description', 'amount_minor', 'amount', 'type', 'direction', 'category_id'];

    private const CONDITION_OPERATORS = ['contains', 'equals', 'gte', 'lte', 'in'];

    public function __construct(private readonly AiAuditLogger $audit) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function propose(Household $household, ?User $user, array $data, ?AiRequest $request = null): AiRuleCandidate
    {
        $this->validateCondition($data['condition'] ?? []);
        $this->validateAction($household, $data['action'] ?? []);

        $candidate = AiRuleCandidate::create([
            'household_id' => $household->id,
            'ai_request_id' => $request?->id,
            'transaction_id' => $data['transaction_id'] ?? null,
            'task' => $data['task'] ?? AiTask::RuleGeneration->value,
            'rule_type' => $data['rule_type'] ?? 'categorisation',
            'title' => $data['title'],
            'condition' => $data['condition'],
            'action' => $data['action'],
            'scope' => $data['scope'] ?? null,
            'rationale' => $data['rationale'],
            'evidence' => $data['evidence'] ?? null,
            'confidence' => isset($data['confidence']) ? max(0, min(100, (int) $data['confidence'])) : null,
            'status' => AiRuleStatus::Candidate,
            'version' => 1,
            'created_by' => $user?->id,
        ]);

        $this->audit->ruleEvent($household, $user, 'ai.rule.candidate.created', $candidate, [
            'rule_type' => $candidate->rule_type,
        ]);

        return $candidate;
    }

    public function review(
        AiRuleCandidate $candidate,
        User $reviewer,
        AiRuleDecision $decision,
        ?string $reason,
        ?string $notes,
    ): AiRuleReview {
        if (! in_array($candidate->status, [AiRuleStatus::Candidate, AiRuleStatus::Rejected], true)) {
            throw ValidationException::withMessages([
                'decision' => 'Only pending candidates can be reviewed.',
            ]);
        }

        $reason = trim((string) $reason);

        if ($decision === AiRuleDecision::Rejected && $reason === '') {
            throw ValidationException::withMessages([
                'reason' => 'A rejection reason is required.',
            ]);
        }

        $review = AiRuleReview::create([
            'ai_rule_candidate_id' => $candidate->id,
            'reviewer_id' => $reviewer->id,
            'decision' => $decision,
            'reason' => $decision === AiRuleDecision::Rejected ? $reason : ($reason ?: null),
            'notes' => $notes ? trim($notes) : null,
            'rule_version' => $candidate->version,
            'content_hash' => $candidate->contentHash(),
            'reviewed_at' => now(),
        ]);

        $candidate->update([
            'status' => $decision === AiRuleDecision::Approved ? AiRuleStatus::Approved : AiRuleStatus::Rejected,
            'reviewed_by' => $reviewer->id,
            'reviewed_at' => now(),
        ]);

        $this->audit->ruleEvent($candidate->household, $reviewer, 'ai.rule.'.$decision->value, $candidate, [
            'review_id' => $review->id,
            'reason' => $decision === AiRuleDecision::Rejected ? $reason : null,
        ]);

        return $review;
    }

    public function dryRun(AiRuleCandidate $candidate, User $user): AiRuleTestRun
    {
        if (! in_array($candidate->status, [AiRuleStatus::Approved, AiRuleStatus::DryRunPassed], true)) {
            throw ValidationException::withMessages([
                'rule' => 'Approve the candidate before running a dry-run.',
            ]);
        }

        $this->validateCondition($candidate->condition);

        $sample = Transaction::query()
            ->where('household_id', $candidate->household_id)
            ->orderByDesc('transaction_date')
            ->limit(250)
            ->get();

        $matched = $sample->filter(fn (Transaction $transaction) => $this->matches($candidate, $transaction));
        $passed = $matched->count() <= 250;

        $run = AiRuleTestRun::create([
            'ai_rule_candidate_id' => $candidate->id,
            'user_id' => $user->id,
            'sample_count' => $sample->count(),
            'matched_count' => $matched->count(),
            'passed' => $passed,
            'result' => [
                'sample_transaction_ids' => $matched->take(10)->pluck('id')->values()->all(),
                'matched_count' => $matched->count(),
                'sample_count' => $sample->count(),
            ],
            'ran_at' => now(),
        ]);

        if ($passed) {
            $candidate->update(['status' => AiRuleStatus::DryRunPassed]);
        }

        $this->audit->ruleEvent($candidate->household, $user, 'ai.rule.dry_run', $candidate, [
            'matched_count' => $matched->count(),
            'sample_count' => $sample->count(),
            'passed' => $passed,
        ]);

        return $run;
    }

    public function publish(AiRuleCandidate $candidate, User $user): AiRule
    {
        if (! $candidate->status->canBePublished()) {
            throw ValidationException::withMessages([
                'rule' => 'The candidate must be approved and dry-run before publication.',
            ]);
        }

        if (! $candidate->hasPassingTest()) {
            throw ValidationException::withMessages([
                'rule' => 'Run a passing dry-run before publishing this rule.',
            ]);
        }

        if ($candidate->publishedRule()->exists()) {
            throw ValidationException::withMessages([
                'rule' => 'This candidate has already been published.',
            ]);
        }

        $previous = AiRule::query()
            ->where('household_id', $candidate->household_id)
            ->where('rule_type', $candidate->rule_type)
            ->where('title', $candidate->title)
            ->where('status', AiRuleStatus::Published->value)
            ->latest('version')
            ->latest('id')
            ->first();

        if ($previous instanceof AiRule) {
            $previous->update(['status' => AiRuleStatus::Superseded]);
        }

        $rule = AiRule::create([
            'household_id' => $candidate->household_id,
            'ai_rule_candidate_id' => $candidate->id,
            'rule_type' => $candidate->rule_type,
            'title' => $candidate->title,
            'condition' => $candidate->condition,
            'action' => $candidate->action,
            'scope' => $candidate->scope,
            'version' => $previous instanceof AiRule ? $previous->version + 1 : $candidate->version,
            'status' => AiRuleStatus::Published,
            'content_hash' => $candidate->contentHash(),
            'published_at' => now(),
            'published_by' => $user->id,
            'previous_rule_id' => $previous?->id,
        ]);

        $candidate->update(['status' => AiRuleStatus::Published]);

        $this->audit->ruleEvent($candidate->household, $user, 'ai.rule.published', $rule, [
            'candidate_id' => $candidate->id,
            'rule_id' => $rule->id,
        ]);

        return $rule;
    }

    public function disable(AiRule $rule, User $user): AiRule
    {
        if ($rule->status !== AiRuleStatus::Published) {
            throw ValidationException::withMessages(['rule' => 'Only a published rule can be disabled.']);
        }

        $rule->update(['status' => AiRuleStatus::Disabled]);

        $this->audit->ruleEvent($rule->household, $user, 'ai.rule.disabled', $rule, ['rule_id' => $rule->id]);

        return $rule->refresh();
    }

    public function rollback(AiRule $rule, User $user): AiRule
    {
        $previous = $rule->previous;

        if (! $previous instanceof AiRule) {
            throw ValidationException::withMessages(['rule' => 'There is no previous version to restore.']);
        }

        $rule->update(['status' => AiRuleStatus::Superseded]);

        $restored = AiRule::create([
            'household_id' => $rule->household_id,
            'ai_rule_candidate_id' => $previous->ai_rule_candidate_id,
            'rule_type' => $previous->rule_type,
            'title' => $previous->title,
            'condition' => $previous->condition,
            'action' => $previous->action,
            'scope' => $previous->scope,
            'version' => ((int) AiRule::query()->where('household_id', $rule->household_id)->max('version')) + 1,
            'status' => AiRuleStatus::Published,
            'content_hash' => $previous->content_hash,
            'published_at' => now(),
            'published_by' => $user->id,
            'previous_rule_id' => $previous->id,
            'meta' => ['restored_from' => $previous->id, 'rolled_back_from' => $rule->id],
        ]);

        $this->audit->ruleEvent($rule->household, $user, 'ai.rule.rolled_back', $restored, [
            'rolled_back_rule_id' => $rule->id,
            'restored_from' => $previous->id,
        ]);

        return $restored;
    }

    /**
     * @param  array<string, mixed>  $condition
     */
    private function validateCondition(array $condition): void
    {
        $field = $condition['field'] ?? null;
        $operator = $condition['operator'] ?? null;

        if (! in_array($field, self::CONDITION_FIELDS, true)) {
            throw ValidationException::withMessages(['condition' => 'The rule condition field is not permitted.']);
        }

        if (! in_array($operator, self::CONDITION_OPERATORS, true)) {
            throw ValidationException::withMessages(['condition' => 'The rule condition operator is not supported.']);
        }

        if (! array_key_exists('value', $condition)) {
            throw ValidationException::withMessages(['condition' => 'The rule condition requires a value.']);
        }
    }

    /**
     * @param  array<string, mixed>  $action
     */
    private function validateAction(Household $household, array $action): void
    {
        if (isset($action['category_id'])) {
            $exists = $household->categories()->whereKey($action['category_id'])->exists();

            if (! $exists) {
                throw ValidationException::withMessages(['action' => 'The target category does not belong to this household.']);
            }
        }
    }

    private function matches(AiRuleCandidate $candidate, Transaction $transaction): bool
    {
        $condition = $candidate->condition;
        $field = $condition['field'] ?? null;
        $operator = $condition['operator'] ?? null;
        $value = $condition['value'] ?? null;

        $actual = match ($field) {
            'merchant' => $transaction->merchant ?? '',
            'description' => $transaction->description,
            'amount', 'amount_minor' => $transaction->amount_minor,
            'type' => $transaction->type->value,
            'direction' => $transaction->direction,
            'category_id' => $transaction->category_id,
            default => null,
        };

        if ($actual === null) {
            return false;
        }

        return match ($operator) {
            'contains' => is_string($actual) && Str::contains(Str::lower($actual), Str::lower((string) $value)),
            'equals' => is_string($actual)
                ? Str::lower($actual) === Str::lower((string) $value)
                : $actual == $value,
            'gte' => is_numeric($actual) && $actual >= (float) $value,
            'lte' => is_numeric($actual) && $actual <= (float) $value,
            'in' => in_array($actual, (array) $value, true),
            default => false,
        };
    }
}
