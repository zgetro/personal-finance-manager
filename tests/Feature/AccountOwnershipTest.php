<?php

use App\Enums\AccountType;
use App\Enums\HouseholdRole;
use App\Models\Account;
use App\Models\Household;
use App\Models\HouseholdMember;
use App\Models\User;
use App\Services\HouseholdProvisioner;
use Inertia\Testing\AssertableInertia as Assert;

function ownershipHousehold(User $owner): Household
{
    return app(HouseholdProvisioner::class)->create($owner, [
        'name' => 'Household of '.$owner->name,
        'country_code' => 'IN',
        'currency_code' => 'INR',
        'timezone' => 'Asia/Kolkata',
        'financial_year_start_month' => 4,
    ]);
}

function ownershipMember(Household $household, User $user, bool $canViewAll = false): HouseholdMember
{
    return HouseholdMember::create([
        'household_id' => $household->id,
        'user_id' => $user->id,
        'role' => HouseholdRole::Member,
        'can_view_all_finances' => $canViewAll,
        'joined_at' => now(),
    ]);
}

function ownershipAccount(Household $household, User $owner, ?string $maskedNumber = null): Account
{
    return Account::create([
        'household_id' => $household->id,
        'member_id' => $owner->id,
        'name' => 'HDFC Salary Account',
        'institution' => 'HDFC Bank',
        'type' => AccountType::Checking,
        'currency_code' => 'INR',
        'masked_number' => $maskedNumber,
        'opening_balance_minor' => 100000,
        'opening_balance_date' => now()->toDateString(),
        'status' => 'active',
    ]);
}

test('an account can be created with primary and joint holders', function () {
    $owner = User::factory()->create();
    $household = ownershipHousehold($owner);
    $partner = User::factory()->create();
    ownershipMember($household, $partner);

    $this->actingAs($owner)
        ->post(route('accounts.store'), [
            'name' => 'HDFC Salary Account',
            'institution' => 'HDFC Bank',
            'type' => 'checking',
            'currency_code' => 'INR',
            'masked_number' => '4821',
            'opening_balance' => '1000',
            'opening_balance_date' => now()->toDateString(),
            'member_id' => (string) $owner->id,
            'holder_ids' => [(string) $partner->id],
            'notes' => '',
        ])
        ->assertRedirect(route('accounts.index'));

    $account = Account::query()->firstOrFail();

    $this->assertDatabaseHas('account_holders', [
        'account_id' => $account->id,
        'user_id' => $owner->id,
        'role' => 'primary',
    ]);
    $this->assertDatabaseHas('account_holders', [
        'account_id' => $account->id,
        'user_id' => $partner->id,
        'role' => 'joint',
    ]);
});

test('a joint holder can see the account in the list and open its ledger', function () {
    $owner = User::factory()->create();
    $household = ownershipHousehold($owner);
    $partner = User::factory()->create();
    ownershipMember($household, $partner);

    $account = ownershipAccount($household, $owner, '4821');
    $account->holders()->attach([
        $owner->id => ['role' => 'primary'],
        $partner->id => ['role' => 'joint'],
    ]);

    $this->actingAs($partner)
        ->get(route('accounts.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('accounts', 1)
            ->where('accounts.0.id', $account->id)
            ->where('accounts.0.is_joint', true)
            ->where('accounts.0.owners_label', $owner->name.' & '.$partner->name)
            ->where('accounts.0.last4', '4821'),
        );

    $this->actingAs($partner)
        ->get(route('accounts.show', $account))
        ->assertOk();
});

test('a household member who is not a holder cannot see a joint account', function () {
    $owner = User::factory()->create();
    $household = ownershipHousehold($owner);
    $partner = User::factory()->create();
    ownershipMember($household, $partner);
    $outsider = User::factory()->create();
    ownershipMember($household, $outsider);

    $account = ownershipAccount($household, $owner);
    $account->holders()->attach([
        $owner->id => ['role' => 'primary'],
        $partner->id => ['role' => 'joint'],
    ]);

    $this->actingAs($outsider)
        ->get(route('accounts.show', $account))
        ->assertForbidden();
});

test('a joint holder can edit details but cannot change the owners', function () {
    $owner = User::factory()->create();
    $household = ownershipHousehold($owner);
    $partner = User::factory()->create();
    ownershipMember($household, $partner);
    $newOwner = User::factory()->create();
    ownershipMember($household, $newOwner);

    $account = ownershipAccount($household, $owner);
    $account->holders()->attach([
        $owner->id => ['role' => 'primary'],
        $partner->id => ['role' => 'joint'],
    ]);

    $this->actingAs($partner)
        ->patch(route('accounts.update', $account), [
            'name' => 'Renamed by joint holder',
            'institution' => 'HDFC Bank',
            'type' => 'checking',
            'currency_code' => 'INR',
            'masked_number' => '4821',
            'member_id' => (string) $newOwner->id,
            'holder_ids' => [(string) $newOwner->id],
            'notes' => '',
        ])
        ->assertRedirect();

    $account->refresh();

    expect($account->name)->toBe('Renamed by joint holder')
        ->and($account->member_id)->toBe($owner->id)
        ->and($account->holders()->count())->toBe(2);
});

test('the primary holder can add and remove joint holders', function () {
    $owner = User::factory()->create();
    $household = ownershipHousehold($owner);
    $partner = User::factory()->create();
    ownershipMember($household, $partner);
    $another = User::factory()->create();
    ownershipMember($household, $another);

    $account = ownershipAccount($household, $owner);
    $account->holders()->attach([
        $owner->id => ['role' => 'primary'],
        $partner->id => ['role' => 'joint'],
    ]);

    $this->actingAs($owner)
        ->patch(route('accounts.update', $account), [
            'name' => $account->name,
            'institution' => $account->institution,
            'type' => 'checking',
            'currency_code' => 'INR',
            'masked_number' => '4821',
            'member_id' => (string) $owner->id,
            'holder_ids' => [(string) $another->id],
            'notes' => '',
        ])
        ->assertRedirect();

    $holderIds = $account->holders()->pluck('users.id')->all();

    expect($holderIds)->toHaveCount(2)
        ->and($holderIds)->toContain($owner->id)
        ->and($holderIds)->toContain($another->id)
        ->and($holderIds)->not->toContain($partner->id);
});

test('changing the primary holder keeps the previous primary as a joint holder', function () {
    $owner = User::factory()->create();
    $household = ownershipHousehold($owner);
    $partner = User::factory()->create();
    ownershipMember($household, $partner);

    $account = ownershipAccount($household, $owner);
    $account->holders()->attach([
        $owner->id => ['role' => 'primary'],
        $partner->id => ['role' => 'joint'],
    ]);

    $this->actingAs($owner)
        ->patch(route('accounts.update', $account), [
            'name' => $account->name,
            'institution' => $account->institution,
            'type' => 'checking',
            'currency_code' => 'INR',
            'masked_number' => '4821',
            'member_id' => (string) $partner->id,
            'holder_ids' => [],
            'notes' => '',
        ])
        ->assertRedirect();

    $account->refresh();

    expect($account->member_id)->toBe($partner->id)
        ->and($account->holders()->whereKey($owner->id)->first()?->pivot?->role)->toBe('joint')
        ->and($account->holders()->whereKey($partner->id)->first()?->pivot?->role)->toBe('primary');
});

test('two accounts with the same name are distinguishable by their last four digits', function () {
    $owner = User::factory()->create();
    $household = ownershipHousehold($owner);

    $first = ownershipAccount($household, $owner, '1111');
    $second = ownershipAccount($household, $owner, '2222');

    $this->actingAs($owner)
        ->get(route('accounts.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('accounts.0.last4', '1111')
            ->where('accounts.1.last4', '2222'),
        );

    expect($first->id)->not->toBe($second->id);
});
