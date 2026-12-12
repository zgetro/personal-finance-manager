<?php

namespace App\Services\Snapshots;

use App\Models\AuditLog;
use App\Models\Household;
use App\Models\Snapshot;
use App\Models\SnapshotRestore;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;
use ZipArchive;

class SnapshotRestorer
{
    public function __construct(private readonly SnapshotManager $manager) {}

    /**
     * Describe what a restore would replace before anything is written.
     *
     * @return array<string, mixed>
     */
    public function preflight(Snapshot $snapshot, Household $household): array
    {
        $manifest = $snapshot->manifest ?? [];
        $snapshotTables = $manifest['tables'] ?? [];
        $snapshotAt = $snapshot->completed_at ?? $snapshot->created_at;

        $current = [];
        $changes = [];

        foreach (SnapshotSchema::RESTORE_TABLES as $table) {
            $current[$table] = SnapshotSchema::deleteQuery($table, $household)->count();
            $changes[$table] = $snapshotAt === null
                ? 0
                : SnapshotSchema::deleteQuery($table, $household)
                    ->where(function ($query) use ($snapshotAt) {
                        $query->where('created_at', '>', $snapshotAt)
                            ->orWhere('updated_at', '>', $snapshotAt);
                    })
                    ->count();
        }

        $rawUsers = $manifest['users_referenced'] ?? [];
        $referencedUsers = collect(is_array($rawUsers) ? $rawUsers : [])
            ->map(fn ($id) => (int) $id)
            ->filter()
            ->unique()
            ->values();

        $existingUsers = User::query()
            ->whereIn('id', $referencedUsers)
            ->pluck('id');

        $missingUsers = $referencedUsers->diff($existingUsers)->values();

        $stagingRows = DB::table('raw_import_rows')
            ->whereIn('import_batch_id', DB::table('import_batches')->select('id')->where('household_id', $household->id))
            ->count();

        $householdChanges = [];

        foreach (['name', 'country_code', 'currency_code', 'timezone', 'financial_year_start_month'] as $field) {
            $snapshotValue = $manifest['household'][$field] ?? null;

            if ((string) $snapshotValue !== (string) $household->{$field}) {
                $householdChanges[$field] = [
                    'snapshot' => $snapshotValue,
                    'current' => $household->{$field},
                ];
            }
        }

        $disk = Storage::disk($snapshot->disk);
        $fileExists = $disk->exists($snapshot->path);

        return [
            'ready' => $snapshot->isCompleted() && $snapshot->checksum !== null && $fileExists,
            'file_exists' => $fileExists,
            'snapshot' => [
                'public_id' => $snapshot->public_id,
                'label' => $snapshot->label,
                'kind' => $snapshot->kind,
                'created_at' => $snapshot->created_at?->setTimezone($household->timezone)->format('d M Y, H:i'),
                'completed_at' => $snapshot->completed_at?->setTimezone($household->timezone)->format('d M Y, H:i'),
                'size' => $snapshot->humanSize(),
                'checksum' => $snapshot->checksum,
            ],
            'current' => $current,
            'snapshot_counts' => array_intersect_key($snapshotTables, array_flip(SnapshotSchema::RESTORE_TABLES)),
            'changes_since' => $changes,
            'missing_users' => $missingUsers->all(),
            'household_changes' => $householdChanges,
            'staging_rows' => $stagingRows,
            'not_restored' => SnapshotSchema::NOT_RESTORED,
            'excluded' => SnapshotSchema::EXCLUDED,
        ];
    }

    /**
     * Apply a snapshot to the live household. A safety snapshot is taken
     * before the transaction starts, so the restore can always be undone.
     *
     * @return array<string, mixed>
     */
    public function restore(
        Snapshot $snapshot,
        SnapshotRestore $restore,
        Household $household,
        User $actor,
    ): array {
        $restore->update([
            'status' => 'running',
            'started_at' => now(),
        ]);

        $tempPath = null;
        $zip = new ZipArchive;
        $opened = false;

        try {
            $tempPath = $this->copyArchiveToTemp($snapshot);

            if (! hash_equals((string) $snapshot->checksum, (string) hash_file('sha256', $tempPath))) {
                throw new RuntimeException('The snapshot checksum does not match. The archive may be corrupted or tampered with.');
            }

            if ($zip->open($tempPath) !== true) {
                throw new RuntimeException('The snapshot archive could not be opened.');
            }

            $opened = true;

            $manifest = $this->readManifest($zip);
            $this->assertCompatible($manifest, $snapshot, $household);

            $safety = $this->manager->create(
                $household,
                'pre_restore',
                $actor,
                'Before restore · '.($snapshot->created_at?->format('d M Y, H:i') ?? 'snapshot'),
            );

            $restore->update(['safety_snapshot_id' => $safety->id]);

            $summary = DB::transaction(function () use ($zip, $manifest, $household, $actor) {
                return $this->replaceHouseholdData($zip, $manifest, $household, $actor);
            });

            $summary['safety_snapshot'] = $safety->public_id;
            $summary['restored_snapshot'] = $snapshot->public_id;

            $restore->update([
                'status' => 'completed',
                'summary' => $summary,
                'completed_at' => now(),
            ]);

            AuditLog::record($household, $actor, 'snapshot.restored', $snapshot, [], [
                'restore_id' => $restore->id,
                'snapshot' => $snapshot->public_id,
                'safety_snapshot' => $safety->public_id,
                'summary' => $summary,
            ]);

            return $summary;
        } catch (Throwable $exception) {
            report($exception);

            $restore->update([
                'status' => 'failed',
                'error' => $exception->getMessage() !== ''
                    ? $exception->getMessage()
                    : 'The snapshot could not be restored.',
                'completed_at' => now(),
            ]);

            AuditLog::record($household, $actor, 'snapshot.restore_failed', $snapshot, [], [
                'restore_id' => $restore->id,
                'snapshot' => $snapshot->public_id,
                'reason' => $exception->getMessage(),
            ]);

            throw $exception;
        } finally {
            if ($opened) {
                @$zip->close();
            }

            if ($tempPath !== null) {
                @unlink($tempPath);
            }
        }
    }

    private function copyArchiveToTemp(Snapshot $snapshot): string
    {
        $stream = Storage::disk($snapshot->disk)->readStream($snapshot->path);

        if ($stream === null) {
            throw new RuntimeException('The snapshot archive is missing from storage.');
        }

        $temp = tempnam(sys_get_temp_dir(), 'restore_');

        if ($temp === false) {
            fclose($stream);

            throw new RuntimeException('Unable to create a temporary restore file.');
        }

        $output = fopen($temp, 'wb');

        if ($output === false) {
            fclose($stream);
            @unlink($temp);

            throw new RuntimeException('Unable to write the temporary restore file.');
        }

        stream_copy_to_stream($stream, $output);
        fclose($stream);
        fclose($output);

        return $temp;
    }

    /**
     * @return array<string, mixed>
     */
    private function readManifest(ZipArchive $zip): array
    {
        $raw = $zip->getFromName('manifest.json');

        if ($raw === false) {
            throw new RuntimeException('The snapshot archive has no manifest.');
        }

        $manifest = json_decode($raw, true);

        if (! is_array($manifest)) {
            throw new RuntimeException('The snapshot manifest is not valid JSON.');
        }

        return $manifest;
    }

    /**
     * @param  array<string, mixed>  $manifest
     */
    private function assertCompatible(array $manifest, Snapshot $snapshot, Household $household): void
    {
        $format = (int) ($manifest['format'] ?? 0);

        if ($format < 1) {
            throw new RuntimeException('The snapshot format is not recognised.');
        }

        if ($format > (int) config('snapshots.format_version', 1)) {
            throw new RuntimeException('This snapshot was created by a newer version of the application.');
        }

        if ((int) ($manifest['household']['id'] ?? 0) !== $household->id) {
            throw new RuntimeException('This snapshot belongs to a different household.');
        }

        if (($manifest['generator'] ?? null) === null) {
            throw new RuntimeException('The snapshot manifest is incomplete.');
        }

        if ($snapshot->household_id !== $household->id) {
            throw new RuntimeException('This snapshot belongs to a different household.');
        }
    }

    /**
     * @param  array<string, mixed>  $manifest
     * @return array<string, mixed>
     */
    private function replaceHouseholdData(
        ZipArchive $zip,
        array $manifest,
        Household $household,
        User $actor,
    ): array {
        $settings = $manifest['household'] ?? [];

        $household->update([
            'name' => $settings['name'] ?? $household->name,
            'country_code' => $settings['country_code'] ?? $household->country_code,
            'currency_code' => $settings['currency_code'] ?? $household->currency_code,
            'timezone' => $settings['timezone'] ?? $household->timezone,
            'financial_year_start_month' => $settings['financial_year_start_month'] ?? $household->financial_year_start_month,
        ]);

        $stagingRows = SnapshotSchema::deleteQuery('raw_import_rows', $household)->delete();

        foreach (SnapshotSchema::DELETE_ORDER as $table) {
            SnapshotSchema::deleteQuery($table, $household)->delete();
        }

        $existingUsers = array_flip(
            User::query()->pluck('id')->map(fn ($id) => (int) $id)->all(),
        );

        $chunkSize = max(1, (int) config('snapshots.restore_chunk_size', 200));
        $summary = [
            'tables' => [],
            'remapped_user_references' => 0,
            'skipped_rows' => 0,
            'cleared_import_staging_rows' => $stagingRows,
        ];

        foreach (SnapshotSchema::RESTORE_TABLES as $table) {
            $inserted = 0;
            $stream = $zip->getStream('data/'.$table.'.jsonl');

            if ($stream === false) {
                continue;
            }

            $userColumns = SnapshotSchema::userColumnsFor($table);
            $requiredUserColumns = SnapshotSchema::requiredUserColumnsFor($table);
            $deferredColumns = SnapshotSchema::DEFERRED_COLUMNS[$table] ?? [];

            $chunk = [];
            $deferred = [];

            while (($line = fgets($stream)) !== false) {
                $line = trim($line);

                if ($line === '') {
                    continue;
                }

                $row = json_decode($line, true);

                if (! is_array($row)) {
                    fclose($stream);

                    throw new RuntimeException('A row in '.$table.' could not be decoded.');
                }

                $skipRow = false;

                foreach ($deferredColumns as $column) {
                    if (! empty($row[$column])) {
                        $deferred[(int) $row['id']][$column] = $row[$column];
                    }

                    $row[$column] = null;
                }

                foreach ($userColumns as $column) {
                    if (empty($row[$column])) {
                        $row[$column] = null;

                        continue;
                    }

                    if (isset($existingUsers[(int) $row[$column]])) {
                        continue;
                    }

                    if (in_array($column, $requiredUserColumns, true)) {
                        if ($table === 'account_holders') {
                            $skipRow = true;

                            break;
                        }

                        $row[$column] = $actor->id;
                        $summary['remapped_user_references']++;
                    } else {
                        $row[$column] = null;
                    }
                }

                if ($skipRow) {
                    $summary['skipped_rows']++;

                    continue;
                }

                $chunk[] = $row;

                if (count($chunk) >= $chunkSize) {
                    DB::table($table)->insert($chunk);
                    $inserted += count($chunk);
                    $chunk = [];
                }
            }

            fclose($stream);

            if ($chunk !== []) {
                DB::table($table)->insert($chunk);
                $inserted += count($chunk);
            }

            $summary['tables'][$table] = $inserted;

            foreach ($deferred as $id => $values) {
                DB::table($table)->where('id', $id)->update($values);
            }
        }

        return $summary;
    }
}
