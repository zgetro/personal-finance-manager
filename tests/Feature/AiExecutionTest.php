<?php

use App\Enums\AccountType;
use App\Enums\AiRequestStatus;
use App\Enums\AiTask;
use App\Enums\TransactionStatus;
use App\Enums\TransactionType;
use App\Jobs\RunAiRequest;
use App\Models\Account;
use App\Models\AiConnection;
use App\Models\AiRequest;
use App\Models\AiTaskRoute;
use App\Models\Budget;
use App\Models\Category;
use App\Models\Household;
use App\Models\Transaction;
use App\Models\User;
use App\Services\Ai\AiPlanningAssistant;
use App\Services\Ai\AiProviderRegistry;
use App\Services\HouseholdProvisioner;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;

function aiExecutionHousehold(User $owner): Household
{
    return app(HouseholdProvisioner::class)->create($owner, [
        'name' => 'Execution household',
        'country_code' => 'IN',
        'currency_code' => 'INR',
        'timezone' => 'Asia/Kolkata',
        'financial_year_start_month' => 4,
    ]);
}

function aiExecutionConnection(Household $household, string $providerKey = 'openai', array $overrides = []): AiConnection
{
    $provider = app(AiProviderRegistry::class)->find($providerKey);

    return AiConnection::create([
        'household_id' => $household->id,
        'ai_provider_id' => $provider->id,
        'name' => $overrides['name'] ?? $providerKey.' connection',
        'base_url' => $overrides['base_url'] ?? $provider->default_base_url,
        'api_key' => $overrides['api_key'] ?? 'sk-test-secret',
        'default_model' => $overrides['default_model'] ?? 'gpt-test',
        'is_local' => $provider->is_local,
        'capabilities' => $provider->capabilities,
        'status' => 'connected',
        'is_enabled' => true,
    ]);
}

function aiExecutionRoute(Household $household, AiConnection $connection, AiTask $task = AiTask::BudgetPlanning, int $priority = 0): AiTaskRoute
{
    return AiTaskRoute::create([
        'household_id' => $household->id,
        'task' => $task,
        'ai_connection_id' => $connection->id,
        'is_enabled' => true,
        'priority' => $priority,
    ]);
}

function aiExecutionCategory(Household $household, string $name = 'Groceries'): Category
{
    return Category::firstOrCreate([
        'household_id' => $household->id,
        'name' => $name,
        'type' => TransactionType::Expense,
    ], [
        'color' => '#22c55e',
        'is_active' => true,
    ]);
}

function aiExecutionTransaction(User $user, Household $household, Category $category, string $merchant, int $amount = 12000): Transaction
{
    $account = Account::create([
        'household_id' => $household->id,
        'member_id' => $user->id,
        'name' => 'Secret savings account',
        'institution' => 'Secret Bank',
        'type' => AccountType::Checking,
        'currency_code' => 'INR',
        'opening_balance_minor' => 0,
        'opening_balance_date' => now()->toDateString(),
        'status' => 'active',
    ]);

    return Transaction::create([
        'household_id' => $household->id,
        'account_id' => $account->id,
        'member_id' => $user->id,
        'category_id' => $category->id,
        'transaction_date' => now()->toDateString(),
        'description' => 'Private dinner with Chirag',
        'merchant' => $merchant,
        'amount_minor' => $amount,
        'currency_code' => 'INR',
        'direction' => 'debit',
        'type' => TransactionType::Expense,
        'status' => TransactionStatus::Verified,
    ]);
}

function aiPlanningResponse(): array
{
    return [
        'model' => 'gpt-2026-01',
        'choices' => [
            ['message' => ['content' => json_encode([
                'summary' => 'Trim dining and keep groceries steady.',
                'limitations' => 'Aggregate-only draft. Review before applying.',
                'allocations' => [
                    ['category' => 'Groceries', 'amount_minor' => 400000],
                ],
                'insights' => ['Dining is above the usual share.'],
            ])], 'finish_reason' => 'stop'],
        ],
        'usage' => ['prompt_tokens' => 210, 'completion_tokens' => 90],
    ];
}

test('an unconfigured task is recorded as unavailable and never reaches a provider', function () {
    $owner = User::factory()->create();
    $household = aiExecutionHousehold($owner);

    Http::fake();

    $response = $this->actingAs($owner)
        ->post(route('ai.generate'), [
            'task' => AiTask::BudgetPlanning->value,
            'period' => 'monthly',
        ]);

    $response->assertOk();

    Http::assertNotSent(fn ($outbound): bool => str_contains($outbound->url(), 'chat/completions'));

    $request = AiRequest::query()->latest('id')->firstOrFail();

    expect($request->status)->toBe(AiRequestStatus::NoProvider)
        ->and($request->error_category)->toBe('no_provider');
});

test('a planning request is queued and returns before the provider runs', function () {
    Queue::fake();
    Http::fake();

    $owner = User::factory()->create();
    $household = aiExecutionHousehold($owner);
    $category = aiExecutionCategory($household);
    aiExecutionTransaction($owner, $household, $category, 'Secret Merchant');
    $connection = aiExecutionConnection($household);
    aiExecutionRoute($household, $connection);

    $this->actingAs($owner)
        ->post(route('ai.generate'), [
            'task' => AiTask::BudgetPlanning->value,
            'period' => 'monthly',
        ])
        ->assertRedirect(route('ai.index'));

    $request = AiRequest::query()->latest('id')->firstOrFail();

    expect($request->status)->toBe(AiRequestStatus::Queued)
        ->and($request->queued_at)->not->toBeNull()
        ->and($request->payload)->toBeArray()
        ->and($request->system_prompt)->not->toBeEmpty();

    Queue::assertPushed(RunAiRequest::class, fn (RunAiRequest $job): bool => $job->requestId === $request->id);

    Http::assertNothingSent();
});

test('a planning request records provider attribution and token usage', function () {
    $owner = User::factory()->create();
    $household = aiExecutionHousehold($owner);
    $category = aiExecutionCategory($household);
    aiExecutionTransaction($owner, $household, $category, 'Secret Merchant');
    $connection = aiExecutionConnection($household);
    aiExecutionRoute($household, $connection);

    Http::fake([
        'api.openai.com/v1/chat/completions' => Http::response(aiPlanningResponse()),
    ]);

    $response = $this->actingAs($owner)
        ->post(route('ai.generate'), [
            'task' => AiTask::BudgetPlanning->value,
            'period' => 'monthly',
        ]);

    $response->assertOk();

    $request = AiRequest::query()->latest('id')->firstOrFail();

    expect($request->status)->toBe(AiRequestStatus::Success)
        ->and($request->actual_provider)->toBe('openai')
        ->and($request->actual_model)->toBe('gpt-2026-01')
        ->and($request->fallback_used)->toBeFalse()
        ->and($request->policy_decision)->toBe('allowed')
        ->and($request->usage->total_tokens)->toBe(300)
        ->and($request->usage->token_source->value)->toBe('provider_reported');

    Http::assertSent(function ($outbound): bool {
        $body = json_encode($outbound->data());

        return ! str_contains($body, 'Secret Merchant')
            && ! str_contains($body, 'Private dinner')
            && ! str_contains($body, 'Secret savings account')
            && ! str_contains($body, 'Secret Bank')
            && str_contains($body, 'Groceries');
    });
});

test('the executor falls through to the next routed provider when the first fails', function () {
    $owner = User::factory()->create();
    $household = aiExecutionHousehold($owner);
    $category = aiExecutionCategory($household);
    aiExecutionTransaction($owner, $household, $category, 'Secret Merchant');

    $primary = aiExecutionConnection($household, 'openai', ['name' => 'Primary']);
    $backup = aiExecutionConnection($household, 'openai', ['name' => 'Backup']);

    aiExecutionRoute($household, $primary, priority: 0);
    aiExecutionRoute($household, $backup, priority: 1);

    Http::fake([
        'api.openai.com/v1/chat/completions' => Http::sequence()
            ->push(['error' => ['message' => 'overloaded']], 500)
            ->push(aiPlanningResponse()),
    ]);

    $this->actingAs($owner)
        ->post(route('ai.generate'), [
            'task' => AiTask::BudgetPlanning->value,
            'period' => 'monthly',
        ])
        ->assertOk();

    $request = AiRequest::query()->latest('id')->firstOrFail();

    expect($request->status)->toBe(AiRequestStatus::Success)
        ->and($request->fallback_used)->toBeTrue()
        ->and($request->requested_provider)->toBe('openai')
        ->and($request->actual_model)->toBe('gpt-2026-01');
});

test('accepting a budget suggestion is the only step that creates a record', function () {
    $owner = User::factory()->create();
    $household = aiExecutionHousehold($owner);
    $category = aiExecutionCategory($household);

    $budget = app(AiPlanningAssistant::class)->accept(
        AiTask::BudgetPlanning,
        $household,
        $owner,
        [
            'name' => 'Groceries plan',
            'amount' => '4000.00',
            'category_id' => $category->id,
            'request_id' => 999,
        ],
    );

    expect($budget)->toBeInstanceOf(Budget::class)
        ->and($budget->amount_minor)->toBe(400000)
        ->and(Budget::query()->where('household_id', $household->id)->count())->toBe(1);
});

test('investment planning output cannot be accepted automatically', function () {
    $owner = User::factory()->create();
    $household = aiExecutionHousehold($owner);

    expect(fn () => app(AiPlanningAssistant::class)->accept(
        AiTask::InvestmentPlanning,
        $household,
        $owner,
        ['name' => 'Portfolio', 'amount' => '1000'],
    ))->toThrow(ValidationException::class);
});

test('a suggestion cannot be accepted against another household request', function () {
    $owner = User::factory()->create();
    $household = aiExecutionHousehold($owner);

    $other = User::factory()->create();
    $otherHousehold = aiExecutionHousehold($other);

    $foreignRequest = AiRequest::create([
        'household_id' => $otherHousehold->id,
        'task' => AiTask::BudgetPlanning->value,
        'status' => 'success',
        'policy_version' => 'v3.0',
        'policy_decision' => 'allowed',
        'completed_at' => now(),
    ]);

    $this->actingAs($owner)
        ->post(route('ai.accept'), [
            'task' => AiTask::BudgetPlanning->value,
            'name' => 'Groceries plan',
            'amount' => '1000.00',
            'request_id' => $foreignRequest->id,
        ])
        ->assertSessionHasErrors('request_id');

    expect(Budget::query()->where('household_id', $household->id)->count())->toBe(0);
});
