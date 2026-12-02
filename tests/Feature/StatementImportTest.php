<?php

use App\Enums\AccountType;
use App\Models\Account;
use App\Models\ImportBatch;
use App\Models\Transaction;
use App\Models\User;
use App\Services\HouseholdProvisioner;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

function importAccount(User $owner): Account
{
    $household = app(HouseholdProvisioner::class)->create($owner, [
        'name' => 'Import household',
        'country_code' => 'IN',
        'currency_code' => 'INR',
        'timezone' => 'Asia/Kolkata',
        'financial_year_start_month' => 4,
    ]);

    return Account::create([
        'household_id' => $household->id,
        'member_id' => $owner->id,
        'name' => 'Statement account',
        'type' => AccountType::Checking,
        'currency_code' => 'INR',
        'opening_balance_minor' => 0,
        'opening_balance_date' => now()->toDateString(),
        'status' => 'active',
    ]);
}

function statementFile(string $contents = "Date,Description,Amount\n2026-04-01,Coffee,-250\n2026-04-02,Salary,50000\n"): UploadedFile
{
    return UploadedFile::fake()->createWithContent('statement.csv', $contents);
}

test('a csv statement is staged and then committed to the ledger', function () {
    Storage::fake('local');

    $user = User::factory()->create();
    $account = importAccount($user);

    $this->actingAs($user)
        ->post(route('imports.store'), [
            'account_id' => $account->id,
            'statement' => statementFile(),
        ])
        ->assertRedirect();

    $batch = ImportBatch::query()->firstOrFail();

    expect($batch->rows_total)->toBe(2)
        ->and($batch->rows_failed)->toBe(0)
        ->and($batch->status)->toBe('review');

    $this->assertDatabaseCount('raw_import_rows', 2);

    $this->actingAs($user)
        ->post(route('imports.commit', $batch))
        ->assertRedirect();

    expect(Transaction::query()->count())->toBe(2)
        ->and($batch->refresh()->status)->toBe('committed')
        ->and($batch->rows_committed)->toBe(2);

    $this->assertDatabaseHas('transactions', [
        'account_id' => $account->id,
        'description' => 'Coffee',
        'amount_minor' => 25000,
        'direction' => 'debit',
    ]);
});

test('re-uploading a committed statement marks the rows as duplicates', function () {
    Storage::fake('local');

    $user = User::factory()->create();
    $account = importAccount($user);

    $this->actingAs($user)->post(route('imports.store'), [
        'account_id' => $account->id,
        'statement' => statementFile(),
    ]);

    $first = ImportBatch::query()->firstOrFail();
    $this->actingAs($user)->post(route('imports.commit', $first));

    $this->actingAs($user)->post(route('imports.store'), [
        'account_id' => $account->id,
        'statement' => statementFile(),
    ]);

    $second = ImportBatch::query()->orderByDesc('id')->firstOrFail();

    expect($second->rows_duplicate)->toBe(2)
        ->and(Transaction::query()->count())->toBe(2);
});

test('another household cannot view an import batch', function () {
    Storage::fake('local');

    $owner = User::factory()->create();
    $account = importAccount($owner);

    $this->actingAs($owner)->post(route('imports.store'), [
        'account_id' => $account->id,
        'statement' => statementFile(),
    ]);

    $batch = ImportBatch::query()->firstOrFail();

    $intruder = User::factory()->create();
    app(HouseholdProvisioner::class)->create($intruder, [
        'name' => 'Other household',
        'country_code' => 'IN',
        'currency_code' => 'INR',
        'timezone' => 'Asia/Kolkata',
        'financial_year_start_month' => 4,
    ]);

    $this->actingAs($intruder)
        ->get(route('imports.show', $batch))
        ->assertNotFound();
});
