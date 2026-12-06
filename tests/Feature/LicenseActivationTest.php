<?php

use App\Enums\HouseholdRole;
use App\Licensing\LicenseClaims;
use App\Licensing\LicenseIssuer;
use App\Models\AuditLog;
use App\Models\Household;
use App\Models\HouseholdLicense;
use App\Models\HouseholdMember;
use App\Models\Installation;
use App\Models\LicenseEntitlement;
use App\Models\Plugin;
use App\Models\User;
use App\Services\HouseholdProvisioner;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Fixtures\FixedTermModulePlugin;
use Tests\Fixtures\PerpetualModulePlugin;

function licenseHousehold(User $owner): Household
{
    return app(HouseholdProvisioner::class)->create($owner, [
        'name' => 'License household',
        'country_code' => 'IN',
        'currency_code' => 'INR',
        'timezone' => 'Asia/Kolkata',
        'financial_year_start_month' => 4,
    ]);
}

function configureLicensing(): string
{
    $keypair = sodium_crypto_sign_keypair();
    $publicKey = base64_encode(sodium_crypto_sign_publickey($keypair));
    $privateKey = base64_encode(sodium_crypto_sign_secretkey($keypair));

    config([
        'licensing.enabled' => true,
        'licensing.public_key' => $publicKey,
        'licensing.key_id' => 'test-key',
        'licensing.private_key' => $privateKey,
    ]);

    return $privateKey;
}

/**
 * @param  list<array{key: string, term: string, expires_at?: string}>  $modules
 * @param  array<string, mixed>  $overrides
 */
function issueLicenseKey(
    Household $household,
    array $modules,
    array $overrides = [],
    ?string $privateKey = null,
): string {
    $claims = LicenseClaims::fromArray(array_merge([
        'v' => 1,
        'key_id' => 'test-key',
        'license_id' => 'lic_'.Str::uuid(),
        'household_id' => $household->id,
        'install_id' => Installation::current()->uuid,
        'issued_at' => now()->toIso8601String(),
        'not_before' => now()->subMinute()->toIso8601String(),
        'modules' => $modules,
    ], $overrides));

    return app(LicenseIssuer::class)->issue(
        $claims,
        $privateKey ?? (string) config('licensing.private_key'),
    );
}

test('the license page shows the installation id and module catalogue', function () {
    configureLicensing();
    config(['plugins.definitions' => [PerpetualModulePlugin::class]]);

    $owner = User::factory()->create();
    licenseHousehold($owner);

    $this->actingAs($owner)
        ->get(route('settings.license.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('settings/license')
            ->where('configured', true)
            ->where('install_id', Installation::current()->uuid)
            ->where('can_manage', true)
            ->where('license', null)
            ->has('modules', 1)
            ->where('modules.0.key', 'test-perpetual')
            ->where('modules.0.license_required', true)
            ->where('modules.0.entitled', false),
        );
});

test('an admin can activate a valid license and unlock its modules', function () {
    configureLicensing();
    config(['plugins.definitions' => [PerpetualModulePlugin::class]]);

    $owner = User::factory()->create();
    $household = licenseHousehold($owner);
    $token = issueLicenseKey($household, [
        ['key' => 'test-perpetual', 'term' => 'perpetual'],
    ]);

    $this->actingAs($owner)
        ->post(route('settings.license.store'), ['activation_key' => $token])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $license = HouseholdLicense::query()->with('entitlements')->firstOrFail();

    expect($license->status)->toBe('active')
        ->and($license->entitlements)->toHaveCount(1)
        ->and($license->entitlements->first()->module_key)->toBe('test-perpetual')
        ->and($license->entitlements->first()->status)->toBe('active')
        ->and(AuditLog::query()->where('action', 'license.activated')->exists())->toBeTrue();

    $this->actingAs($owner)
        ->get(route('settings.license.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('license.status', 'active')
            ->where('modules.0.entitled', true),
        );
});

test('a key signed by an unknown key is rejected', function () {
    configureLicensing();
    config(['plugins.definitions' => [PerpetualModulePlugin::class]]);

    $owner = User::factory()->create();
    $household = licenseHousehold($owner);

    $otherKeypair = sodium_crypto_sign_keypair();
    $otherPrivateKey = base64_encode(sodium_crypto_sign_secretkey($otherKeypair));

    $token = issueLicenseKey(
        $household,
        [['key' => 'test-perpetual', 'term' => 'perpetual']],
        [],
        $otherPrivateKey,
    );

    $this->actingAs($owner)
        ->post(route('settings.license.store'), ['activation_key' => $token])
        ->assertSessionHasErrors('activation_key');

    expect(HouseholdLicense::query()->count())->toBe(0);
});

test('a key issued for another household is rejected', function () {
    configureLicensing();
    config(['plugins.definitions' => [PerpetualModulePlugin::class]]);

    $owner = User::factory()->create();
    $household = licenseHousehold($owner);
    $token = issueLicenseKey(
        $household,
        [['key' => 'test-perpetual', 'term' => 'perpetual']],
        ['household_id' => $household->id + 1],
    );

    $this->actingAs($owner)
        ->post(route('settings.license.store'), ['activation_key' => $token])
        ->assertSessionHasErrors('activation_key');
});

test('a key issued for another installation is rejected', function () {
    configureLicensing();
    config(['plugins.definitions' => [PerpetualModulePlugin::class]]);

    $owner = User::factory()->create();
    $household = licenseHousehold($owner);
    $token = issueLicenseKey(
        $household,
        [['key' => 'test-perpetual', 'term' => 'perpetual']],
        ['install_id' => (string) Str::uuid()],
    );

    $this->actingAs($owner)
        ->post(route('settings.license.store'), ['activation_key' => $token])
        ->assertSessionHasErrors('activation_key');
});

test('an expired fixed-term module cannot be activated', function () {
    configureLicensing();
    config(['plugins.definitions' => [FixedTermModulePlugin::class]]);

    $owner = User::factory()->create();
    $household = licenseHousehold($owner);
    $token = issueLicenseKey($household, [
        [
            'key' => 'test-fixed',
            'term' => 'fixed',
            'expires_at' => now()->subDay()->toIso8601String(),
        ],
    ]);

    $this->actingAs($owner)
        ->post(route('settings.license.store'), ['activation_key' => $token])
        ->assertSessionHasErrors('activation_key');
});

test('a key that contradicts the module license policy is rejected', function () {
    configureLicensing();
    config(['plugins.definitions' => [FixedTermModulePlugin::class]]);

    $owner = User::factory()->create();
    $household = licenseHousehold($owner);
    $token = issueLicenseKey($household, [
        ['key' => 'test-fixed', 'term' => 'perpetual'],
    ]);

    $this->actingAs($owner)
        ->post(route('settings.license.store'), ['activation_key' => $token])
        ->assertSessionHasErrors('activation_key');
});

test('a non-admin cannot activate a license', function () {
    configureLicensing();

    $owner = User::factory()->create();
    $household = licenseHousehold($owner);

    $member = User::factory()->create();

    HouseholdMember::create([
        'household_id' => $household->id,
        'user_id' => $member->id,
        'role' => HouseholdRole::Member,
        'currency_code' => $household->currency_code,
        'can_view_all_finances' => false,
        'joined_at' => now(),
    ]);

    $token = issueLicenseKey($household, [
        ['key' => 'test-perpetual', 'term' => 'perpetual'],
    ]);

    $this->actingAs($member)
        ->post(route('settings.license.store'), ['activation_key' => $token])
        ->assertForbidden();
});

test('an older key cannot replace a newer activation', function () {
    configureLicensing();
    config(['plugins.definitions' => [PerpetualModulePlugin::class]]);

    $owner = User::factory()->create();
    $household = licenseHousehold($owner);

    $newer = issueLicenseKey(
        $household,
        [['key' => 'test-perpetual', 'term' => 'perpetual']],
        ['license_id' => 'lic_newer', 'issued_at' => now()->toIso8601String()],
    );

    $this->actingAs($owner)
        ->post(route('settings.license.store'), ['activation_key' => $newer])
        ->assertSessionHasNoErrors();

    $older = issueLicenseKey(
        $household,
        [['key' => 'test-perpetual', 'term' => 'perpetual']],
        [
            'license_id' => 'lic_older',
            'issued_at' => now()->subDay()->toIso8601String(),
            'not_before' => now()->subDays(2)->toIso8601String(),
        ],
    );

    $this->actingAs($owner)
        ->post(route('settings.license.store'), ['activation_key' => $older])
        ->assertSessionHasErrors('activation_key');

    expect(HouseholdLicense::query()->firstOrFail()->license_id)->toBe('lic_newer');
});

test('a license is rejected when the server clock moves backwards', function () {
    configureLicensing();
    config(['plugins.definitions' => [PerpetualModulePlugin::class]]);

    $owner = User::factory()->create();
    $household = licenseHousehold($owner);

    Installation::current()->update(['last_seen_at' => now()->addDays(2)]);

    $token = issueLicenseKey($household, [
        ['key' => 'test-perpetual', 'term' => 'perpetual'],
    ]);

    $this->actingAs($owner)
        ->post(route('settings.license.store'), ['activation_key' => $token])
        ->assertSessionHasErrors('activation_key');

    expect(HouseholdLicense::query()->count())->toBe(0);
});

test('a licensed module can only be enabled with an active entitlement', function () {
    configureLicensing();
    config(['plugins.definitions' => [PerpetualModulePlugin::class]]);

    $owner = User::factory()->create();
    $household = licenseHousehold($owner);

    $this->actingAs($owner)
        ->patch(route('settings.plugins.toggle', 'test-perpetual'), ['enabled' => true])
        ->assertRedirect();

    expect(Plugin::query()->where('key', 'test-perpetual')->first()?->is_enabled)->not->toBeTrue();

    $token = issueLicenseKey($household, [
        ['key' => 'test-perpetual', 'term' => 'perpetual'],
    ]);

    $this->actingAs($owner)
        ->post(route('settings.license.store'), ['activation_key' => $token])
        ->assertSessionHasNoErrors();

    $this->actingAs($owner)
        ->patch(route('settings.plugins.toggle', 'test-perpetual'), ['enabled' => true])
        ->assertRedirect();

    expect(Plugin::query()->where('key', 'test-perpetual')->firstOrFail()->is_enabled)->toBeTrue();
});

test('a stored key that fails verification is marked invalid and audited', function () {
    configureLicensing();
    config(['plugins.definitions' => [PerpetualModulePlugin::class]]);

    $owner = User::factory()->create();
    $household = licenseHousehold($owner);

    $token = issueLicenseKey($household, [
        ['key' => 'test-perpetual', 'term' => 'perpetual'],
    ]);

    $this->actingAs($owner)
        ->post(route('settings.license.store'), ['activation_key' => $token])
        ->assertSessionHasNoErrors();

    $otherKeypair = sodium_crypto_sign_keypair();
    $forged = issueLicenseKey(
        $household,
        [['key' => 'test-perpetual', 'term' => 'perpetual']],
        ['license_id' => 'lic_forged'],
        base64_encode(sodium_crypto_sign_secretkey($otherKeypair)),
    );

    HouseholdLicense::query()->firstOrFail()->update(['token' => $forged]);

    $this->actingAs($owner)
        ->get(route('settings.license.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('license.status', 'invalid'),
        );

    expect(AuditLog::query()->where('action', 'license.tampered')->exists())->toBeTrue();
});

test('an admin can deactivate a license without deleting module data', function () {
    configureLicensing();
    config(['plugins.definitions' => [PerpetualModulePlugin::class]]);

    $owner = User::factory()->create();
    $household = licenseHousehold($owner);

    $token = issueLicenseKey($household, [
        ['key' => 'test-perpetual', 'term' => 'perpetual'],
    ]);

    $this->actingAs($owner)
        ->post(route('settings.license.store'), ['activation_key' => $token])
        ->assertSessionHasNoErrors();

    $this->actingAs($owner)
        ->delete(route('settings.license.destroy'))
        ->assertRedirect();

    expect(HouseholdLicense::query()->count())->toBe(0)
        ->and(LicenseEntitlement::query()->count())->toBe(0)
        ->and(AuditLog::query()->where('action', 'license.deactivated')->exists())->toBeTrue();
});

test('a fixed-term entitlement expires when its date passes', function () {
    configureLicensing();
    config(['plugins.definitions' => [FixedTermModulePlugin::class]]);

    $owner = User::factory()->create();
    $household = licenseHousehold($owner);

    $token = issueLicenseKey($household, [
        [
            'key' => 'test-fixed',
            'term' => 'fixed',
            'expires_at' => now()->addDay()->toIso8601String(),
        ],
    ]);

    $this->actingAs($owner)
        ->post(route('settings.license.store'), ['activation_key' => $token])
        ->assertSessionHasNoErrors();

    $this->travel(2)->days();

    $this->actingAs($owner)
        ->get(route('settings.license.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('license.status', 'expired'),
        );

    expect(HouseholdLicense::query()->firstOrFail()->status)->toBe('expired')
        ->and(LicenseEntitlement::query()->firstOrFail()->status)->toBe('expired');
});
