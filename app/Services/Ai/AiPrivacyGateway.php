<?php

namespace App\Services\Ai;

use App\Enums\AiTask;
use App\Models\AiConnection;
use App\Models\AiTaskPolicy;
use App\Models\Household;
use App\Models\Transaction;
use App\Services\Ai\Exceptions\AiPolicyViolationException;
use Illuminate\Support\Str;

class AiPrivacyGateway
{
    /**
     * Resolve the effective policy for a task. Household overrides win over the
     * built-in defaults; defaults are never persisted implicitly.
     */
    public function policy(AiTask $task, Household $household): AiTaskPolicy
    {
        $policy = $household->aiTaskPolicies()
            ->where('task', $task->value)
            ->first();

        return $policy ?? $this->defaultPolicy($task);
    }

    public function defaultPolicy(AiTask $task): AiTaskPolicy
    {
        $definition = config('ai.tasks.'.$task->value);

        return new AiTaskPolicy([
            'household_id' => null,
            'task' => $task->value,
            'policy_version' => config('ai.policy_version'),
            'data_class' => $definition['data_class'],
            'allow_hosted' => $definition['default_allow_hosted'],
            'allow_transaction_detail' => $definition['default_allow_transaction_detail'],
            'allowed_fields' => $definition['allowed_fields'],
            'is_enabled' => true,
        ]);
    }

    /**
     * @param  array<int, array{label: string, total_minor: int}>  $categories
     * @param  array{income_minor: int, expenses_minor: int, net_minor: int}  $totals
     * @return array<string, mixed>
     */
    public function buildPlanningPayload(
        AiTask $task,
        Household $household,
        string $period,
        string $currency,
        array $categories,
        array $totals,
    ): array {
        if (! $task->isPlanning()) {
            throw new AiPolicyViolationException('Only planning tasks may use aggregate payloads.');
        }

        $policy = $this->policy($task, $household);

        if (! $policy->is_enabled) {
            throw new AiPolicyViolationException('This planning task is disabled by policy.');
        }

        $limit = (int) config('ai.max_categories', 40);

        $payload = [
            'task' => $task->value,
            'period' => $period,
            'currency' => strtoupper($currency),
            'expense_categories' => collect($categories)
                ->take($limit)
                ->map(fn (array $category) => [
                    'label' => (string) $category['label'],
                    'total_minor' => (int) $category['total_minor'],
                ])
                ->values()
                ->all(),
            'totals' => [
                'income_minor' => (int) $totals['income_minor'],
                'expenses_minor' => (int) $totals['expenses_minor'],
                'net_minor' => (int) $totals['net_minor'],
            ],
            'instructions' => (string) config('ai.tasks.'.$task->value.'.instructions'),
        ];

        $this->assertSafePayload($payload, $task, $policy);

        return $payload;
    }

    /**
     * @param  array<int, array{id: int, label: string}>  $categoryOptions
     * @return array<string, mixed>
     */
    public function buildTransactionPayload(
        AiTask $task,
        Household $household,
        Transaction $transaction,
        AiConnection $connection,
        array $categoryOptions,
    ): array {
        if ($task->dataClass() !== 'transaction') {
            throw new AiPolicyViolationException('This task is not a transaction-intelligence task.');
        }

        $policy = $this->policy($task, $household);

        if (! $policy->is_enabled) {
            throw new AiPolicyViolationException('This transaction task is disabled by policy.');
        }

        if (! $connection->is_local && ! $policy->allow_hosted) {
            throw new AiPolicyViolationException('Hosted providers are not permitted for transaction-level data. Configure a local provider or change the policy.');
        }

        $payload = [
            'task' => $task->value,
            'direction' => $transaction->direction,
            'type' => $transaction->type->value,
            'amount_bucket' => $this->amountBucket($transaction->amount_minor),
            'currency' => strtoupper($transaction->currency_code),
            'category_options' => collect($categoryOptions)
                ->map(fn (array $category) => (string) $category['label'])
                ->values()
                ->all(),
            'instructions' => (string) config('ai.tasks.'.$task->value.'.instructions'),
        ];

        if ($connection->is_local && $policy->allow_transaction_detail && $transaction->merchant) {
            $payload['merchant_pattern'] = $this->merchantPattern($transaction->merchant);
        }

        $this->assertSafePayload($payload, $task, $policy);

        return $payload;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function assertSafePayload(array $payload, AiTask $task, ?AiTaskPolicy $policy = null): void
    {
        $policy ??= $this->defaultPolicy($task);
        $allowed = array_values(array_filter($policy->allowed_fields ?? []));

        foreach (array_keys($payload) as $key) {
            if (! in_array($key, $allowed, true)) {
                throw new AiPolicyViolationException(sprintf('Field "%s" is not allowed for %s.', $key, $task->value));
            }
        }

        $this->scanKeys($payload, $task);
        $this->scanValues($payload);

        $encoded = json_encode($payload, JSON_THROW_ON_ERROR);

        if (strlen($encoded) > (int) config('ai.max_payload_bytes', 16384)) {
            throw new AiPolicyViolationException('The payload exceeds the maximum permitted size.');
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function fingerprint(array $payload): string
    {
        return hash('sha256', json_encode($this->sortRecursive($payload), JSON_THROW_ON_ERROR));
    }

    /**
     * @return array<string, mixed>
     */
    public function buildConnectionTestPayload(): array
    {
        return [
            'task' => AiTask::ConnectionTest->value,
            'prompt' => 'Reply with the single word: ready',
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function scanKeys(array $payload, AiTask $task): void
    {
        $forbidden = config('ai.forbidden_key_fragments', []);

        foreach ($payload as $key => $value) {
            $needle = strtolower((string) $key);

            foreach ($forbidden as $fragment) {
                if ($needle !== 'merchant_pattern' && str_contains($needle, $fragment)) {
                    throw new AiPolicyViolationException(sprintf('Key "%s" contains prohibited fragment "%s" for %s.', $key, $fragment, $task->value));
                }
            }

            if (is_array($value)) {
                $this->scanKeys($value, $task);
            }
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function scanValues(array $payload): void
    {
        foreach ($payload as $key => $value) {
            if (is_array($value)) {
                $this->scanValues($value);

                continue;
            }

            if (! is_string($value) || $key === 'instructions' || $key === 'category_options') {
                continue;
            }

            if (preg_match('/[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}/i', $value) === 1) {
                throw new AiPolicyViolationException('A value looks like an email address.');
            }

            if (preg_match('/\b(?:\d[ -]?){13,19}\b/', $value) === 1 || preg_match('/\b\d{9,}\b/', $value) === 1) {
                throw new AiPolicyViolationException('A value looks like an account or card number.');
            }
        }
    }

    private function amountBucket(int $amountMinor): string
    {
        $amount = abs($amountMinor) / 100;

        return match (true) {
            $amount < 10 => 'under_10',
            $amount < 50 => '10_to_50',
            $amount < 100 => '50_to_100',
            $amount < 500 => '100_to_500',
            default => '500_plus',
        };
    }

    private function merchantPattern(string $merchant): string
    {
        $normalised = Str::lower($merchant);
        $normalised = preg_replace('/[^a-z0-9 ]+/', ' ', $normalised) ?? '';
        $normalised = preg_replace('/\b\d+\b/', ' ', $normalised) ?? '';
        $normalised = preg_replace('/\s+/', ' ', $normalised) ?? '';

        return Str::limit(trim($normalised), 40, '');
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function sortRecursive(array $payload): array
    {
        ksort($payload);

        foreach ($payload as $key => $value) {
            if (is_array($value)) {
                $payload[$key] = $this->sortRecursive($value);
            }
        }

        return $payload;
    }
}
