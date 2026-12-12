<?php

namespace App\Services\Snapshots;

use App\Models\AuditLog;
use App\Models\Household;
use App\Models\Snapshot;
use App\Models\SnapshotRestore;
use App\Models\SnapshotSchedule;
use App\Models\User;
use App\Plugins\BackupSnapshotPlugin;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

class SnapshotManager
{
    public function __construct(private readonly SnapshotExporter $exporter) {}

    public function create(
        Household $household,
        string $kind = 'manual',
        ?User $user = null,
        ?string $label = null,
    ): Snapshot {
        $disk = (string) config('snapshots.disk', 'local');
        $publicId = (string) Str::ulid();
        $path = trim((string) config('snapshots.path', 'snapshots'), '/')
            .'/'.$household->id.'/'.$publicId.'.zip';

        $snapshot = Snapshot::create([
            'public_id' => $publicId,
            'household_id' => $household->id,
            'created_by' => $user?->id,
            'kind' => $kind,
            'label' => $label,
            'status' => 'pending',
            'disk' => $disk,
            'path' => $path,
            'format_version' => (int) config('snapshots.format_version', 1),
            'app_version' => BackupSnapshotPlugin::VERSION,
        ]);

        try {
            $snapshot->update([
                'status' => 'running',
                'started_at' => now(),
            ]);

            $this->exporter->export($household, $snapshot);

            $snapshot->refresh();

            AuditLog::record($household, $user, 'snapshot.created', $snapshot, [], [
                'kind' => $snapshot->kind,
                'label' => $snapshot->label,
                'size_bytes' => $snapshot->size_bytes,
                'checksum' => $snapshot->checksum,
            ]);

            if ($kind !== 'pre_restore') {
                $this->prune($household);
            }

            return $snapshot->refresh();
        } catch (Throwable $exception) {
            report($exception);

            $snapshot->update([
                'status' => 'failed',
                'failure_reason' => $exception->getMessage() !== ''
                    ? $exception->getMessage()
                    : 'The snapshot could not be created.',
                'completed_at' => now(),
            ]);

            AuditLog::record($household, $user, 'snapshot.failed', $snapshot, [], [
                'kind' => $snapshot->kind,
                'reason' => $snapshot->failure_reason,
            ]);

            throw $exception;
        }
    }

    public function delete(Snapshot $snapshot, ?User $user = null): void
    {
        $household = $snapshot->household;

        try {
            Storage::disk($snapshot->disk)->delete($snapshot->path);
        } catch (Throwable $exception) {
            report($exception);
        }

        AuditLog::record($household, $user, 'snapshot.deleted', $snapshot, [
            'kind' => $snapshot->kind,
            'label' => $snapshot->label,
            'completed_at' => $snapshot->completed_at?->toIso8601String(),
        ], []);

        $snapshot->delete();
    }

    /**
     * Remove old completed snapshots while preserving pinned snapshots,
     * snapshots referenced by restore history, and the newest snapshot.
     */
    public function prune(Household $household): int
    {
        $schedule = $household->snapshotSchedule()->first();

        $keepCount = $schedule instanceof SnapshotSchedule
            ? max(1, $schedule->keep_count)
            : max(1, (int) config('snapshots.defaults.keep_count', 10));
        $keepDays = $schedule instanceof SnapshotSchedule ? $schedule->keep_days : null;
        $protected = $this->protectedIds($household);

        $snapshots = Snapshot::query()
            ->where('household_id', $household->id)
            ->where('status', 'completed')
            ->orderByDesc('created_at')
            ->get();

        $latestId = $snapshots->first()?->id;
        $kept = 0;
        $deleted = 0;

        foreach ($snapshots as $snapshot) {
            if ($snapshot->pinned
                || $snapshot->id === $latestId
                || in_array($snapshot->id, $protected, true)) {
                $kept++;

                continue;
            }

            if ($kept < $keepCount) {
                $kept++;

                continue;
            }

            if ($keepDays !== null
                && $snapshot->created_at !== null
                && $snapshot->created_at->greaterThan(now()->subDays($keepDays))) {
                continue;
            }

            $this->delete($snapshot);
            $deleted++;
        }

        Snapshot::query()
            ->where('household_id', $household->id)
            ->where('status', 'failed')
            ->where('created_at', '<', now()->subDays($keepDays ?? 30))
            ->get()
            ->each(fn (Snapshot $snapshot) => $this->delete($snapshot));

        return $deleted;
    }

    /**
     * @return list<int>
     */
    public function protectedIds(Household $household): array
    {
        $ids = SnapshotRestore::query()
            ->where('household_id', $household->id)
            ->get(['snapshot_id', 'safety_snapshot_id'])
            ->flatMap(fn (SnapshotRestore $restore) => [
                $restore->snapshot_id,
                $restore->safety_snapshot_id,
            ])
            ->filter()
            ->unique()
            ->values()
            ->all();

        return array_values($ids);
    }

    /**
     * @return Collection<int, Snapshot>
     */
    public function completed(Household $household): Collection
    {
        return Snapshot::query()
            ->where('household_id', $household->id)
            ->where('status', 'completed')
            ->orderByDesc('created_at')
            ->get();
    }

    public function storageBytes(Household $household): int
    {
        return (int) Snapshot::query()
            ->where('household_id', $household->id)
            ->where('status', 'completed')
            ->sum('size_bytes');
    }

    /**
     * Count rows that were created or edited after the given moment. Used to
     * warn how much live work a restore would discard.
     */
    public function changeCount(Household $household, ?CarbonInterface $since): int
    {
        if ($since === null) {
            return 0;
        }

        $total = 0;

        foreach ([
            'transactions',
            'budgets',
            'goals',
            'accounts',
            'categories',
            'import_batches',
            'investment_assets',
            'assets',
        ] as $table) {
            $total += DB::table($table)
                ->where('household_id', $household->id)
                ->where(function ($query) use ($since) {
                    $query->where('created_at', '>', $since)
                        ->orWhere('updated_at', '>', $since);
                })
                ->count();
        }

        return $total;
    }
}
