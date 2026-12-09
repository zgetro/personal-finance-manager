<?php

namespace App\Services\Ai;

use App\Enums\AiTask;
use App\Enums\BudgetPeriod;
use App\Models\AiRequest;
use App\Models\Budget;
use App\Models\Goal;
use App\Models\Household;
use App\Models\User;
use App\Services\Ai\Dto\AiExecution;
use App\Services\Ai\Exceptions\AiUnavailableException;
use App\Services\FinanceReports;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AiPlanningAssistant
{
    public function __construct(
        private readonly FinanceReports $reports,
        private readonly AiPrivacyGateway $privacy,
        private readonly AiRequestExecutor $executor,
        private readonly AiUsageRecorder $usage,
        private readonly AiAuditLogger $audit,
    ) {}

    /**
     * @return array{income_minor: int, expenses_minor: int, net_minor: int, categories: array<int, array{label: string, total_minor: int}>}
     */
    public function aggregates(Household $household, CarbonImmutable $start, CarbonImmutable $end): array
    {
        $summary = $this->reports->summary($household, $start, $end);

        $categories = $this->reports->byCategory($household, $start, $end)
            ->map(fn (array $category) => [
                'label' => $category['name'],
                'total_minor' => (int) $category['amount_minor'],
            ])
            ->values()
            ->all();

        return [
            'income_minor' => $summary['income_minor'],
            'expenses_minor' => $summary['expenses_minor'],
            'net_minor' => $summary['net_minor'],
            'categories' => $categories,
        ];
    }

    /**
     * @return array{0: CarbonImmutable, 1: CarbonImmutable, 2: string}
     */
    public function periodRange(string $period): array
    {
        $now = CarbonImmutable::now();

        return match ($period) {
            'next_quarter' => [$now->startOfDay(), $now->addMonths(3)->endOfDay(), 'next 3 months'],
            'year_to_date' => [$now->startOfYear(), $now->endOfDay(), 'year to date'],
            default => [$now->startOfMonth(), $now->endOfMonth(), 'this month'],
        };
    }

    /**
     * Build the aggregate-only payload and queue the provider request.
     */
    public function request(AiTask $task, Household $household, User $user, string $period = 'monthly'): AiRequest
    {
        if (! $task->isPlanning()) {
            throw ValidationException::withMessages(['task' => 'Only planning tasks are available in the assistant.']);
        }

        [$start, $end, $periodLabel] = $this->periodRange($period);
        $aggregates = $this->aggregates($household, $start, $end);

        $payload = $this->privacy->buildPlanningPayload(
            $task,
            $household,
            $periodLabel,
            $household->currency_code,
            $aggregates['categories'],
            $aggregates,
        );

        return $this->executor->queue(
            $task,
            $household,
            $user,
            $payload,
            $this->systemPrompt($task),
        );
    }

    /**
     * Decode, normalise and persist the provider response for a queued request.
     *
     * @return array<string, mixed>
     */
    public function finalize(AiExecution $execution): array
    {
        $request = $execution->request;
        $household = $request->household;
        $payload = $execution->payload;
        $categories = is_array($payload['expense_categories'] ?? null) ? $payload['expense_categories'] : [];

        $decoded = $this->decodeJson($execution->completion->text);

        if ($decoded === null) {
            $this->usage->markInvalid($request, 'The planning response was not valid JSON.');

            throw new AiUnavailableException(
                'The provider did not return the required JSON. The usage record was kept, but no suggestion was applied.',
                'unsupported_response',
                $request->id,
            );
        }

        $suggestion = $this->normalise($decoded, $household, $categories);

        $result = [
            'task' => $request->task->value,
            'task_label' => $request->task->label(),
            'period' => (string) ($payload['period'] ?? 'this month'),
            'currency' => (string) ($payload['currency'] ?? $household->currency_code),
            ...$suggestion,
            'meta' => [
                'request_id' => $request->id,
                'provider' => $execution->connection->provider?->name ?? $execution->connection->name,
                'provider_local' => $execution->connection->is_local,
                'model' => $execution->completion->model,
                'policy_version' => $execution->policyVersion,
                'duration_ms' => $request->duration_ms,
                'fallback_used' => $request->fallback_used,
            ],
            'payload_preview' => [
                'fields' => array_keys($payload),
                'expense_categories' => $categories,
                'totals' => $payload['totals'] ?? ['income_minor' => 0, 'expenses_minor' => 0, 'net_minor' => 0],
            ],
        ];

        $request->update(['result' => $result]);

        $this->audit->taskEvent($household, $request->user, $request->task, 'ai.planning.generated', [
            'request_id' => $request->id,
            'provider' => $execution->connection->provider?->key,
            'model' => $execution->completion->model,
            'period' => $result['period'],
        ]);

        return $result;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function suggestionFor(?AiRequest $request): ?array
    {
        if ($request === null || ! is_array($request->result)) {
            return null;
        }

        return $request->result;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function latestSuggestion(Household $household): ?array
    {
        $request = $household->aiRequests()
            ->whereIn('task', collect(AiTask::planning())->map(fn (AiTask $task) => $task->value)->all())
            ->where('status', 'success')
            ->whereNotNull('result')
            ->latest('completed_at')
            ->first();

        return $this->suggestionFor($request);
    }

    /**
     * Explicit human confirmation: only called from a deliberate accept action.
     *
     * @param  array<string, mixed>  $data
     */
    public function accept(AiTask $task, Household $household, User $user, array $data): Budget|Goal
    {
        return match ($task) {
            AiTask::BudgetPlanning => $this->acceptBudget($household, $user, $data),
            AiTask::GoalPlanning => $this->acceptGoal($household, $user, $data),
            default => throw ValidationException::withMessages([
                'task' => 'Investment-planning output is informational only and cannot be applied automatically.',
            ]),
        };
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function acceptBudget(Household $household, User $user, array $data): Budget
    {
        $budget = Budget::create([
            'household_id' => $household->id,
            'member_id' => null,
            'category_id' => $data['category_id'] ?? null,
            'name' => $data['name'],
            'amount_minor' => Money::toMinor($data['amount'], $household->currency_code),
            'currency_code' => $household->currency_code,
            'period' => BudgetPeriod::Monthly,
            'starts_on' => now()->startOfMonth(),
            'ends_on' => null,
            'is_active' => true,
        ]);

        $this->audit->record($household, $user, 'ai.suggestion.accepted', $budget, [
            'task' => AiTask::BudgetPlanning->value,
            'request_id' => $data['request_id'] ?? null,
        ]);

        return $budget;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function acceptGoal(Household $household, User $user, array $data): Goal
    {
        $goal = Goal::create([
            'household_id' => $household->id,
            'member_id' => null,
            'name' => $data['name'],
            'description' => $data['description'] ?? null,
            'target_amount_minor' => Money::toMinor($data['amount'], $household->currency_code),
            'currency_code' => $household->currency_code,
            'start_date' => now()->toDateString(),
            'target_date' => $data['target_date'] ?? null,
            'priority' => 'medium',
            'status' => 'active',
        ]);

        $this->audit->record($household, $user, 'ai.suggestion.accepted', $goal, [
            'task' => AiTask::GoalPlanning->value,
            'request_id' => $data['request_id'] ?? null,
        ]);

        return $goal;
    }

    /**
     * @param  array<string, mixed>  $decoded
     * @param  array<int, array{label: string, total_minor: int}>  $categories
     * @return array{summary: string, limitations: string, allocations: array<int, array<string, mixed>>, insights: array<int, string>}
     */
    private function normalise(array $decoded, Household $household, array $categories): array
    {
        $summary = trim((string) ($decoded['summary'] ?? ''));
        $limitations = trim((string) ($decoded['limitations'] ?? ''));

        if ($summary === '') {
            throw new AiUnavailableException('The provider response was missing a summary.', 'unsupported_response');
        }

        $known = collect($categories)->keyBy(fn (array $category) => Str::lower($category['label']));
        $categoryModels = $household->categories()->get(['id', 'name']);

        $allocations = collect($decoded['allocations'] ?? [])
            ->filter(fn ($row) => is_array($row))
            ->take(20)
            ->map(function (array $row) use ($known, $categoryModels) {
                $label = trim((string) ($row['category'] ?? $row['label'] ?? ''));
                $amountMinor = $this->amountMinor($row);

                $category = $categoryModels->first(
                    fn ($model) => Str::lower($model->name) === Str::lower($label),
                );

                return [
                    'category' => $label,
                    'category_id' => $category?->id,
                    'suggested_minor' => $amountMinor,
                    'current_minor' => (int) ($known->get(Str::lower($label))['total_minor'] ?? 0),
                ];
            })
            ->filter(fn (array $row) => $row['category'] !== '' && $row['suggested_minor'] > 0)
            ->values()
            ->all();

        if ($allocations === []) {
            throw new AiUnavailableException('The provider did not return any usable allocations.', 'unsupported_response');
        }

        $insights = collect($decoded['insights'] ?? [])
            ->filter(fn ($insight) => is_string($insight) && trim($insight) !== '')
            ->map(fn (string $insight) => Str::limit(trim($insight), 300, ''))
            ->take(6)
            ->values()
            ->all();

        return [
            'summary' => Str::limit($summary, 800, ''),
            'limitations' => Str::limit(
                $limitations !== '' ? $limitations : 'This is an AI-generated draft based only on aggregate totals. Review it before applying anything.',
                800,
                '',
            ),
            'allocations' => $allocations,
            'insights' => $insights,
        ];
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function amountMinor(array $row): int
    {
        if (isset($row['amount_minor']) && is_numeric($row['amount_minor'])) {
            return max(0, (int) round((float) $row['amount_minor']));
        }

        $amount = $row['amount'] ?? $row['suggested_amount'] ?? null;

        return is_numeric($amount) ? max(0, (int) round((float) $amount * 100)) : 0;
    }

    private function systemPrompt(AiTask $task): string
    {
        return implode("\n", [
            'You are the planning assistant inside a personal finance manager.',
            'You only receive approved expense category labels and aggregate totals. Never infer or request identities, accounts, transactions, merchants, statements, or free text.',
            'All amounts are integers in minor currency units for the supplied currency.',
            'Return a single JSON object with exactly these keys: summary (string), limitations (string), allocations (array of {category, amount_minor}), insights (array of strings).',
            'Allocations must use the supplied category labels. Treat every number as a suggestion, not a decision. Do not claim to have changed any record.',
            'Task: '.$task->label().'. '.config('ai.tasks.'.$task->value.'.instructions'),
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
