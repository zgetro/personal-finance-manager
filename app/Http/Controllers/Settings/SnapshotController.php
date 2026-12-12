<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\Household;
use App\Models\Snapshot;
use App\Models\SnapshotRestore;
use App\Models\SnapshotSchedule;
use App\Services\Snapshots\SnapshotManager;
use App\Services\Snapshots\SnapshotRestorer;
use App\Services\Snapshots\SnapshotScheduler;
use Illuminate\Contracts\Cache\Lock;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class SnapshotController extends Controller
{
    public function index(
        Request $request,
        SnapshotManager $manager,
        SnapshotScheduler $scheduler,
    ): Response {
        $household = $this->household($request);
        $this->authorizeManage($request);

        $schedule = SnapshotSchedule::query()->firstOrCreate(
            ['household_id' => $household->id],
            [
                'enabled' => false,
                'frequency' => 'daily',
                'run_at' => (string) config('snapshots.defaults.run_at', '02:00'),
                'keep_count' => (int) config('snapshots.defaults.keep_count', 10),
                'keep_days' => config('snapshots.defaults.keep_days'),
            ],
        );

        $schedule->setRelation('household', $household);

        if ($schedule->next_run_at === null) {
            $schedule->update(['next_run_at' => $scheduler->nextRunAt($schedule)]);
        }

        $snapshots = Snapshot::query()
            ->where('household_id', $household->id)
            ->latest()
            ->limit(50)
            ->get();

        $latestCompleted = $snapshots->firstWhere('status', 'completed');

        $lastRestore = SnapshotRestore::query()
            ->where('household_id', $household->id)
            ->where('status', 'completed')
            ->latest()
            ->first();

        $liveSnapshotId = $lastRestore?->safety_snapshot_id;

        $restores = SnapshotRestore::query()
            ->where('household_id', $household->id)
            ->with(['restoredBy', 'snapshot', 'safetySnapshot'])
            ->latest()
            ->limit(20)
            ->get();

        return Inertia::render('settings/backups', [
            'schedule' => $this->schedulePayload($schedule, $household),
            'snapshots' => $snapshots
                ->map(fn (Snapshot $snapshot) => $this->snapshotPayload(
                    $snapshot,
                    $household,
                    $latestCompleted?->id,
                    $liveSnapshotId,
                ))
                ->values(),
            'restores' => $restores
                ->map(fn (SnapshotRestore $restore) => $this->restorePayload($restore, $household))
                ->values(),
            'storage' => [
                'bytes' => $manager->storageBytes($household),
                'human' => $this->humanBytes($manager->storageBytes($household)),
                'count' => $snapshots->where('status', 'completed')->count(),
            ],
            'liveState' => [
                'latest_at' => $latestCompleted?->completed_at?->setTimezone($household->timezone)->format('d M Y, H:i'),
                'changed_since_latest' => $manager->changeCount($household, $latestCompleted?->completed_at),
                'last_restore_at' => $lastRestore?->completed_at?->setTimezone($household->timezone)->format('d M Y, H:i'),
                'live_snapshot_public_id' => $liveSnapshotId === null
                    ? null
                    : Snapshot::query()->whereKey($liveSnapshotId)->value('public_id'),
            ],
            'limits' => [
                'keep_count' => (int) config('snapshots.defaults.keep_count', 10),
                'max_bytes' => 2 * 1024 * 1024 * 1024,
            ],
        ]);
    }

    public function store(Request $request, SnapshotManager $manager): RedirectResponse
    {
        $this->authorizeManage($request);
        $household = $this->household($request);

        $validated = $request->validate([
            'label' => ['nullable', 'string', 'max:120'],
        ]);

        $lock = $this->lock($household);

        if (! $lock->get()) {
            Inertia::flash('toast', [
                'type' => 'warning',
                'message' => 'A snapshot or restore is already running for this household.',
            ]);

            return back();
        }

        try {
            $snapshot = $manager->create(
                $household,
                'manual',
                $request->user(),
                $validated['label'] ?? null,
            );

            Inertia::flash('toast', [
                'type' => 'success',
                'message' => 'Snapshot created ('.$snapshot->humanSize().').',
            ]);
        } catch (Throwable $exception) {
            Inertia::flash('toast', [
                'type' => 'error',
                'message' => 'Snapshot failed: '.$exception->getMessage(),
            ]);
        } finally {
            $lock->release();
        }

        return back();
    }

    public function download(Request $request, Snapshot $snapshot): StreamedResponse
    {
        $this->authorizeManage($request);
        $household = $this->household($request);

        abort_unless($snapshot->household_id === $household->id, 404);
        abort_unless($snapshot->isCompleted(), 404);

        $disk = Storage::disk($snapshot->disk);

        abort_unless($disk->exists($snapshot->path), 404);

        return $disk->download($snapshot->path, 'snapshot-'.$snapshot->public_id.'.zip');
    }

    public function togglePin(Request $request, Snapshot $snapshot): RedirectResponse
    {
        $this->authorizeManage($request);
        $household = $this->household($request);

        abort_unless($snapshot->household_id === $household->id, 404);

        $validated = $request->validate([
            'pinned' => ['required', 'boolean'],
        ]);

        $snapshot->update(['pinned' => (bool) $validated['pinned']]);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => $snapshot->pinned ? 'Snapshot pinned. It will not be pruned.' : 'Snapshot unpinned.',
        ]);

        return back();
    }

    public function destroy(
        Request $request,
        Snapshot $snapshot,
        SnapshotManager $manager,
    ): RedirectResponse {
        $this->authorizeManage($request);
        $household = $this->household($request);

        abort_unless($snapshot->household_id === $household->id, 404);

        if ($snapshot->isRunning()) {
            Inertia::flash('toast', [
                'type' => 'warning',
                'message' => 'This snapshot is still running and cannot be deleted.',
            ]);

            return back();
        }

        if ($snapshot->pinned) {
            Inertia::flash('toast', [
                'type' => 'warning',
                'message' => 'Unpin the snapshot before deleting it.',
            ]);

            return back();
        }

        $manager->delete($snapshot, $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Snapshot deleted.']);

        return back();
    }

    public function updateSchedule(
        Request $request,
        SnapshotScheduler $scheduler,
    ): RedirectResponse {
        $this->authorizeManage($request);
        $household = $this->household($request);

        $validated = $request->validate([
            'enabled' => ['required', 'boolean'],
            'frequency' => ['required', 'in:daily,weekly,monthly'],
            'run_at' => ['required', 'date_format:H:i'],
            'weekday' => ['nullable', 'integer', 'between:1,7'],
            'day_of_month' => ['nullable', 'integer', 'between:1,28'],
            'keep_count' => ['required', 'integer', 'between:1,100'],
            'keep_days' => ['nullable', 'integer', 'between:1,3650'],
        ]);

        $schedule = SnapshotSchedule::query()->firstOrCreate(
            ['household_id' => $household->id],
            ['run_at' => '02:00', 'keep_count' => 10],
        );

        $schedule->setRelation('household', $household);

        $schedule->update([
            'enabled' => (bool) $validated['enabled'],
            'frequency' => $validated['frequency'],
            'run_at' => $validated['run_at'],
            'weekday' => $validated['weekday'] ?? null,
            'day_of_month' => $validated['day_of_month'] ?? null,
            'keep_count' => (int) $validated['keep_count'],
            'keep_days' => $validated['keep_days'] ?? null,
            'next_run_at' => $scheduler->nextRunAt($schedule),
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Snapshot schedule saved.']);

        return back();
    }

    public function preflight(
        Request $request,
        Snapshot $snapshot,
        SnapshotRestorer $restorer,
    ): JsonResponse {
        $this->authorizeManage($request);
        $household = $this->household($request);

        abort_unless($snapshot->household_id === $household->id, 404);

        return response()->json($restorer->preflight($snapshot, $household));
    }

    public function restore(
        Request $request,
        Snapshot $snapshot,
        SnapshotRestorer $restorer,
    ): RedirectResponse {
        $this->authorizeManage($request);
        $household = $this->household($request);

        abort_unless($snapshot->household_id === $household->id, 404);

        $request->validate([
            'confirmation' => ['required', 'in:RESTORE'],
        ]);

        if (! $snapshot->isCompleted()) {
            Inertia::flash('toast', [
                'type' => 'warning',
                'message' => 'Only completed snapshots can be restored.',
            ]);

            return back();
        }

        return $this->performRestore($request, $snapshot, $household, $restorer);
    }

    public function undo(
        Request $request,
        SnapshotRestore $restore,
        SnapshotRestorer $restorer,
    ): RedirectResponse {
        $this->authorizeManage($request);
        $household = $this->household($request);

        abort_unless($restore->household_id === $household->id, 404);

        $safety = $restore->safetySnapshot;

        if ($safety === null || ! $safety->isCompleted()) {
            Inertia::flash('toast', [
                'type' => 'warning',
                'message' => 'The safety snapshot for this restore is no longer available.',
            ]);

            return back();
        }

        $undo = null;
        $response = $this->performRestore($request, $safety, $household, $restorer, $undo);

        if ($undo?->fresh()?->status === 'completed') {
            $restore->update(['status' => 'undone']);
        }

        return $response;
    }

    private function performRestore(
        Request $request,
        Snapshot $snapshot,
        Household $household,
        SnapshotRestorer $restorer,
        ?SnapshotRestore &$created = null,
    ): RedirectResponse {
        $lock = $this->lock($household);

        if (! $lock->get()) {
            Inertia::flash('toast', [
                'type' => 'warning',
                'message' => 'A snapshot or restore is already running for this household.',
            ]);

            return back();
        }

        $restore = SnapshotRestore::create([
            'household_id' => $household->id,
            'snapshot_id' => $snapshot->id,
            'restored_by' => $request->user()?->id,
            'snapshot_label' => $snapshot->label ?? $snapshot->created_at?->format('d M Y, H:i'),
            'status' => 'pending',
            'mode' => 'replace',
        ]);

        $created = $restore;

        try {
            $restorer->restore($snapshot, $restore, $household, $request->user());

            Inertia::flash('toast', [
                'type' => 'success',
                'message' => 'Snapshot restored. A safety copy of the previous state was saved.',
            ]);
        } catch (Throwable $exception) {
            Inertia::flash('toast', [
                'type' => 'error',
                'message' => 'Restore failed: '.$exception->getMessage(),
            ]);
        } finally {
            $lock->release();
        }

        return back();
    }

    private function authorizeManage(Request $request): void
    {
        abort_unless(
            $this->membership($request)->isAdmin(),
            403,
            'Only household administrators can manage snapshots.',
        );
    }

    private function lock(Household $household): Lock
    {
        return Cache::lock('snapshots:household:'.$household->id, 900);
    }

    /**
     * @return array<string, mixed>
     */
    private function schedulePayload(SnapshotSchedule $schedule, Household $household): array
    {
        return [
            'enabled' => $schedule->enabled,
            'frequency' => $schedule->frequency,
            'run_at' => $schedule->run_at,
            'weekday' => $schedule->weekday,
            'day_of_month' => $schedule->day_of_month,
            'keep_count' => $schedule->keep_count,
            'keep_days' => $schedule->keep_days,
            'last_run_at' => $schedule->last_run_at?->setTimezone($household->timezone)->format('d M Y, H:i'),
            'next_run_at' => $schedule->next_run_at?->setTimezone($household->timezone)->format('d M Y, H:i'),
            'timezone' => $household->timezone,
            'last_result' => $schedule->last_result,
            'consecutive_failures' => $schedule->consecutive_failures,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshotPayload(
        Snapshot $snapshot,
        Household $household,
        ?int $latestId,
        ?int $liveSnapshotId,
    ): array {
        return [
            'id' => $snapshot->id,
            'public_id' => $snapshot->public_id,
            'kind' => $snapshot->kind,
            'label' => $snapshot->label,
            'status' => $snapshot->status,
            'size' => $snapshot->humanSize(),
            'size_bytes' => $snapshot->size_bytes,
            'pinned' => $snapshot->pinned,
            'created_at' => $snapshot->created_at?->setTimezone($household->timezone)->format('d M Y, H:i'),
            'completed_at' => $snapshot->completed_at?->setTimezone($household->timezone)->format('d M Y, H:i'),
            'failure_reason' => $snapshot->failure_reason,
            'is_latest' => $snapshot->id === $latestId,
            'is_live_state' => $snapshot->id === $liveSnapshotId,
            'can_restore' => $snapshot->isCompleted(),
            'download_url' => route('settings.backups.download', ['snapshot' => $snapshot]),
            'tables' => $snapshot->manifest['tables'] ?? [],
            'excluded' => $snapshot->manifest['excluded'] ?? [],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function restorePayload(SnapshotRestore $restore, Household $household): array
    {
        return [
            'id' => $restore->id,
            'status' => $restore->status,
            'snapshot_label' => $restore->snapshot_label,
            'restored_by' => $restore->restoredBy?->name,
            'created_at' => $restore->created_at?->setTimezone($household->timezone)->format('d M Y, H:i'),
            'completed_at' => $restore->completed_at?->setTimezone($household->timezone)->format('d M Y, H:i'),
            'error' => $restore->error,
            'safety_snapshot_public_id' => $restore->safetySnapshot?->public_id,
            'summary' => $restore->summary,
            'can_undo' => $restore->status === 'completed'
                && $restore->safetySnapshot?->isCompleted(),
        ];
    }

    private function humanBytes(int $bytes): string
    {
        $value = (float) $bytes;

        foreach (['B', 'KB', 'MB', 'GB', 'TB'] as $unit) {
            if ($value < 1024) {
                return $unit === 'B'
                    ? (int) $value.' B'
                    : number_format($value, 1).' '.$unit;
            }

            $value /= 1024;
        }

        return number_format($value, 1).' TB';
    }
}
