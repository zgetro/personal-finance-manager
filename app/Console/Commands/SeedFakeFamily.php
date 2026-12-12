<?php

namespace App\Console\Commands;

use Database\Seeders\FakeFamilySeeder;
use Illuminate\Console\Command;

class SeedFakeFamily extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'family:seed
        {--fresh : Delete the existing fake family and seed it again}
        {--scenario=growing : Scenario to seed: poor, growing or micro}
        {--months=6 : Number of months of transactions to generate (1–24)}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Seed a fake Indian family scenario with incomes, expenses, goals, investments and assets';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $months = max(1, min(24, (int) $this->option('months')));
        $scenario = strtolower(trim((string) $this->option('scenario')));

        if (! in_array($scenario, FakeFamilySeeder::PROFILES, true)) {
            $this->error(sprintf(
                'Unknown scenario [%s]. Choose one of: %s.',
                $scenario,
                implode(', ', FakeFamilySeeder::PROFILES),
            ));

            return self::FAILURE;
        }

        FakeFamilySeeder::$fresh = (bool) $this->option('fresh');
        FakeFamilySeeder::$months = $months;
        FakeFamilySeeder::$profile = $scenario;

        $this->line('Scenario: '.FakeFamilySeeder::PROFILE_LABELS[$scenario]);

        $seeder = app(FakeFamilySeeder::class);
        $seeder->run();

        if ($seeder->skipped) {
            $this->warn('Nothing changed. Use --fresh to replace the existing fake family.');

            return self::SUCCESS;
        }

        $household = $seeder->seededHousehold;

        if ($household === null) {
            $this->error('The fake family could not be seeded.');

            return self::FAILURE;
        }

        $this->newLine();
        $this->info('Fake family ready: '.$household->name);
        $this->table(
            ['Role', 'Name', 'Email'],
            $household->members()
                ->with('user')
                ->get()
                ->map(fn ($member) => [
                    $member->role->label(),
                    $member->user->name,
                    $member->user->email,
                ])
                ->all(),
        );
        $this->line('Login with '.FakeFamilySeeder::ownerEmail().' / '.FakeFamilySeeder::PASSWORD.' to view the household.');
        $this->line(sprintf(
            '%d accounts, %d transactions, %d assets, %d months of history.',
            $household->accounts()->count(),
            $household->transactions()->count(),
            $household->assets()->count(),
            $months,
        ));

        return self::SUCCESS;
    }
}
