<?php

use App\Enums\AccountType;
use App\Enums\HouseholdRole;
use App\Models\Account;
use App\Models\ApiUsageLog;
use App\Models\Budget;
use App\Models\ExchangeRate;
use App\Models\Household;
use App\Models\HouseholdMember;
use App\Models\Plugin;
use App\Models\Transaction;
use App\Models\User;
use App\Plugins\PluginManager;
use App\Services\CurrencyExchange;
use App\Services\HouseholdProvisioner;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia;
use RuntimeException;

function currencyHousehold(User $owner, string $currency = 'INR'): Household
{
    return app(HouseholdProvisioner::class)->create($owner, [
        'name' => 'Currency household',
        'country_code' => 'IN',
        'currency_code' => $currency,
        'timezone' => 'Asia/Kolkata',
        'financial_year_start_month' => 4,
    ]);
}

function storeRate(string $from, string $to, float $rate): ExchangeRate
{
    return ExchangeRate::query()->create([
        'base_currency' => $from,
        'quote_currency' => $to,
        'rate' => $rate,
        'provider' => 'frankfurter.dev',
        'fetched_at' => now(),
    ]);
}

function enableCurrencyPlugin(): void
{
    app(PluginManager::class)->setEnabled(CurrencyExchange::PLUGIN_KEY, true);
}

function fakeFrankfurter(array $rates = []): void
{
    Http::fake([
        'api.frankfurter.dev/v1/latest*' => Http::response([
            'amount' => 1.0,
            'base' => 'USD',
            'date' => now()->toDateString(),
            'rates' => $rates === [] ? [
                'INR' => 92.98,
                'GBP' => 0.77227,
                'EUR' => 0.92584,
                'AED' => 3.6725,
                'SGD' => 1.2964,
                'AUD' => 1.5225,
                'CAD' => 1.4269,
            ] : $rates,
        ]),
    ]);
}

test('the same currency always converts one to one', function () {
    $exchange = app(CurrencyExchange::class);

    expect($exchange->rate('INR', 'INR'))->toBe(1.0)
        ->and($exchange->convert(12345, 'INR', 'INR'))->toBe(12345);
});

test('stored rates are ignored while the multi-currency plugin is disabled', function () {
    $exchange = app(CurrencyExchange::class);

    storeRate('USD', 'INR', 83.0);

    expect($exchange->isEnabled())->toBeFalse()
        ->and($exchange->rate('USD', 'INR'))->toBeNull()
        ->and($exchange->convert(10000, 'USD', 'INR'))->toBeNull();
});

test('enabled stored rates convert minor units', function () {
    enableCurrencyPlugin();

    $exchange = app(CurrencyExchange::class);

    storeRate('USD', 'INR', 83.0);

    expect($exchange->isEnabled())->toBeTrue()
        ->and($exchange->rate('USD', 'INR'))->toBe(83.0)
        ->and($exchange->convert(10000, 'USD', 'INR'))->toBe(830000);
});

test('refreshing rates stores the provider response and logs the call', function () {
    fakeFrankfurter();

    enableCurrencyPlugin();

    $rates = app(CurrencyExchange::class)->refresh('USD');

    expect($rates)->toHaveKey('INR')
        ->and((float) ExchangeRate::query()
            ->where('base_currency', 'USD')
            ->where('quote_currency', 'INR')
            ->value('rate'))->toBe(92.98)
        ->and(app(CurrencyExchange::class)->probe()['status'])->toBe('healthy');

    $log = ApiUsageLog::query()->latest('id')->firstOrFail();

    expect(ApiUsageLog::query()->count())->toBe(2)
        ->and($log->success)->toBeTrue()
        ->and($log->status_code)->toBe(200)
        ->and($log->endpoint)->toContain('api.frankfurter.dev')
        ->and($log->endpoint)->not->toContain('from=')
        ->and($log->api_key_fingerprint)->toBeNull();
});

test('the plugin is registered as first-party with a third-party dependency', function () {
    $plugin = Plugin::query()->where('key', CurrencyExchange::PLUGIN_KEY)->first();

    expect($plugin)->toBeNull();

    $manager = app(PluginManager::class);
    $plugins = $manager->all();

    expect($plugins)->toHaveCount(3)
        ->and($plugins->first()->key)->toBe('multi-currency')
        ->and($plugins->first()->is_enabled)->toBeFalse()
        ->and($plugins->first()->is_third_party)->toBeFalse();

    $dependency = $manager->dependency(CurrencyExchange::PLUGIN_KEY, CurrencyExchange::DEPENDENCY_KEY);

    expect($dependency->is_third_party)->toBeTrue()
        ->and($dependency->is_free)->toBeTrue()
        ->and($dependency->requires_api_key)->toBeFalse()
        ->and($dependency->provider)->toContain('frankfurter.dev');
});

test('the plugin gates which currencies a household can choose', function () {
    $owner = User::factory()->create();
    currencyHousehold($owner, 'INR');

    $this->actingAs($owner)
        ->get(route('accounts.index'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('currencies', ['INR'])
            ->where('baseCurrency', 'INR'),
        );

    enableCurrencyPlugin();

    $this->actingAs($owner)
        ->get(route('accounts.index'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('currencies', ['INR', 'USD', 'GBP', 'EUR', 'SGD', 'AUD', 'CAD']),
        );
});

test('a transaction in a foreign currency stores its base amount and rate', function () {
    fakeFrankfurter();

    enableCurrencyPlugin();

    $owner = User::factory()->create();
    $household = currencyHousehold($owner, 'INR');

    $account = Account::create([
        'household_id' => $household->id,
        'member_id' => $owner->id,
        'name' => 'US checking',
        'type' => AccountType::Checking,
        'currency_code' => 'USD',
        'opening_balance_minor' => 0,
        'opening_balance_date' => now()->toDateString(),
        'status' => 'active',
    ]);

    $this->actingAs($owner)
        ->post(route('transactions.store'), [
            'account_id' => $account->id,
            'type' => 'expense',
            'transaction_date' => now()->toDateString(),
            'description' => 'Foreign card spend',
            'amount' => '100',
            'direction' => 'debit',
        ])
        ->assertRedirect();

    $transaction = Transaction::query()->firstOrFail();

    expect($transaction->amount_minor)->toBe(10000)
        ->and($transaction->base_amount_minor)->toBe(929800)
        ->and((float) $transaction->exchange_rate)->toBe(92.98)
        ->and($transaction->currency_code)->toBe('USD');
});

test('a foreign currency budget measures base-currency spending in its own currency', function () {
    enableCurrencyPlugin();

    $owner = User::factory()->create();
    $household = currencyHousehold($owner, 'INR');

    $account = Account::create([
        'household_id' => $household->id,
        'member_id' => $owner->id,
        'name' => 'Main account',
        'type' => AccountType::Checking,
        'currency_code' => 'INR',
        'opening_balance_minor' => 0,
        'opening_balance_date' => now()->toDateString(),
        'status' => 'active',
    ]);

    storeRate('INR', 'USD', 1 / 83);

    Transaction::create([
        'household_id' => $household->id,
        'account_id' => $account->id,
        'member_id' => $owner->id,
        'transaction_date' => now()->toDateString(),
        'description' => 'Groceries',
        'amount_minor' => 415000,
        'base_amount_minor' => 415000,
        'currency_code' => 'INR',
        'direction' => 'debit',
        'type' => 'expense',
        'status' => 'verified',
    ]);

    $budget = Budget::create([
        'household_id' => $household->id,
        'name' => 'US groceries budget',
        'amount_minor' => 10000,
        'currency_code' => 'USD',
        'period' => 'monthly',
        'starts_on' => now()->startOfMonth()->toDateString(),
        'is_active' => true,
    ]);

    expect($budget->spentMinor())->toBe(5000)
        ->and($budget->resolvedCurrency())->toBe('USD');
});

test('reports convert foreign currency activity into the household base currency', function () {
    enableCurrencyPlugin();

    $owner = User::factory()->create();
    $household = currencyHousehold($owner, 'INR');

    $member = User::factory()->create(['name' => 'Abroad Earner']);
    HouseholdMember::create([
        'household_id' => $household->id,
        'user_id' => $member->id,
        'role' => HouseholdRole::Member,
        'currency_code' => 'USD',
        'can_view_all_finances' => true,
        'joined_at' => now(),
    ]);

    $account = Account::create([
        'household_id' => $household->id,
        'member_id' => $member->id,
        'name' => 'US checking',
        'type' => AccountType::Checking,
        'currency_code' => 'USD',
        'opening_balance_minor' => 10000,
        'opening_balance_date' => now()->toDateString(),
        'status' => 'active',
    ]);

    storeRate('USD', 'INR', 83.0);

    Transaction::create([
        'household_id' => $household->id,
        'account_id' => $account->id,
        'member_id' => $member->id,
        'transaction_date' => now()->toDateString(),
        'description' => 'Foreign salary',
        'amount_minor' => 10000,
        'base_amount_minor' => 830000,
        'exchange_rate' => 83.0,
        'currency_code' => 'USD',
        'direction' => 'credit',
        'type' => 'income',
        'status' => 'verified',
    ]);

    $this->actingAs($owner)
        ->get(route('reports.index'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('reports/index')
            ->has('currencyBreakdown.transactions', 1)
            ->where('currencyBreakdown.transactions.0.member', 'Abroad Earner')
            ->where('currencyBreakdown.transactions.0.currency_code', 'USD')
            ->where('currencyBreakdown.transactions.0.original_total_minor', 10000)
            ->where('currencyBreakdown.transactions.0.base_total_minor', 830000)
            ->where('currencyBreakdown.holdings.0.base_total_minor', 830000 + 830000)
            ->where('conversionMeta.base_currency', 'INR')
            ->where('conversionMeta.plugin_enabled', true),
        );
});

test('dependency api keys are encrypted and tracked by fingerprint in usage logs', function () {
    fakeFrankfurter();

    config(['plugins.currency_exchange.requires_api_key' => true]);

    $manager = app(PluginManager::class);
    $dependency = $manager->saveDependencyKey(
        CurrencyExchange::PLUGIN_KEY,
        CurrencyExchange::DEPENDENCY_KEY,
        'test-secret-key-9876',
    );

    expect($dependency->hasApiKey())->toBeTrue()
        ->and($dependency->maskedApiKey())->toBe('••••••••9876')
        ->and($dependency->apiKeyFingerprint())->toHaveLength(16);

    $raw = DB::table('plugin_dependencies')->where('id', $dependency->id)->value('api_key');

    expect($raw)->not->toContain('test-secret-key-9876');

    enableCurrencyPlugin();

    app(CurrencyExchange::class)->refresh('USD');

    Http::assertSent(fn ($request) => $request->hasHeader('Authorization', 'Bearer test-secret-key-9876'));

    $log = ApiUsageLog::query()->latest('id')->firstOrFail();

    expect($log->api_key_fingerprint)->toBe($dependency->refresh()->apiKeyFingerprint());

    $manager->clearDependencyKey(CurrencyExchange::PLUGIN_KEY, CurrencyExchange::DEPENDENCY_KEY);

    expect(fn () => app(CurrencyExchange::class)->refresh('USD'))
        ->toThrow(RuntimeException::class);

    expect($dependency->refresh()->hasApiKey())->toBeFalse();
});
