<?php

use App\Enums\AccountType;
use App\Enums\HouseholdRole;
use App\Enums\TransactionStatus;
use App\Enums\TransactionType;
use App\Models\Account;
use App\Models\Household;
use App\Models\HouseholdMember;
use App\Models\Transaction;
use App\Models\User;
use App\Services\HouseholdProvisioner;

function provisionHousehold(User $owner): Household
{
    return app(HouseholdProvisioner::class)->create($owner, [
        'name' => 'Household of '.$owner->name,
        'country_code' => 'IN',
        'currency_code' => 'INR',
        'timezone' => 'Asia/Kolkata',
        'financial_year_start_month' => 4,
    ]);
}

function createAccount(User $owner, Household $household, string $name = 'Salary account'): Account
{
    return Account::create([
        'household_id' => $household->id,
        'member_id' => $owner->id,
        'name' => $name,
        'institution' => 'Test Bank',
        'type' => AccountType::Checking,
        'currency_code' => 'INR',
        'opening_balance_minor' => 100000,
        'opening_balance_date' => now()->toDateString(),
        'status' => 'active',
    ]);
}

function createTransaction(User $owner, Household $household, Account $account, string $description): Transaction
{
    return Transaction::create([
        'household_id' => $household->id,
        'account_id' => $account->id,
        'member_id' => $owner->id,
        'transaction_date' => now()->toDateString(),
        'description' => $description,
        'amount_minor' => 25000,
        'base_amount_minor' => 25000,
        'currency_code' => 'INR',
        'direction' => 'debit',
        'type' => TransactionType::Expense,
        'status' => TransactionStatus::Verified,
    ]);
}

test('a user cannot view another household transaction', function () {
    $ownerA = User::factory()->create();
    $householdA = provisionHousehold($ownerA);
    $accountA = createAccount($ownerA, $householdA);
    $transactionA = createTransaction($ownerA, $householdA, $accountA, 'Private expense');

    $ownerB = User::factory()->create();
    provisionHousehold($ownerB);

    $this->actingAs($ownerB)
        ->get(route('transactions.show', $transactionA))
        ->assertForbidden();
});

test('a member without household-wide visibility cannot see another adults finances', function () {
    $owner = User::factory()->create();
    $household = provisionHousehold($owner);
    $account = createAccount($owner, $household);
    createTransaction($owner, $household, $account, 'Owner-only coffee');

    $partner = User::factory()->create();
    HouseholdMember::create([
        'household_id' => $household->id,
        'user_id' => $partner->id,
        'role' => HouseholdRole::Member,
        'can_view_all_finances' => false,
        'joined_at' => now(),
    ]);

    $this->actingAs($partner)
        ->get(route('transactions.index'))
        ->assertOk()
        ->assertDontSee('Owner-only coffee');

    $this->actingAs($partner)
        ->get(route('accounts.show', $account))
        ->assertForbidden();
});

test('a member with household-wide visibility can see another adults finances', function () {
    $owner = User::factory()->create();
    $household = provisionHousehold($owner);
    $account = createAccount($owner, $household);
    createTransaction($owner, $household, $account, 'Shared family expense');

    $partner = User::factory()->create();
    HouseholdMember::create([
        'household_id' => $household->id,
        'user_id' => $partner->id,
        'role' => HouseholdRole::Member,
        'can_view_all_finances' => true,
        'joined_at' => now(),
    ]);

    $this->actingAs($partner)
        ->get(route('accounts.show', $account))
        ->assertOk()
        ->assertSee('Shared family expense');
});
