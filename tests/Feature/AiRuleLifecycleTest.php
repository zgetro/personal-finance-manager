<?php

use App\Enums\AccountType;
use App\Enums\AiTask;
use App\Enums\TransactionStatus;
use App\Enums\TransactionType;
use App\Models\Account;
use App\Models\AiConnection;
use App\Models\AiRuleCandidate;
use App\Models\AiTaskRoute;
use App\Models\Category;
use App\Models\Household;
use App\Models\Transaction;
use App\Models\User;
use App\Services\Ai\AiProviderRegistry;
use App\Services\HouseholdProvisioner;
use Illuminate\Support\Facades\Http;

function aiRuleLifecycleHousehold(User $owner): Household
{
    return app(HouseholdProvisioner::class)->create($owner, [
        'name' => 'Rule lifecycle household',
        'country_code' => 'IN',
        'currency_code' => 'INR',
        'timezone' => 'Asia/Kolkata',
        'financial_year_start_month' => 4,
    ]);
}

function aiRuleLifecycleTransaction(User $owner, Household $household): Transaction
{
    $category = Category::firstOrCreate([
        'household_id' => $household->id,
        'name' => 'Dining',
        'type' => TransactionType::Expense,
    ], ['color' => '#f97316', 'is_active' => true]);

    $account = Account::create([
        'household_id' => $household->id,
        'member_id' => $owner->id,
        'name' => 'Everyday account',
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
        'description' => 'Lunch',
        'merchant' => 'Cafe Mocha',
        'amount_minor' => 45000,
        'base_amount_minor' => 45000,
        'currency_code' => 'INR',
        'direction' => 'debit',
        'type' => TransactionType::Expense,
        'status' => TransactionStatus::Verified,
    ]);
}

test('a hosted provider is refused for rule generation until the policy allows it', function () {
    $owner = User::factory()->create();
    $household = aiRuleLifecycleHousehold($owner);
    $transaction = aiRuleLifecycleTransaction($owner, $household);

    $provider = app(AiProviderRegistry::class)->find('openai');
    $connection = AiConnection::create([
        'household_id' => $household->id,
        'ai_provider_id' => $provider->id,
        'name' => 'Hosted provider',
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
        'task' => AiTask::RuleGeneration,
        'ai_connection_id' => $connection->id,
        'is_enabled' => true,
        'priority' => 0,
    ]);

    Http::fake();

    $this->actingAs($owner)
        ->post(route('settings.ai.rules.generate'), [
            'transaction_id' => $transaction->id,
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect(AiRuleCandidate::query()->count())->toBe(0);

    Http::assertNotSent(fn ($outbound): bool => str_contains($outbound->url(), 'chat/completions'));
});
