<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $public_id
 * @property int $household_id
 * @property int|null $created_by
 * @property string $kind
 * @property string|null $label
 * @property string $status
 * @property string $disk
 * @property string $path
 * @property int $size_bytes
 * @property string|null $checksum
 * @property int $format_version
 * @property string|null $app_version
 * @property array<string, mixed>|null $manifest
 * @property string|null $failure_reason
 * @property bool $pinned
 * @property Carbon|null $started_at
 * @property Carbon|null $completed_at
 */
#[Fillable([
    'public_id', 'household_id', 'created_by', 'kind', 'label', 'status',
    'disk', 'path', 'size_bytes', 'checksum', 'format_version', 'app_version',
    'manifest', 'failure_reason', 'pinned', 'started_at', 'completed_at',
])]
class Snapshot extends Model
{
    protected function casts(): array
    {
        return [
            'size_bytes' => 'integer',
            'format_version' => 'integer',
            'manifest' => 'array',
            'pinned' => 'boolean',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    /**
     * @return BelongsTo<Household, $this>
     */
    public function household(): BelongsTo
    {
        return $this->belongsTo(Household::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return HasMany<SnapshotRestore, $this>
     */
    public function restores(): HasMany
    {
        return $this->hasMany(SnapshotRestore::class, 'snapshot_id');
    }

    public function isCompleted(): bool
    {
        return $this->status === 'completed';
    }

    public function isRunning(): bool
    {
        return in_array($this->status, ['pending', 'running'], true);
    }

    public function humanSize(): string
    {
        $bytes = $this->size_bytes;

        foreach (['B', 'KB', 'MB', 'GB'] as $unit) {
            if ($bytes < 1024) {
                return $unit === 'B' ? $bytes.' B' : number_format($bytes, 1).' '.$unit;
            }

            $bytes /= 1024;
        }

        return number_format($bytes, 1).' TB';
    }
}
