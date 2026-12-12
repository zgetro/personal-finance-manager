<?php

namespace App\Console\Commands;

use App\Models\Household;
use App\Services\Snapshots\SnapshotManager;
use Illuminate\Console\Command;

class PruneSnapshots extends Command
{
    protected $signature = 'snapshots:prune {--household= : Only prune this household id}';

    protected $description = 'Delete snapshots beyond each household retention policy';

    public function handle(SnapshotManager $manager): int
    {
        $householdId = $this->option('household');

        $households = Household::query()
            ->when($householdId !== null, fn ($query) => $query->whereKey($householdId))
            ->get();

        $deleted = 0;

        foreach ($households as $household) {
            $count = $manager->prune($household);
            $deleted += $count;

            if ($count > 0) {
                $this->info('Household '.$household->id.': pruned '.$count.' snapshot(s).');
            }
        }

        $this->info('Pruned '.$deleted.' snapshot(s).');

        return self::SUCCESS;
    }
}
