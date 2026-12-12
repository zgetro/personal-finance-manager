<?php

namespace App\Console\Commands;

use App\Plugins\BackupSnapshotPlugin;
use App\Plugins\PluginManager;
use App\Services\Snapshots\SnapshotScheduler;
use Illuminate\Console\Command;

class RunSnapshots extends Command
{
    protected $signature = 'snapshots:run';

    protected $description = 'Create snapshots for every household whose schedule is due';

    public function handle(SnapshotScheduler $scheduler, PluginManager $plugins): int
    {
        if (! $plugins->isEnabled(BackupSnapshotPlugin::KEY)) {
            $this->warn('The Backups & Snapshots plugin is disabled. Enable it in Settings → Plugins first.');

            return self::SUCCESS;
        }

        $results = $scheduler->run();

        if ($results === []) {
            $this->info('No snapshot schedules are due.');

            return self::SUCCESS;
        }

        foreach ($results as $result) {
            if ($result['status'] === 'completed') {
                $this->info('Household '.$result['household'].': snapshot '.($result['snapshot'] ?? 'unknown').' created.');

                continue;
            }

            $this->error('Household '.$result['household'].': '.($result['error'] ?? 'snapshot failed'));
        }

        return collect($results)->contains('status', 'failed')
            ? self::FAILURE
            : self::SUCCESS;
    }
}
