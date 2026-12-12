<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $household_id
 * @property int|null $snapshot_id
 * @property int|null $safety_snapshot_id
 * @property int|null $restored_by
 * @property string|null $snapshot_label
 * @property string $status
 * @property string $mode
 * @property array<string, mixed>|null $summary
 * @property string|null $error
 * @property Carbon|null $started_at
 * @property Carbon|null $completed_at
 */
#[Fillable([
    'household_id', 'snapshot_id', 'safety_snapshot_id', 'restored_by',
    'snapshot_label', 'status', 'mode', 'summary', 'error',
    'started_at', 'completed_at',
])]
class SnapshotRestore extends Model
{
    protected function casts(): array
    {
        return [
            'summary' => 'array',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Household, $this>
     */
    public function household(): BelongsTo
    {
        return $this->belongsTo(Household::class);
    }

    /**
     * @return BelongsTo<Snapshot, $this>
     */
    public function snapshot(): BelongsTo
    {
        return $this->belongsTo(Snapshot::class, 'snapshot_id');
    }

    /**
     * @return BelongsTo<Snapshot, $this>
     */
    public function safetySnapshot(): BelongsTo
    {
        return $this->belongsTo(Snapshot::class, 'safety_snapshot_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function restoredBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'restored_by');
    }
}
