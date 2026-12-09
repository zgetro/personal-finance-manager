<?php

use App\Enums\AccountType;
use App\Enums\AiRuleDecision;
use App\Enums\AiRuleStatus;
use App\Enums\AiTask;
use App\Enums\HouseholdRole;
use App\Enums\TransactionStatus;
use App\Enums\TransactionType;
use App\Models\Account;
use App\Models\AiConnection;
use App\Models\AiRule;
use App\Models\AiRuleCandidate;
use App\Models\AiTaskRoute;
use App\Models\Category;
use App\Models\Household;
use App\Models\HouseholdMember;
use App\Models\Transaction;
use App\Models\User;
use App\Services\Ai\AiProviderRegistry;
use App\Services\Ai\AiRuleService;
use App\Services\HouseholdProvisioner;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

function aiRulesHousehold(User $owner): Household
{
    return app(HouseholdProvisioner::class)->create($owner, [
        'name' => 'Rules household',
        'country_code' => 'IN',
        'currency_code' => 'INR',
        'timezone' => 'Asia/Kolkata',
        'financial_year_start_month' => 4,
    ]);
}

function aiRulesTransaction(User $owner, Household $household, Category $category, string $merchant): Transaction
{
    $account = Account::create([
        'household_id' => $household->id,
        'member_id' => $owner->id,
        'name' => 'Account',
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
        'description' => 'Transaction at '.$merchant,
        'merchant' => $merchant,
        'amount_minor' => 45000,
        'currency_code' => 'INR',
        'direction' => 'debit',
        'type' => TransactionType::Expense,
        'status' => TransactionStatus::Verified,
    ]);
}

function aiRulesCandidate(Household $household, User $owner, Category $category, string $title = 'Cafe categorisation'): AiRuleCandidate
{
    return app(AiRuleService::class)->propose($household, $owner, [
        'task' => AiTask::RuleGeneration->value,
        'rule_type' => 'categorisation',
        'title' => $title,
        'condition' => ['field' => 'merchant', 'operator' => 'contains', 'value' => 'cafe'],
        'action' => ['category_id' => $category->id],
        'rationale' => 'Cafe purchases belong to dining.',
        'confidence' => 82,
    ]);
}

test('a candidate cannot be published before approval and a passing dry-run', function () {
    $owner = User::factory()->create();
    $household = aiRulesHousehold($owner);
    $category = Category::firstOrCreate([
        'household_id' => $household->id,
        'name' => 'Dining',
        'type' => TransactionType::Expense,
    ], ['color' => '#f97316', 'is_active' => true]);

    $candidate = aiRulesCandidate($household, $owner, $category);

    expect(fn () => app(AiRuleService::class)->publish($candidate, $owner))
        ->toThrow(ValidationException::class);

    app(AiRuleService::class)->review($candidate, $owner, AiRuleDecision::Approved, null, null);

    expect(fn () => app(AiRuleService::class)->publish($candidate, $owner))
        ->toThrow(ValidationException::class);

    expect(AiRule::query()->count())->toBe(0);
});

test('a person can approve, dry-run and publish a rule through the UI endpoints', function () {
    $owner = User::factory()->create();
    $household = aiRulesHousehold($owner);
    $category = Category::firstOrCreate([
        'household_id' => $household->id,
        'name' => 'Dining',
        'type' => TransactionType::Expense,
    ], ['color' => '#f97316', 'is_active' => true]);

    aiRulesTransaction($owner, $household, $category, 'Cafe Mocha');
    $candidate = aiRulesCandidate($household, $owner, $category);

    $this->actingAs($owner)
        ->post(route('settings.ai.rules.review', $candidate), [
            'decision' => 'approved',
            'notes' => 'Matches policy.',
        ])
        ->assertRedirect();

    expect($candidate->refresh()->status)->toBe(AiRuleStatus::Approved);

    $this->actingAs($owner)
        ->post(route('settings.ai.rules.dry-run', $candidate))
        ->assertRedirect();

    $candidate->refresh();

    expect($candidate->status)->toBe(AiRuleStatus::DryRunPassed)
        ->and($candidate->latestTestRun()?->matched_count)->toBe(1)
        ->and($candidate->hasPassingTest())->toBeTrue();

    $this->actingAs($owner)
        ->post(route('settings.ai.rules.publish', $candidate))
        ->assertRedirect();

    $candidate->refresh();

    $rule = AiRule::query()->firstOrFail();

    expect($candidate->status)->toBe(AiRuleStatus::Published)
        ->and($rule->status)->toBe(AiRuleStatus::Published)
        ->and($rule->version)->toBe(1)
        ->and($rule->published_by)->toBe($owner->id)
        ->and(strlen($rule->content_hash))->toBe(64);
});

test('rejecting a candidate requires a reason and records an append-only review', function () {
    $owner = User::factory()->create();
    $household = aiRulesHousehold($owner);
    $category = $household->categories()->where('type', 'expense')->firstOrFail();
    $candidate = aiRulesCandidate($household, $owner, $category);

    $this->actingAs($owner)
        ->post(route('settings.ai.rules.review', $candidate), [
            'decision' => 'rejected',
        ])
        ->assertSessionHasErrors('reason');

    expect($candidate->refresh()->status)->toBe(AiRuleStatus::Candidate);

    $this->actingAs($owner)
        ->post(route('settings.ai.rules.review', $candidate), [
            'decision' => 'rejected',
            'reason' => 'Condition is too broad.',
        ])
        ->assertRedirect();

    $candidate->refresh();

    expect($candidate->status)->toBe(AiRuleStatus::Rejected)
        ->and($candidate->reviews()->count())->toBe(1)
        ->and($candidate->reviews()->first()->reason)->toBe('Condition is too broad.');
});

test('publishing a newer version supersedes the previous rule and allows rollback', function () {
    $owner = User::factory()->create();
    $household = aiRulesHousehold($owner);
    $category = Category::firstOrCreate([
        'household_id' => $household->id,
        'name' => 'Dining',
        'type' => TransactionType::Expense,
    ], ['color' => '#f97316', 'is_active' => true]);

    aiRulesTransaction($owner, $household, $category, 'Cafe Mocha');

    $service = app(AiRuleService::class);

    $first = aiRulesCandidate($household, $owner, $category, 'Cafe categorisation');
    $service->review($first, $owner, AiRuleDecision::Approved, null, null);
    $service->dryRun($first, $owner);
    $versionOne = $service->publish($first, $owner);

    $second = aiRulesCandidate($household, $owner, $category, 'Cafe categorisation');
    $service->review($second, $owner, AiRuleDecision::Approved, null, null);
    $service->dryRun($second, $owner);
    $versionTwo = $service->publish($second, $owner);

    expect($versionTwo->version)->toBe(2)
        ->and($versionTwo->previous_rule_id)->toBe($versionOne->id)
        ->and($versionOne->refresh()->status)->toBe(AiRuleStatus::Superseded);

    $restored = $service->rollback($versionTwo, $owner);

    expect($restored->version)->toBe(3)
        ->and($restored->status)->toBe(AiRuleStatus::Published)
        ->and($restored->previous_rule_id)->toBe($versionOne->id)
        ->and($versionTwo->refresh()->status)->toBe(AiRuleStatus::Superseded);
});

test('a routed local provider can propose a rule candidate for a transaction', function () {
    $owner = User::factory()->create();
    $household = aiRulesHousehold($owner);
    $category = Category::firstOrCreate([
        'household_id' => $household->id,
        'name' => 'Dining',
        'type' => TransactionType::Expense,
    ], ['color' => '#f97316', 'is_active' => true]);
    $transaction = aiRulesTransaction($owner, $household, $category, 'Cafe Mocha');

    $provider = app(AiProviderRegistry::class)->find('ollama');
    $connection = AiConnection::create([
        'household_id' => $household->id,
        'ai_provider_id' => $provider->id,
        'name' => 'Local',
        'base_url' => 'http://localhost:11434',
        'default_model' => 'llama-test',
        'is_local' => true,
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

    Http::fake([
        'localhost:11434/api/chat' => Http::response([
            'model' => 'llama-2026',
            'message' => ['content' => json_encode([
                'title' => 'Cafe purchases are dining',
                'condition' => ['field' => 'merchant', 'operator' => 'contains', 'value' => 'cafe'],
                'action' => ['category' => 'Dining'],
                'rationale' => 'Cafe Mocha is clearly a dining expense.',
                'confidence' => 90,
            ])],
            'prompt_eval_count' => 55,
            'eval_count' => 40,
        ]),
    ]);

    $this->actingAs($owner)
        ->post(route('settings.ai.rules.generate'), [
            'transaction_id' => $transaction->id,
        ])
        ->assertRedirect();

    $candidate = AiRuleCandidate::query()->firstOrFail();

    expect($candidate->title)->toBe('Cafe purchases are dining')
        ->and($candidate->status)->toBe(AiRuleStatus::Candidate)
        ->and($candidate->action['category_id'])->toBe($category->id)
        ->and($candidate->ai_request_id)->not->toBeNull();

    Http::assertSent(function ($outbound): bool {
        $body = json_encode($outbound->data());

        return str_contains($outbound->url(), 'api/chat')
            && ! str_contains($body, 'Private dinner')
            && ! str_contains($body, 'Account')
            && ! str_contains($body, 'cafe');
    });
});

test('rule generation is unavailable when no local provider is routed', function () {
    $owner = User::factory()->create();
    $household = aiRulesHousehold($owner);
    $category = $household->categories()->where('type', 'expense')->firstOrFail();
    $transaction = aiRulesTransaction($owner, $household, $category, 'Cafe Mocha');

    $this->actingAs($owner)
        ->post(route('settings.ai.rules.generate'), [
            'transaction_id' => $transaction->id,
        ])
        ->assertRedirect();

    expect(AiRuleCandidate::query()->count())->toBe(0);
});

test('members without review permission cannot view or decide on AI rules', function () {
    $owner = User::factory()->create();
    $household = aiRulesHousehold($owner);
    $category = $household->categories()->where('type', 'expense')->firstOrFail();
    $candidate = aiRulesCandidate($household, $owner, $category);

    $member = User::factory()->create();
    HouseholdMember::create([
        'household_id' => $household->id,
        'user_id' => $member->id,
        'role' => HouseholdRole::Member,
        'can_view_all_finances' => false,
        'joined_at' => now(),
    ]);

    $this->actingAs($member)
        ->get(route('settings.ai.rules.index'))
        ->assertForbidden();

    $this->actingAs($member)
        ->post(route('settings.ai.rules.review', $candidate), [
            'decision' => 'approved',
        ])
        ->assertForbidden();
});
