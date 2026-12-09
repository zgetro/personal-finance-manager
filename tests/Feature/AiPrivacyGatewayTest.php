<?php

use App\Enums\AccountType;
use App\Enums\AiTask;
use App\Enums\TransactionStatus;
use App\Enums\TransactionType;
use App\Models\Account;
use App\Models\AiConnection;
use App\Models\AiTaskPolicy;
use App\Models\Category;
use App\Models\Household;
use App\Models\Transaction;
use App\Models\User;
use App\Services\Ai\AiPlanningAssistant;
use App\Services\Ai\AiPrivacyGateway;
use App\Services\Ai\AiProviderRegistry;
use App\Services\Ai\Exceptions\AiPolicyViolationException;
use App\Services\HouseholdProvisioner;

function aiPrivacyHousehold(User $owner): Household
{
    return app(HouseholdProvisioner::class)->create($owner, [
        'name' => 'Privacy household',
        'country_code' => 'IN',
        'currency_code' => 'INR',
        'timezone' => 'Asia/Kolkata',
        'financial_year_start_month' => 4,
    ]);
}

function aiPrivacyExpense(User $owner, Household $household, Category $category, string $merchant, string $description, int $amount = 12345): void
{
    $account = Account::create([
        'household_id' => $household->id,
        'member_id' => $owner->id,
        'name' => 'Private savings account',
        'institution' => 'Secret Bank',
        'type' => AccountType::Checking,
        'currency_code' => 'INR',
        'opening_balance_minor' => 0,
        'opening_balance_date' => now()->toDateString(),
        'status' => 'active',
    ]);

    Transaction::create([
        'household_id' => $household->id,
        'account_id' => $account->id,
        'member_id' => $owner->id,
        'category_id' => $category->id,
        'transaction_date' => now()->toDateString(),
        'description' => $description,
        'merchant' => $merchant,
        'amount_minor' => $amount,
        'base_amount_minor' => $amount,
        'currency_code' => 'INR',
        'direction' => 'debit',
        'type' => TransactionType::Expense,
        'status' => TransactionStatus::Verified,
    ]);
}

test('planning payloads contain only category labels and aggregate totals', function () {
    $user = User::factory()->create(['name' => 'Chirag Private']);
    $household = aiPrivacyHousehold($user);

    $category = Category::firstOrCreate([
        'household_id' => $household->id,
        'name' => 'Groceries',
        'type' => TransactionType::Expense,
    ], [
        'color' => '#22c55e',
        'is_active' => true,
    ]);

    aiPrivacyExpense($user, $household, $category, 'Secret Merchant', 'Private dinner with Chirag');

    $aggregates = app(AiPlanningAssistant::class)->aggregates(
        $household,
        now()->startOfMonth()->toImmutable(),
        now()->endOfMonth()->toImmutable(),
    );

    $payload = app(AiPrivacyGateway::class)->buildPlanningPayload(
        AiTask::BudgetPlanning,
        $household,
        'this month',
        'INR',
        $aggregates['categories'],
        $aggregates,
    );

    expect(array_keys($payload))->toBe([
        'task', 'period', 'currency', 'expense_categories', 'totals', 'instructions',
    ])
        ->and($payload['expense_categories'][0]['label'])->toBe('Groceries')
        ->and($payload['expense_categories'][0]['total_minor'])->toBe(12345)
        ->and($payload['totals']['expenses_minor'])->toBe(12345);

    $json = json_encode($payload, JSON_THROW_ON_ERROR);

    expect($json)
        ->not->toContain('Secret Merchant')
        ->not->toContain('Private dinner')
        ->not->toContain('Private savings account')
        ->not->toContain('Secret Bank')
        ->not->toContain('Chirag Private');
});

test('prohibited keys cannot enter an outbound payload', function () {
    $user = User::factory()->create();
    $household = aiPrivacyHousehold($user);
    $gateway = app(AiPrivacyGateway::class);

    expect(fn () => $gateway->assertSafePayload([
        'task' => 'budget_planning',
        'period' => 'this month',
        'currency' => 'INR',
        'expense_categories' => [],
        'totals' => ['income_minor' => 0, 'expenses_minor' => 0, 'net_minor' => 0],
        'instructions' => 'plan',
        'email' => 'someone@example.com',
    ], AiTask::BudgetPlanning))->toThrow(AiPolicyViolationException::class);

    expect(fn () => $gateway->assertSafePayload([
        'task' => 'budget_planning',
        'period' => 'this month',
        'currency' => 'INR',
        'expense_categories' => [],
        'totals' => ['income_minor' => 0, 'expenses_minor' => 0, 'net_minor' => 0],
        'instructions' => 'plan',
        'transactions' => [['id' => 1, 'merchant' => 'x']],
    ], AiTask::BudgetPlanning))->toThrow(AiPolicyViolationException::class);
});

test('identity values hidden inside category labels are rejected', function () {
    $user = User::factory()->create();
    $household = aiPrivacyHousehold($user);

    expect(fn () => app(AiPrivacyGateway::class)->buildPlanningPayload(
        AiTask::BudgetPlanning,
        $household,
        'this month',
        'INR',
        [['label' => 'chirag@example.com', 'total_minor' => 100]],
        ['income_minor' => 0, 'expenses_minor' => 100, 'net_minor' => -100],
    ))->toThrow(AiPolicyViolationException::class);
});

test('hosted providers are blocked from transaction payloads by default', function () {
    $user = User::factory()->create();
    $household = aiPrivacyHousehold($user);
    $category = $household->categories()->where('type', 'expense')->first();

    $connection = AiConnection::create([
        'household_id' => $household->id,
        'ai_provider_id' => app(AiProviderRegistry::class)->find('openai')->id,
        'name' => 'Hosted',
        'base_url' => 'https://api.openai.com/v1',
        'api_key' => 'sk-test',
        'default_model' => 'gpt-test',
        'is_local' => false,
        'status' => 'not_tested',
        'is_enabled' => true,
    ]);

    $transaction = Transaction::create([
        'household_id' => $household->id,
        'account_id' => Account::create([
            'household_id' => $household->id,
            'member_id' => $user->id,
            'name' => 'Account',
            'type' => AccountType::Checking,
            'currency_code' => 'INR',
            'opening_balance_minor' => 0,
            'opening_balance_date' => now()->toDateString(),
            'status' => 'active',
        ])->id,
        'member_id' => $user->id,
        'category_id' => $category?->id,
        'transaction_date' => now()->toDateString(),
        'description' => 'Private purchase',
        'merchant' => 'Secret Merchant',
        'amount_minor' => 5000,
        'currency_code' => 'INR',
        'direction' => 'debit',
        'type' => TransactionType::Expense,
        'status' => TransactionStatus::Verified,
    ]);

    expect(fn () => app(AiPrivacyGateway::class)->buildTransactionPayload(
        AiTask::TransactionCategorisation,
        $household,
        $transaction,
        $connection,
        [['id' => 1, 'label' => 'Groceries']],
    ))->toThrow(AiPolicyViolationException::class);
});

test('local transaction payloads only include merchant detail when explicitly enabled', function () {
    $user = User::factory()->create();
    $household = aiPrivacyHousehold($user);
    $category = $household->categories()->where('type', 'expense')->first();

    $connection = AiConnection::create([
        'household_id' => $household->id,
        'ai_provider_id' => app(AiProviderRegistry::class)->find('ollama')->id,
        'name' => 'Local',
        'base_url' => 'http://localhost:11434',
        'default_model' => 'llama-test',
        'is_local' => true,
        'status' => 'not_tested',
        'is_enabled' => true,
    ]);

    $transaction = Transaction::create([
        'household_id' => $household->id,
        'account_id' => Account::create([
            'household_id' => $household->id,
            'member_id' => $user->id,
            'name' => 'Account',
            'type' => AccountType::Checking,
            'currency_code' => 'INR',
            'opening_balance_minor' => 0,
            'opening_balance_date' => now()->toDateString(),
            'status' => 'active',
        ])->id,
        'member_id' => $user->id,
        'category_id' => $category?->id,
        'transaction_date' => now()->toDateString(),
        'description' => 'Private purchase',
        'merchant' => 'Cafe Mocha 123',
        'amount_minor' => 5000,
        'currency_code' => 'INR',
        'direction' => 'debit',
        'type' => TransactionType::Expense,
        'status' => TransactionStatus::Verified,
    ]);

    $gateway = app(AiPrivacyGateway::class);

    $safe = $gateway->buildTransactionPayload(
        AiTask::TransactionCategorisation,
        $household,
        $transaction,
        $connection,
        [['id' => 1, 'label' => 'Groceries']],
    );

    expect($safe)->not->toHaveKey('merchant_pattern')
        ->and(json_encode($safe))->not->toContain('Private purchase');

    AiTaskPolicy::create([
        'household_id' => $household->id,
        'task' => AiTask::TransactionCategorisation->value,
        'policy_version' => config('ai.policy_version'),
        'data_class' => 'transaction',
        'allow_hosted' => false,
        'allow_transaction_detail' => true,
        'allowed_fields' => config('ai.tasks.transaction_categorisation.allowed_fields'),
        'is_enabled' => true,
    ]);

    $detailed = $gateway->buildTransactionPayload(
        AiTask::TransactionCategorisation,
        $household,
        $transaction,
        $connection,
        [['id' => 1, 'label' => 'Groceries']],
    );

    expect($detailed['merchant_pattern'])->toBe('cafe mocha')
        ->and(json_encode($detailed))->not->toContain('Private purchase');
});
