<?php

namespace App\Plugins;

use App\Models\Snapshot;
use App\Plugins\Contracts\Plugin as PluginContract;
use Illuminate\Support\Facades\Storage;
use Throwable;

class BackupSnapshotPlugin implements PluginContract
{
    public const KEY = 'backups-snapshots';

    public const VERSION = '1.0.0';

    public function key(): string
    {
        return self::KEY;
    }

    public function name(): string
    {
        return 'Backups & Snapshots';
    }

    public function description(): string
    {
        return 'Capture scheduled or on-demand snapshots of this household and restore earlier data with a safety copy.';
    }

    public function version(): string
    {
        return self::VERSION;
    }

    public function provider(): ?string
    {
        return null;
    }

    public function isThirdParty(): bool
    {
        return false;
    }

    public function licensePolicy(): array
    {
        return [
            'required' => false,
            'term' => 'perpetual',
        ];
    }

    public function dependencies(): array
    {
        return [];
    }

    public function healthCheck(): array
    {
        if (! class_exists(\ZipArchive::class)) {
            return [
                'status' => 'unavailable',
                'message' => 'The PHP zip extension (ext-zip) is required to create and restore snapshots.',
            ];
        }

        $disk = (string) config('snapshots.disk', 'local');
        $probe = trim((string) config('snapshots.path', 'snapshots'), '/').'/.health';

        try {
            $filesystem = Storage::disk($disk);
            $filesystem->put($probe, (string) now()->getTimestamp());
            $filesystem->delete($probe);
        } catch (Throwable $exception) {
            report($exception);

            return [
                'status' => 'unavailable',
                'message' => 'Snapshot storage is not writable: '.$exception->getMessage(),
            ];
        }

        $recentFailures = Snapshot::query()
            ->where('kind', 'scheduled')
            ->where('status', 'failed')
            ->where('created_at', '>=', now()->subDay())
            ->count();

        if ($recentFailures > 0) {
            return [
                'status' => 'degraded',
                'message' => $recentFailures.' scheduled snapshot(s) failed in the last 24 hours.',
            ];
        }

        return [
            'status' => 'healthy',
            'message' => 'Snapshots are stored privately on the "'.$disk.'" disk.',
        ];
    }
}
