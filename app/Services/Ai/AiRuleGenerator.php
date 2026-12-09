<?php

namespace App\Services\Ai;

use App\Enums\AiTask;
use App\Models\AiRequest;
use App\Models\AiRuleCandidate;
use App\Models\Household;
use App\Models\Transaction;
use App\Models\User;
use App\Services\Ai\Dto\AiExecution;
use App\Services\Ai\Exceptions\AiUnavailableException;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AiRuleGenerator
{
    public function __construct(
        private readonly AiTaskRouter $router,
        private readonly AiPrivacyGateway $privacy,
        private readonly AiRequestExecutor $executor,
        private readonly AiRuleService $rules,
        private readonly AiUsageRecorder $usage,
    ) {}

    /**
     * Build the permitted transaction payload and queue the provider request.
     */
    public function request(Household $household, User $user, Transaction $transaction): AiRequest
    {
        if ($transaction->household_id !== $household->id) {
            throw ValidationException::withMessages([
                'transaction_id' => 'The transaction does not belong to this household.',
            ]);
        }

        $routes = $this->router->routesFor(AiTask::RuleGeneration, $household);

        if ($routes->isEmpty()) {
            throw new AiUnavailableException(
                'No eligible provider is routed for rule generation. Route the task to a local provider first.',
                'no_provider',
            );
        }

        $connection = $routes->first()->connection;

        if ($connection === null) {
            throw new AiUnavailableException('The routed connection is unavailable.', 'no_provider');
        }

        $categoryOptions = $household->categories()
            ->where('type', 'expense')
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn ($category) => ['id' => $category->id, 'label' => $category->name])
            ->all();

        $payload = $this->privacy->buildTransactionPayload(
            AiTask::RuleGeneration,
            $household,
            $transaction,
            $connection,
            $categoryOptions,
        );

        return $this->executor->queue(
            AiTask::RuleGeneration,
            $household,
            $user,
            $payload,
            $this->systemPrompt(),
        );
    }

    public function finalize(AiExecution $execution): AiRuleCandidate
    {
        $request = $execution->request;
        $household = $request->household;
        $payload = $execution->payload;

        $decoded = $this->decodeJson($execution->completion->text);

        if ($decoded === null) {
            $this->usage->markInvalid($request, 'The rule response was not valid JSON.');

            throw new AiUnavailableException(
                'The provider did not return a usable rule proposal. The usage record was kept.',
                'unsupported_response',
                $request->id,
            );
        }

        $condition = is_array($decoded['condition'] ?? null) ? $decoded['condition'] : null;
        $rationale = trim((string) ($decoded['rationale'] ?? ''));
        $title = trim((string) ($decoded['title'] ?? ''));

        if ($condition === null || $rationale === '' || $title === '') {
            $this->usage->markInvalid($request, 'The provider returned an incomplete rule proposal.');

            throw new AiUnavailableException(
                'The provider returned a rule that is missing a title, condition or rationale.',
                'unsupported_response',
                $request->id,
            );
        }

        $categoryId = $this->resolveCategoryId($household, $decoded);

        if ($categoryId === null) {
            $this->usage->markInvalid($request, 'The suggested category did not match a household category.');

            throw ValidationException::withMessages([
                'action' => 'The suggested category does not match a household category. Review the proposal and route the task again.',
            ]);
        }

        $candidate = $this->rules->propose($household, $request->user, [
            'task' => AiTask::RuleGeneration->value,
            'rule_type' => 'categorisation',
            'title' => Str::limit($title, 120, ''),
            'condition' => $condition,
            'action' => ['category_id' => $categoryId],
            'rationale' => Str::limit($rationale, 1000, ''),
            'evidence' => [
                'amount_bucket' => $payload['amount_bucket'] ?? null,
                'direction' => $payload['direction'] ?? null,
                'type' => $payload['type'] ?? null,
            ],
            'confidence' => $decoded['confidence'] ?? null,
        ], $request);

        $request->update([
            'result' => [
                'candidate_id' => $candidate->id,
                'title' => $candidate->title,
            ],
        ]);

        return $candidate;
    }

    /**
     * @param  array<string, mixed>  $decoded
     */
    private function resolveCategoryId(Household $household, array $decoded): ?int
    {
        $action = is_array($decoded['action'] ?? null) ? $decoded['action'] : [];
        $label = trim((string) ($action['category'] ?? $action['label'] ?? ''));

        if ($label === '') {
            return null;
        }

        return $household->categories()
            ->whereRaw('LOWER(name) = ?', [Str::lower($label)])
            ->value('id');
    }

    private function systemPrompt(): string
    {
        return implode("\n", [
            'You propose one deterministic categorisation rule candidate for a personal finance manager.',
            'Use only the supplied fields. Never invent identities, accounts, merchants, statements or free text.',
            'A person will review your proposal; you must not claim that anything was applied.',
            'Return a single JSON object with exactly these keys: title (string), condition (object with field, operator, value), action (object with category), rationale (string), confidence (integer 0-100).',
            'Allowed condition fields: merchant, description, amount_minor, amount, type, direction, category_id.',
            'Allowed operators: contains, equals, gte, lte, in.',
            'The action category must be one of the supplied category_options labels.',
        ]);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function decodeJson(string $text): ?array
    {
        $text = trim($text);
        $text = preg_replace('/^```(?:json)?\s*/i', '', $text) ?? $text;
        $text = preg_replace('/\s*```$/', '', $text) ?? $text;

        $start = strpos($text, '{');
        $end = strrpos($text, '}');

        if ($start === false || $end === false || $end <= $start) {
            return null;
        }

        $decoded = json_decode(substr($text, $start, $end - $start + 1), true);

        return is_array($decoded) ? $decoded : null;
    }
}
