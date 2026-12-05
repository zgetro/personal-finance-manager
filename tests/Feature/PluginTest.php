<?php

use App\Enums\HouseholdRole;
use App\Models\ApiUsageLog;
use App\Models\Household;
use App\Models\HouseholdMember;
use App\Models\Plugin;
use App\Models\PluginDependency;
use App\Models\User;
use App\Plugins\PluginManager;
use App\Services\CurrencyExchange;
use App\Services\HouseholdProvisioner;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;

function pluginHousehold(User $owner): Household
{
    return app(HouseholdProvisioner::class)->create($owner, [
        'name' => 'Plugin household',
        'country_code' => 'IN',
        'currency_code' => 'INR',
        'timezone' => 'Asia/Kolkata',
        'financial_year_start_month' => 4,
    ]);
}

function fakeExchangeProvider(): void
{
    Http::fake([
        'api.frankfurter.dev/v1/latest*' => Http::response([
            'amount' => 1.0,
            'base' => 'USD',
            'date' => now()->toDateString(),
            'rates' => [
                'INR' => 92.98,
                'GBP' => 0.77227,
                'EUR' => 0.92584,
                'AED' => 3.6725,
                'SGD' => 1.2964,
                'AUD' => 1.5225,
                'CAD' => 1.4269,
            ],
        ]),
    ]);
}

function currencyDependency(): PluginDependency
{
    return PluginDependency::query()
        ->where('plugin_key', CurrencyExchange::PLUGIN_KEY)
        ->where('key', CurrencyExchange::DEPENDENCY_KEY)
        ->firstOrFail();
}

test('the plugin page lists multi-currency support and its dependency', function () {
    $owner = User::factory()->create();
    pluginHousehold($owner);

    $this->actingAs($owner)
        ->get(route('settings.plugins.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('settings/plugins')
            ->has('plugins', 1)
            ->where('plugins.0.key', 'multi-currency')
            ->where('plugins.0.is_third_party', false)
            ->where('plugins.0.is_enabled', false)
            ->has('plugins.0.dependencies', 1)
            ->where('plugins.0.dependencies.0.is_third_party', true)
            ->where('plugins.0.dependencies.0.is_free', true)
            ->where('plugins.0.dependencies.0.requires_api_key', false)
            ->where('plugins.0.dependencies.0.provider', 'frankfurter.dev (ECB reference rates)')
            ->where('plugins.0.usage.calls_24h', 0)
            ->where('canManage', true),
        );
});

test('an admin can enable the plugin and see the live dependency status', function () {
    fakeExchangeProvider();

    $owner = User::factory()->create();
    pluginHousehold($owner);

    $this->actingAs($owner)
        ->patch(route('settings.plugins.toggle', CurrencyExchange::PLUGIN_KEY), [
            'enabled' => true,
        ])
        ->assertRedirect();

    $plugin = Plugin::query()->where('key', CurrencyExchange::PLUGIN_KEY)->firstOrFail();
    $dependency = currencyDependency();

    expect($plugin->is_enabled)->toBeTrue()
        ->and($plugin->status)->toBe('healthy')
        ->and($plugin->last_checked_at)->not->toBeNull()
        ->and($dependency->status)->toBe('healthy')
        ->and($dependency->last_checked_at)->not->toBeNull()
        ->and(ApiUsageLog::query()->count())->toBe(1)
        ->and(ApiUsageLog::query()->firstOrFail()->success)->toBeTrue();
});

test('the plugin page exposes the api usage log', function () {
    fakeExchangeProvider();

    $owner = User::factory()->create();
    pluginHousehold($owner);

    $this->actingAs($owner)
        ->patch(route('settings.plugins.toggle', CurrencyExchange::PLUGIN_KEY), [
            'enabled' => true,
        ])
        ->assertRedirect();

    $this->actingAs($owner)
        ->get(route('settings.plugins.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('plugins.0.usage.calls_24h', 1)
            ->where('plugins.0.usage.failures_24h', 0)
            ->has('plugins.0.usage.recent', 1)
            ->where('plugins.0.usage.recent.0.success', true)
            ->where('plugins.0.usage.recent.0.status_code', 200),
        );
});

test('re-enabling the plugin resets the dependency status for the next check', function () {
    fakeExchangeProvider();

    $owner = User::factory()->create();
    pluginHousehold($owner);

    $manager = app(PluginManager::class);

    $this->actingAs($owner)
        ->patch(route('settings.plugins.toggle', CurrencyExchange::PLUGIN_KEY), ['enabled' => true])
        ->assertRedirect();

    expect(currencyDependency()->status)->toBe('healthy');

    $manager->setEnabled(CurrencyExchange::PLUGIN_KEY, false);

    expect(currencyDependency()->status)->toBe('disabled');

    $manager->setEnabled(CurrencyExchange::PLUGIN_KEY, true);

    expect(currencyDependency()->status)->toBe('unknown');

    $plugin = $manager->check(CurrencyExchange::PLUGIN_KEY);

    expect($plugin->status)->toBe('healthy')
        ->and(currencyDependency()->status)->toBe('healthy');
});

test('an admin can run a status check for an enabled plugin', function () {
    fakeExchangeProvider();

    $owner = User::factory()->create();
    pluginHousehold($owner);

    $this->actingAs($owner)
        ->patch(route('settings.plugins.toggle', CurrencyExchange::PLUGIN_KEY), ['enabled' => true])
        ->assertRedirect();

    $this->actingAs($owner)
        ->post(route('settings.plugins.check', CurrencyExchange::PLUGIN_KEY))
        ->assertRedirect();

    expect(ApiUsageLog::query()->count())->toBe(2)
        ->and(Plugin::query()->where('key', CurrencyExchange::PLUGIN_KEY)->value('status'))->toBe('healthy');
});

test('checking a disabled plugin does not call the provider', function () {
    Http::fake();

    $owner = User::factory()->create();
    pluginHousehold($owner);

    $this->actingAs($owner)
        ->post(route('settings.plugins.check', CurrencyExchange::PLUGIN_KEY))
        ->assertRedirect();

    $plugin = Plugin::query()->where('key', CurrencyExchange::PLUGIN_KEY)->firstOrFail();

    expect($plugin->status)->toBe('disabled')
        ->and($plugin->status_message)->toContain('Enable the plugin');

    Http::assertNothingSent();
});

test('an admin can store and remove an encrypted dependency api key', function () {
    $owner = User::factory()->create();
    pluginHousehold($owner);

    $this->actingAs($owner)
        ->put(route('settings.plugins.dependencies.key.store', [
            'key' => CurrencyExchange::PLUGIN_KEY,
            'dependency' => CurrencyExchange::DEPENDENCY_KEY,
        ]), ['api_key' => 'provider-key-4321'])
        ->assertRedirect();

    $dependency = currencyDependency();

    expect($dependency->hasApiKey())->toBeTrue()
        ->and($dependency->maskedApiKey())->toBe('••••••••4321')
        ->and($dependency->apiKeyFingerprint())->toHaveLength(16);

    $this->actingAs($owner)
        ->delete(route('settings.plugins.dependencies.key.destroy', [
            'key' => CurrencyExchange::PLUGIN_KEY,
            'dependency' => CurrencyExchange::DEPENDENCY_KEY,
        ]))
        ->assertRedirect();

    expect(currencyDependency()->hasApiKey())->toBeFalse();
});

test('an enabled dependency that requires a missing key reports degraded', function () {
    Http::fake();
    config(['plugins.currency_exchange.requires_api_key' => true]);

    $owner = User::factory()->create();
    pluginHousehold($owner);

    $this->actingAs($owner)
        ->patch(route('settings.plugins.toggle', CurrencyExchange::PLUGIN_KEY), ['enabled' => true])
        ->assertRedirect();

    $plugin = Plugin::query()->where('key', CurrencyExchange::PLUGIN_KEY)->firstOrFail();

    expect($plugin->status)->toBe('degraded')
        ->and($plugin->status_message)->toContain('API key')
        ->and(currencyDependency()->requires_api_key)->toBeTrue()
        ->and(currencyDependency()->status)->toBe('degraded');

    Http::assertNothingSent();
});

test('a regular member cannot toggle, check or change plugin keys', function () {
    Http::fake();

    $owner = User::factory()->create();
    $household = pluginHousehold($owner);

    $member = User::factory()->create();
    HouseholdMember::create([
        'household_id' => $household->id,
        'user_id' => $member->id,
        'role' => HouseholdRole::Member,
        'currency_code' => 'INR',
        'can_view_all_finances' => false,
        'joined_at' => now(),
    ]);

    $this->actingAs($member)
        ->patch(route('settings.plugins.toggle', CurrencyExchange::PLUGIN_KEY), ['enabled' => true])
        ->assertForbidden();

    $this->actingAs($member)
        ->post(route('settings.plugins.check', CurrencyExchange::PLUGIN_KEY))
        ->assertForbidden();

    $this->actingAs($member)
        ->put(route('settings.plugins.dependencies.key.store', [
            'key' => CurrencyExchange::PLUGIN_KEY,
            'dependency' => CurrencyExchange::DEPENDENCY_KEY,
        ]), ['api_key' => 'nope'])
        ->assertForbidden();

    $this->actingAs($member)
        ->delete(route('settings.plugins.dependencies.key.destroy', [
            'key' => CurrencyExchange::PLUGIN_KEY,
            'dependency' => CurrencyExchange::DEPENDENCY_KEY,
        ]))
        ->assertForbidden();
});
