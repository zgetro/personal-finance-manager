<?php

use App\Models\Asset;
use App\Models\AssetValuation;
use App\Models\Plugin;
use App\Models\Transaction;
use App\Models\User;
use App\Plugins\AssetsNetWorthPlugin;
use App\Services\AssetPortfolio;
use Database\Seeders\FakeFamilySeeder;

test('family:seed creates a complete multi-generation household by default', function () {
    $this->artisan('family:seed', ['--fresh' => true])
        ->assertSuccessful();

    $owner = User::query()->where('email', FakeFamilySeeder::OWNER_EMAIL)->firstOrFail();
    $household = $owner->household();

    expect($household)->not->toBeNull()
        ->and($owner->email_verified_at)->not->toBeNull()
        ->and($household->name)->toEndWith('Family')
        ->and($household->members()->count())->toBe(7)
        ->and($household->accounts()->count())->toBe(13)
        ->and($household->transactions()->count())->toBeGreaterThan(250)
        ->and($household->budgets()->count())->toBe(8)
        ->and($household->goals()->count())->toBe(5)
        ->and($household->investmentAssets()->count())->toBe(5)
        ->and($household->assets()->count())->toBe(6);

    expect($household->assets()->where('category', 'real_estate')->count())->toBe(2)
        ->and($household->assets()->where('category', 'vehicles')->count())->toBe(2)
        ->and($household->accounts()->where('currency_code', 'CAD')->exists())->toBeTrue();

    $house = Asset::query()->where('name', '4BHK Independent House')->firstOrFail();

    expect($house->currentValuation()->value('value_minor'))->toBe(14500000_00)
        ->and($house->valuations()->where('status', AssetValuation::STATUS_PENDING)->count())->toBe(1);

    expect(AssetValuation::query()->where('status', AssetValuation::STATUS_APPROVED)->count())->toBeGreaterThanOrEqual(7)
        ->and(Plugin::query()->where('key', AssetsNetWorthPlugin::KEY)->value('is_enabled'))->toBeTruthy();
});

test('family:seed creates the poor net worth scenario', function () {
    $this->artisan('family:seed', ['--fresh' => true, '--scenario' => 'poor'])
        ->assertSuccessful();

    $owner = User::query()->where('email', 'patriarch@fakefamily.test')->firstOrFail();
    $household = $owner->household();

    expect($household->members()->count())->toBe(4)
        ->and($household->accounts()->count())->toBe(6)
        ->and($household->transactions()->count())->toBeGreaterThan(40)
        ->and($household->budgets()->count())->toBe(6)
        ->and($household->goals()->count())->toBe(4)
        ->and($household->investmentAssets()->count())->toBe(2)
        ->and($household->assets()->count())->toBe(3);

    $loan = $household->accounts()->where('type', 'loan')->firstOrFail();

    expect($loan->opening_balance_minor)->toBe(250000_00)
        ->and($household->accounts()->where('currency_code', 'CAD')->exists())->toBeFalse()
        ->and(app(AssetPortfolio::class)->summary($household)['value_minor'])->toBe(108000_00)
        ->and(AssetValuation::query()->where('status', AssetValuation::STATUS_PENDING)->count())->toBe(1);
});

test('family:seed creates the micro family with an ultra-high net worth', function () {
    $this->artisan('family:seed', ['--fresh' => true, '--scenario' => 'micro'])
        ->assertSuccessful();

    $owner = User::query()->where('email', 'founder@fakefamily.test')->firstOrFail();
    $household = $owner->household();

    expect($household->members()->count())->toBe(2)
        ->and($household->accounts()->count())->toBe(5)
        ->and($household->transactions()->count())->toBeGreaterThan(60)
        ->and($household->budgets()->count())->toBe(6)
        ->and($household->goals()->count())->toBe(5)
        ->and($household->investmentAssets()->count())->toBe(5)
        ->and($household->assets()->count())->toBe(8);

    expect($household->assets()->where('category', 'real_estate')->count())->toBe(3)
        ->and($household->assets()->where('scope', 'business')->count())->toBe(3)
        ->and(app(AssetPortfolio::class)->summary($household)['value_minor'])->toBe(3567000000_00)
        ->and(AssetValuation::query()->where('status', AssetValuation::STATUS_PENDING)->count())->toBe(1);
});

test('family:seed rejects an unknown scenario', function () {
    $this->artisan('family:seed', ['--scenario' => 'unknown'])
        ->assertFailed();
});

test('family:seed --fresh replaces a different scenario', function () {
    $this->artisan('family:seed', ['--fresh' => true, '--scenario' => 'micro'])->assertSuccessful();

    $this->artisan('family:seed', ['--fresh' => true, '--scenario' => 'poor'])->assertSuccessful();

    expect(User::query()->where('email', 'founder@fakefamily.test')->exists())->toBeFalse()
        ->and(User::query()->where('email', 'patriarch@fakefamily.test')->exists())->toBeTrue()
        ->and(User::query()->where('email', 'like', '%@fakefamily.test')->count())->toBe(4);
});

test('family:seed does not duplicate an existing fake family without --fresh', function () {
    $this->artisan('family:seed', ['--fresh' => true])->assertSuccessful();

    $transactionCount = Transaction::query()->count();

    $this->artisan('family:seed')->assertSuccessful();

    expect(Transaction::query()->count())->toBe($transactionCount);
});
