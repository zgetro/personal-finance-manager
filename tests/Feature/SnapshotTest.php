<?php

use App\Enums\AccountType;
use App\Enums\HouseholdRole;
use App\Enums\TransactionType;
use App\Models\Account;
use App\Models\Household;
use App\Models\HouseholdMember;
use App\Models\Snapshot;
use App\Models\SnapshotRestore;
use App\Models\SnapshotSchedule;
use App\Models\Transaction;
use App\Models\User;
use App\Plugins\BackupSnapshotPlugin;
use App\Plugins\PluginManager;
use App\Services\HouseholdProvisioner;
use App\Services\Snapshots\SnapshotScheduler;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    Storage::fake('local');
});

function snapshotsHousehold(User $owner): Household
{
    return app(HouseholdProvisioner::class)->create($owner, [
        'name' => 'Snapshot household',
        'country_code' => 'IN',
        'currency_code' => 'INR',
        'timezone' => 'Asia/Kolkata',
        'financial_year_start_month' => 4,
    ]);
}

function enableBackupsPlugin(): void
{
    $manager = app(PluginManager::class);
    $manager->setEnabled(BackupSnapshotPlugin::KEY, true);
}

function snapshotAccount(Household $household, User $user): Account
{
    return Account::create([
        'household_id' => $household->id,
        'member_id' => $user->id,
        'name' => 'Everyday account',
        'type' => AccountType::Checking,
        'currency_code' => 'INR',
    ]);
}

function snapshotTransaction(Account $account, User $user, string $description = 'Coffee'): Transaction
{
    return Transaction::create([
        'household_id' => $account->household_id,
        'account_id' => $account->id,
        'member_id' => $user->id,
        'transaction_date' => now()->toDateString(),
        'description' => $description,
        'amount_minor' => 45000,
        'currency_code' => 'INR',
        'direction' => 'debit',
        'type' => TransactionType::Expense,
    ]);
}

test('the backups page is unavailable while the plugin is disabled', function () {
    $owner = User::factory()->create();
    snapshotsHousehold($owner);

    $this->actingAs($owner)
        ->get(route('settings.backups.index'))
        ->assertNotFound();
});

test('only household administrators can open the backups page', function () {
    $owner = User::factory()->create();
    $household = snapshotsHousehold($owner);
    enableBackupsPlugin();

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
        ->get(route('settings.backups.index'))
        ->assertForbidden();

    $this->actingAs($owner)
        ->get(route('settings.backups.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('settings/backups')
            ->has('schedule')
            ->where('schedule.enabled', false)
            ->where('schedule.run_at', '02:00')
            ->where('schedule.keep_count', 10)
            ->has('snapshots', 0)
            ->has('restores', 0)
            ->where('storage.count', 0)
        );
});

test('an administrator can create a snapshot and download the archive', function () {
    $owner = User::factory()->create();
    $household = snapshotsHousehold($owner);
    enableBackupsPlugin();

    $account = snapshotAccount($household, $owner);
    snapshotTransaction($account, $owner);

    $this->actingAs($owner)
        ->post(route('settings.backups.store'), ['label' => 'Before the clean-up'])
        ->assertRedirect();

    $snapshot = Snapshot::query()->sole();

    expect($snapshot->status)->toBe('completed')
        ->and($snapshot->label)->toBe('Before the clean-up')
        ->and($snapshot->checksum)->toHaveLength(64)
        ->and($snapshot->size_bytes)->toBeGreaterThan(0)
        ->and($snapshot->manifest['tables']['transactions'])->toBe(1);

    Storage::disk('local')->assertExists($snapshot->path);

    $this->actingAs($owner)
        ->get(route('settings.backups.download', $snapshot))
        ->assertOk()
        ->assertHeader('content-disposition');
});

test('restoring a snapshot replaces current data and can be undone', function () {
    $owner = User::factory()->create();
    $household = snapshotsHousehold($owner);
    enableBackupsPlugin();

    $account = snapshotAccount($household, $owner);
    snapshotTransaction($account, $owner, 'Original transaction');

    $this->actingAs($owner)
        ->post(route('settings.backups.store'))
        ->assertRedirect();

    $snapshot = Snapshot::query()->sole();

    $this->travel(5)->seconds();
    snapshotTransaction($account, $owner, 'After the snapshot');

    expect(Transaction::query()->count())->toBe(2);

    $this->actingAs($owner)
        ->getJson(route('settings.backups.preflight', $snapshot))
        ->assertOk()
        ->assertJsonPath('ready', true)
        ->assertJsonPath('changes_since.transactions', 1);

    $this->actingAs($owner)
        ->post(route('settings.backups.restore', $snapshot), ['confirmation' => 'RESTORE'])
        ->assertRedirect();

    expect(Transaction::query()->count())->toBe(1)
        ->and(Transaction::query()->value('description'))->toBe('Original transaction');

    $restore = SnapshotRestore::query()
        ->where('status', 'completed')
        ->whereNotNull('safety_snapshot_id')
        ->sole();

    expect($restore->safetySnapshot)->not->toBeNull();

    $this->actingAs($owner)
        ->post(route('settings.backups.undo', $restore))
        ->assertRedirect();

    expect(Transaction::query()->count())->toBe(2)
        ->and($restore->fresh()->status)->toBe('undone');
});

test('a restore requires the typed confirmation', function () {
    $owner = User::factory()->create();
    snapshotsHousehold($owner);
    enableBackupsPlugin();

    $this->actingAs($owner)
        ->post(route('settings.backups.store'))
        ->assertRedirect();

    $snapshot = Snapshot::query()->sole();

    $this->actingAs($owner)
        ->post(route('settings.backups.restore', $snapshot), ['confirmation' => 'yes'])
        ->assertSessionHasErrors('confirmation');

    expect(SnapshotRestore::query()->count())->toBe(0);
});

test('an administrator can save the snapshot schedule', function () {
    $owner = User::factory()->create();
    snapshotsHousehold($owner);
    enableBackupsPlugin();

    $this->actingAs($owner)
        ->patch(route('settings.backups.schedule.update'), [
            'enabled' => true,
            'frequency' => 'weekly',
            'run_at' => '03:30',
            'weekday' => 5,
            'keep_count' => 6,
            'keep_days' => 90,
        ])
        ->assertRedirect();

    $schedule = SnapshotSchedule::query()->sole();

    expect($schedule->enabled)->toBeTrue()
        ->and($schedule->frequency)->toBe('weekly')
        ->and($schedule->run_at)->toBe('03:30')
        ->and($schedule->weekday)->toBe(5)
        ->and($schedule->keep_count)->toBe(6)
        ->and($schedule->keep_days)->toBe(90)
        ->and($schedule->next_run_at)->not->toBeNull();
});

test('the scheduler creates a snapshot for a due schedule only once', function () {
    $owner = User::factory()->create();
    $household = snapshotsHousehold($owner);
    enableBackupsPlugin();

    $schedule = SnapshotSchedule::create([
        'household_id' => $household->id,
        'enabled' => true,
        'frequency' => 'daily',
        'run_at' => '02:00',
        'keep_count' => 5,
        'next_run_at' => now()->subMinute(),
    ]);

    $results = app(SnapshotScheduler::class)->run();

    expect($results)->toHaveCount(1)
        ->and($results[0]['status'])->toBe('completed')
        ->and(Snapshot::query()->where('kind', 'scheduled')->count())->toBe(1)
        ->and($schedule->fresh()->next_run_at->isFuture())->toBeTrue();

    expect(app(SnapshotScheduler::class)->run())->toBe([]);
});
