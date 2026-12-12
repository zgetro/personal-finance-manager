<?php

namespace App\Services\Snapshots;

use App\Models\Household;
use App\Models\Snapshot;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;
use ZipArchive;

class SnapshotExporter
{
    /**
     * Build the archive and mark the snapshot completed.
     *
     * Each table is streamed to a temporary JSONL file so the ledger never
     * has to be loaded into memory. The archive is uploaded to the configured
     * disk only after it is sealed and hashed.
     */
    public function export(Household $household, Snapshot $snapshot): void
    {
        $tempZip = tempnam(sys_get_temp_dir(), 'snapshot_');

        if ($tempZip === false) {
            throw new RuntimeException('Unable to create a temporary snapshot archive.');
        }

        $zip = new ZipArchive;
        $opened = $zip->open($tempZip, ZipArchive::OVERWRITE);

        if ($opened !== true) {
            @unlink($tempZip);

            throw new RuntimeException('Unable to open the snapshot archive for writing.');
        }

        $tempFiles = [];
        $closed = false;

        try {
            $tables = [];
            $checksums = [];
            $userIds = [];

            foreach (SnapshotSchema::EXPORT_TABLES as $table) {
                $temp = tempnam(sys_get_temp_dir(), 'snapshot_table_');

                if ($temp === false) {
                    throw new RuntimeException('Unable to create a temporary table export.');
                }

                $tempFiles[] = $temp;
                $handle = fopen($temp, 'wb');

                if ($handle === false) {
                    throw new RuntimeException('Unable to write the temporary table export.');
                }

                $hash = hash_init('sha256');
                $count = 0;

                foreach (SnapshotSchema::exportQuery($table, $household)->orderBy('id')->cursor() as $row) {
                    $values = (array) $row;
                    $line = json_encode($values, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

                    if ($line === false) {
                        throw new RuntimeException('Unable to encode a row from '.$table.'.');
                    }

                    fwrite($handle, $line."\n");
                    hash_update($hash, $line."\n");

                    foreach (SnapshotSchema::userColumnsFor($table) as $column) {
                        if (! empty($values[$column])) {
                            $userIds[(int) $values[$column]] = true;
                        }
                    }

                    $count++;
                }

                fclose($handle);

                $entry = 'data/'.$table.'.jsonl';
                $zip->addFile($temp, $entry);
                $tables[$table] = $count;
                $checksums[$entry] = hash_final($hash);
            }

            $manifest = [
                'format' => (int) config('snapshots.format_version', 1),
                'generator' => 'backups-snapshots/'.$snapshot->app_version,
                'created_at' => now()->toIso8601String(),
                'household' => $this->householdPayload($household),
                'app' => [
                    'laravel' => app()->version(),
                    'php' => PHP_VERSION,
                ],
                'tables' => $tables,
                'not_restored' => SnapshotSchema::NOT_RESTORED,
                'excluded' => SnapshotSchema::EXCLUDED,
                'users_referenced' => array_keys($userIds),
                'checksums' => $checksums,
            ];

            $zip->addFromString(
                'manifest.json',
                (string) json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES),
            );

            $zip->close();
            $closed = true;

            $checksum = hash_file('sha256', $tempZip);

            if ($checksum === false) {
                throw new RuntimeException('Unable to checksum the snapshot archive.');
            }

            $stream = fopen($tempZip, 'rb');

            if ($stream === false) {
                throw new RuntimeException('Unable to read the snapshot archive.');
            }

            try {
                $written = Storage::disk($snapshot->disk)->writeStream($snapshot->path, $stream);
            } finally {
                fclose($stream);
            }

            if (! $written) {
                throw new RuntimeException('Unable to store the snapshot archive.');
            }

            clearstatcache(true, $tempZip);
            $size = filesize($tempZip);

            $snapshot->update([
                'status' => 'completed',
                'size_bytes' => $size === false ? 0 : $size,
                'checksum' => $checksum,
                'manifest' => $manifest,
                'completed_at' => now(),
            ]);
        } catch (Throwable $exception) {
            if (! $closed) {
                @$zip->close();
            }

            throw $exception;
        } finally {
            foreach ($tempFiles as $temp) {
                @unlink($temp);
            }

            @unlink($tempZip);
        }
    }

    /**
     * @return array{id: int, name: string, country_code: string, currency_code: string, timezone: string, financial_year_start_month: int}
     */
    public function householdPayload(Household $household): array
    {
        return [
            'id' => $household->id,
            'name' => $household->name,
            'country_code' => $household->country_code,
            'currency_code' => $household->currency_code,
            'timezone' => $household->timezone,
            'financial_year_start_month' => $household->financial_year_start_month,
        ];
    }
}
