<?php

use App\Enums\AccountType;
use App\Enums\AiTask;
use App\Enums\TransactionStatus;
use App\Enums\TransactionType;
use App\Models\Account;
use App\Models\AiConnection;
use App\Models\AiTaskRoute;
use App\Models\Category;
use App\Models\Goal;
use App\Models\Household;
use App\Models\Transaction;
use App\Models\User;
use App\Services\Ai\AiPlanningAssistant;
use App\Services\Ai\AiProviderRegistry;
use App\Services\HouseholdProvisioner;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

function aiAssistantHousehold(User $owner): Household
{
    return app(HouseholdProvisioner::class)->create($owner, [
        'name' => 'Assistant household',
        'country_code' => 'IN',
        'currency_code' => 'INR',
        'timezone' => 'Asia/Kolkata',
        'financial_year_start_month' => 4,
    ]);
}

function aiAssistantCategory(Household $household, string $name = 'Groceries'): Category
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

function aiAssistantTransaction(User $owner, Household $household, Category $category, string $merchant): Transaction
{
    $account = Account::create([
        'household_id' => $household->id,
        'member_id' => $owner->id,
        'name' => 'Secret Bank account',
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
        'member_id' => $owner->id,
        'category_id' => $category->id,
        'transaction_date' => now()->toDateString(),
        'description' => 'Private dinner with Chirag',
        'merchant' => $merchant,
        'amount_minor' => 12000,
        'base_amount_minor' => 12000,
        'currency_code' => 'INR',
        'direction' => 'debit',
        'type' => TransactionType::Expense,
        'status' => TransactionStatus::Verified,
    ]);
}

function aiAssistantConnection(Household $household): AiConnection
{
    $provider = app(AiProviderRegistry::class)->find('openai');

    $connection = AiConnection::create([
        'household_id' => $household->id,
        'ai_provider_id' => $provider->id,
        'name' => 'Planning provider',
        'base_url' => $provider->default_base_url,
        'api_key' => 'sk-test-secret',
        'default_model' => 'gpt-test',
        'is_local' => false,
        'capabilities' => $provider->capabilities,
        'status' => 'connected',
        'is_enabled' => true,
    ]);

    AiTaskRoute::create([
        'household_id' => $household->id,
        'task' => AiTask::BudgetPlanning,
        'ai_connection_id' => $connection->id,
        'is_enabled' => true,
        'priority' => 0,
    ]);

    return $connection;
}

function aiAssistantPlanningResponse(): array
{
    return [
        'model' => 'gpt-2026-01',
        'choices' => [
            ['message' => ['content' => json_encode([
                'summary' => 'Keep groceries steady and trim dining.',
                'limitations' => 'Aggregate-only draft.',
                'allocations' => [
                    ['category' => 'Groceries', 'amount_minor' => 400000],
                ],
                'insights' => ['Dining is above the usual share.'],
            ])], 'finish_reason' => 'stop'],
        ],
        'usage' => ['prompt_tokens' => 180, 'completion_tokens' => 70],
    ];
}

test('aggregates expose only category labels and totals', function () {
    $owner = User::factory()->create();
    $household = aiAssistantHousehold($owner);
    $category = aiAssistantCategory($household);
    aiAssistantTransaction($owner, $household, $category, 'Secret Merchant');

    $aggregates = app(AiPlanningAssistant::class)->aggregates(
        $household,
        CarbonImmutable::now()->startOfMonth(),
        CarbonImmutable::now()->endOfMonth(),
    );

    expect($aggregates)->toHaveKeys(['income_minor', 'expenses_minor', 'net_minor', 'categories'])
        ->and($aggregates['expenses_minor'])->toBe(12000)
        ->and($aggregates['categories'])->toBe([
            ['label' => 'Groceries', 'total_minor' => 12000],
        ]);

    expect(json_encode($aggregates))->not->toContain('Secret Merchant')
        ->not->toContain('Secret Bank')
        ->not->toContain('Chirag');
});

test('the assistant refuses non-planning tasks', function () {
    $owner = User::factory()->create();
    $household = aiAssistantHousehold($owner);

    expect(fn () => app(AiPlanningAssistant::class)->request(
        AiTask::TransactionCategorisation,
        $household,
        $owner,
    ))->toThrow(ValidationException::class);

    Http::assertNothingSent();
});

test('a planning request sends aggregate-only data and returns provider attribution', function () {
    $owner = User::factory()->create();
    $household = aiAssistantHousehold($owner);
    $category = aiAssistantCategory($household);
    aiAssistantTransaction($owner, $household, $category, 'Secret Merchant');
    aiAssistantConnection($household);

    Http::fake([
        'api.openai.com/*' => Http::response(aiAssistantPlanningResponse()),
    ]);

    $request = app(AiPlanningAssistant::class)->request(
        AiTask::BudgetPlanning,
        $household,
        $owner,
    );

    $request->refresh();
    $suggestion = $request->result;

    expect($request->status->value)->toBe('success')
        ->and($suggestion['summary'])->toBe('Keep groceries steady and trim dining.')
        ->and($suggestion['allocations'])->toHaveCount(1)
        ->and($suggestion['allocations'][0]['category_id'])->toBe($category->id)
        ->and($suggestion['meta']['request_id'])->not->toBeNull()
        ->and($suggestion['meta']['provider'])->toBe('OpenAI')
        ->and($suggestion['meta']['provider_local'])->toBeFalse()
        ->and($suggestion['meta']['model'])->toBe('gpt-2026-01');

    Http::assertSent(function ($outbound): bool {
        $body = json_encode($outbound->data());

        return str_contains($outbound->url(), 'chat/completions')
            && str_contains($body, 'Groceries')
            && ! str_contains($body, 'Secret Merchant')
            && ! str_contains($body, 'Secret Bank')
            && ! str_contains($body, 'Chirag');
    });
});

test('accepting a goal suggestion creates the goal only on explicit confirmation', function () {
    $owner = User::factory()->create();
    $household = aiAssistantHousehold($owner);

    expect(Goal::query()->count())->toBe(0);

    $goal = app(AiPlanningAssistant::class)->accept(
        AiTask::GoalPlanning,
        $household,
        $owner,
        [
            'name' => 'Emergency fund',
            'amount' => '250000.00',
            'target_date' => now()->addYear()->toDateString(),
        ],
    );

    expect($goal)->toBeInstanceOf(Goal::class)
        ->and($goal->target_amount_minor)->toBe(25000000)
        ->and(Goal::query()->where('household_id', $household->id)->count())->toBe(1);
});
