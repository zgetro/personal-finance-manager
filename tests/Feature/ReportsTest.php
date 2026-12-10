<?php

use App\Enums\AccountType;
use App\Enums\HouseholdRole;
use App\Enums\TransactionStatus;
use App\Models\Account;
use App\Models\Household;
use App\Models\HouseholdMember;
use App\Models\Transaction;
use App\Models\User;
use App\Services\HouseholdProvisioner;
use Inertia\Testing\AssertableInertia as Assert;

function reportsHousehold(User $owner): Household
{
    return app(HouseholdProvisioner::class)->create($owner, [
        'name' => 'Reports Household',
        'country_code' => 'IN',
        'currency_code' => 'INR',
        'timezone' => 'Asia/Kolkata',
        'financial_year_start_month' => 4,
    ]);
}

function reportsMember(Household $household, User $user, bool $canViewAll = true): HouseholdMember
{
    return HouseholdMember::create([
        'household_id' => $household->id,
        'user_id' => $user->id,
        'role' => HouseholdRole::Member,
        'currency_code' => $household->currency_code,
        'can_view_all_finances' => $canViewAll,
        'joined_at' => now(),
    ]);
}

function reportsAccount(Household $household, User $member, string $name): Account
{
    return Account::create([
        'household_id' => $household->id,
        'member_id' => $member->id,
        'name' => $name,
        'type' => AccountType::Checking,
        'currency_code' => $household->currency_code,
        'opening_balance_minor' => 0,
        'status' => 'active',
    ]);
}

function reportsEntry(Household $household, Account $account, User $member, string $type, int $amountMinor, string $merchant): void
{
    Transaction::create([
        'household_id' => $household->id,
        'account_id' => $account->id,
        'member_id' => $member->id,
        'transaction_date' => now()->toDateString(),
        'description' => $merchant.' payment',
        'merchant' => $merchant,
        'amount_minor' => $amountMinor,
        'base_amount_minor' => $amountMinor,
        'currency_code' => $household->currency_code,
        'direction' => $type === 'income' ? 'credit' : 'debit',
        'type' => $type,
        'status' => TransactionStatus::Verified,
    ]);
}

function reportsFixture(): array
{
    $owner = User::factory()->create();
    $partner = User::factory()->create();
    $household = reportsHousehold($owner);
    reportsMember($household, $partner);

    $ownerAccount = reportsAccount($household, $owner, 'Owner account');
    $partnerAccount = reportsAccount($household, $partner, 'Partner account');

    reportsEntry($household, $ownerAccount, $owner, 'income', 100_000_00, 'OwnerEmployer');
    reportsEntry($household, $ownerAccount, $owner, 'expense', 20_000_00, 'OwnerMart');
    reportsEntry($household, $partnerAccount, $partner, 'income', 50_000_00, 'PartnerEmployer');
    reportsEntry($household, $partnerAccount, $partner, 'expense', 30_000_00, 'PartnerMart');

    return [$owner, $partner, $household];
}

test('reports default to all household members', function () {
    [$owner] = reportsFixture();

    $this->actingAs($owner)
        ->get(route('reports.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('reports/index')
            ->has('members', 2)
            ->where('selectedMembers', [])
            ->where('summary.income_minor', 150_000_00)
            ->where('summary.expenses_minor', 50_000_00)
            ->where('summary.net_minor', 100_000_00)
            ->has('topMerchants', 4)
            ->where('netWorth.net_worth_minor', 100_000_00)
            ->has('series.5.members', 2)
            ->where('series.5.income_minor', 150_000_00)
            ->where('series.5.expenses_minor', 50_000_00)
        );
});

test('reports can be scoped to a single member with the members query parameter', function () {
    [$owner, $partner] = reportsFixture();

    $this->actingAs($owner)
        ->get(route('reports.index', ['members' => [$partner->id]]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('selectedMembers', [$partner->id])
            ->where('summary.income_minor', 50_000_00)
            ->where('summary.expenses_minor', 30_000_00)
            ->where('summary.net_minor', 20_000_00)
            ->where('summary.transaction_count', 2)
            ->has('topMerchants', 2)
            ->where('topMerchants.0.merchant', 'PartnerEmployer')
            ->where('netWorth.net_worth_minor', 20_000_00)
            ->where('accounts.0.name', 'Partner account')
            ->has('accounts', 1)
            ->where('currencyBreakdown.holdings.0.base_total_minor', 20_000_00)
            ->where('series.5.members.0.name', $partner->name)
            ->where('series.5.members.0.income_minor', 50_000_00)
            ->where('series.5.members.0.expenses_minor', 30_000_00)
        );
});

test('selecting every member falls back to the all members view', function () {
    [$owner, $partner] = reportsFixture();

    $this->actingAs($owner)
        ->get(route('reports.index', ['members' => [$owner->id, $partner->id]]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('selectedMembers', [])
            ->where('summary.income_minor', 150_000_00)
        );
});

test('members who cannot view all finances are always scoped to themselves', function () {
    [$owner, $partner, $household] = reportsFixture();
    $household->members()->where('user_id', $partner->id)->update(['can_view_all_finances' => false]);

    $this->actingAs($partner)
        ->get(route('reports.index', ['members' => [$owner->id]]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('members', 1)
            ->where('selectedMembers', [$partner->id])
            ->where('summary.income_minor', 50_000_00)
            ->where('summary.expenses_minor', 30_000_00)
        );
});
