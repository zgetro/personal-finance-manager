<?php

use App\Enums\HouseholdRole;
use App\Models\Asset;
use App\Models\AssetValuation;
use App\Models\Household;
use App\Models\HouseholdMember;
use App\Models\User;
use App\Plugins\AssetsNetWorthPlugin;
use App\Plugins\PluginManager;
use App\Services\AssetPortfolio;
use App\Services\HouseholdProvisioner;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;

function assetsHousehold(User $owner): Household
{
    return app(HouseholdProvisioner::class)->create($owner, [
        'name' => 'Assets household',
        'country_code' => 'IN',
        'currency_code' => 'INR',
        'timezone' => 'Asia/Kolkata',
        'financial_year_start_month' => 4,
    ]);
}

function enableAssetsPlugin(): void
{
    $manager = app(PluginManager::class);
    $manager->record(app(AssetsNetWorthPlugin::class));
    $manager->setEnabled(AssetsNetWorthPlugin::KEY, true);
}

function assetPayload(array $overrides = []): array
{
    return array_merge([
        'name' => 'Indiranagar apartment',
        'category' => 'real_estate',
        'subtype' => 'apartment',
        'scope' => 'family',
        'status' => 'active',
        'currency_code' => 'INR',
        'purchase_price' => '8000000',
        'acquisition_costs' => '500000',
        'initial_value' => '9500000',
        'valuation_date' => now()->toDateString(),
        'valuation_method' => 'professional_appraisal',
        'valuation_source' => 'Registered valuer',
        'ownership_percentage' => '100',
    ], $overrides);
}

test('the plugin page lists assets and net worth as a disabled module by default', function () {
    $owner = User::factory()->create();
    assetsHousehold($owner);

    $this->actingAs($owner)
        ->get(route('settings.plugins.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('settings/plugins')
            ->has('plugins', 3)
            ->where('plugins.1.key', AssetsNetWorthPlugin::KEY)
            ->where('plugins.1.name', 'Assets & Net Worth')
            ->where('plugins.1.is_enabled', false),
        );
});

test('assets routes are hidden while the plugin is disabled', function () {
    $owner = User::factory()->create();
    assetsHousehold($owner);

    $this->actingAs($owner)->get('/assets')->assertNotFound();
    $this->actingAs($owner)->get('/assets/create')->assertNotFound();
});

test('enabling the plugin exposes the assets navigation flag and pages', function () {
    $owner = User::factory()->create();
    assetsHousehold($owner);
    enableAssetsPlugin();

    $this->actingAs($owner)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('pluginState.assets.enabled', true),
        );

    $this->actingAs($owner)
        ->get(route('assets.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('assets/index')
            ->where('summary.asset_count', 0),
        );

    $this->actingAs($owner)
        ->get(route('assets.all'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('assets/all'));

    $this->actingAs($owner)
        ->get(route('assets.create'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('assets/create'));
});

test('an administrator can add an asset with an approved valuation', function () {
    $owner = User::factory()->create();
    $household = assetsHousehold($owner);
    enableAssetsPlugin();

    $this->actingAs($owner)
        ->post(route('assets.store'), assetPayload())
        ->assertRedirect();

    $asset = Asset::query()->where('household_id', $household->id)->firstOrFail();

    expect($asset->name)->toBe('Indiranagar apartment')
        ->and($asset->purchase_price_minor)->toBe(800000000)
        ->and($asset->acquisition_costs_minor)->toBe(50000000)
        ->and($asset->currentValueMinor())->toBe(950000000)
        ->and($asset->ownerships()->count())->toBe(1);

    $summary = app(AssetPortfolio::class)->summary($household);

    expect($summary['asset_count'])->toBe(1)
        ->and($summary['value_minor'])->toBe(950000000)
        ->and($summary['cost_minor'])->toBe(850000000)
        ->and($summary['unvalued_count'])->toBe(0);
});

test('a member valuation stays pending and does not change net worth until approved', function () {
    $owner = User::factory()->create();
    $household = assetsHousehold($owner);
    enableAssetsPlugin();

    $this->actingAs($owner)->post(route('assets.store'), assetPayload());
    $asset = Asset::query()->where('household_id', $household->id)->firstOrFail();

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
        ->post(route('assets.valuations.store', $asset), [
            'value' => '12000000',
            'effective_date' => now()->toDateString(),
            'method' => 'manual_market_estimate',
        ])
        ->assertRedirect();

    $pending = AssetValuation::query()
        ->where('asset_id', $asset->id)
        ->where('status', AssetValuation::STATUS_PENDING)
        ->firstOrFail();

    expect($asset->fresh()->currentValueMinor())->toBe(950000000)
        ->and(app(AssetPortfolio::class)->summary($household)['value_minor'])->toBe(950000000);

    $this->actingAs($member)
        ->post(route('assets.valuations.approve', [$asset, $pending]))
        ->assertForbidden();

    $this->actingAs($owner)
        ->post(route('assets.valuations.approve', [$asset, $pending]))
        ->assertRedirect();

    expect($pending->fresh()->status)->toBe(AssetValuation::STATUS_APPROVED)
        ->and($asset->fresh()->currentValueMinor())->toBe(1200000000)
        ->and(app(AssetPortfolio::class)->summary($household)['value_minor'])->toBe(1200000000);
});

test('ownership shares cannot exceed one hundred percent', function () {
    $owner = User::factory()->create();
    assetsHousehold($owner);
    enableAssetsPlugin();

    $this->actingAs($owner)->post(route('assets.store'), assetPayload());
    $asset = Asset::query()->firstOrFail();

    $this->actingAs($owner)
        ->post(route('assets.ownerships.store', $asset), [
            'owner_type' => 'member',
            'user_id' => $owner->id,
            'percentage' => '25',
            'basis' => 'legal',
            'effective_from' => now()->toDateString(),
        ])
        ->assertSessionHasErrors('percentage');

    expect($asset->ownerships()->count())->toBe(1);
});

test('assets are isolated between households', function () {
    $owner = User::factory()->create();
    assetsHousehold($owner);
    enableAssetsPlugin();

    $this->actingAs($owner)->post(route('assets.store'), assetPayload());
    $asset = Asset::query()->firstOrFail();

    $other = User::factory()->create();
    assetsHousehold($other);

    $this->actingAs($other)
        ->get(route('assets.show', $asset))
        ->assertNotFound();
});

test('the plugin middleware is registered on the asset route group', function () {
    $route = collect(Route::getRoutes()->getRoutes())
        ->first(fn ($route) => $route->getName() === 'assets.index');

    expect($route)->not->toBeNull()
        ->and($route->gatherMiddleware())->toContain('plugin.enabled:assets-net-worth');
});
