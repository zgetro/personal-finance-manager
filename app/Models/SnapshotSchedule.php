<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $household_id
 * @property bool $enabled
 * @property string $frequency
 * @property string $run_at
 * @property int|null $weekday
 * @property int|null $day_of_month
 * @property int $keep_count
 * @property int|null $keep_days
 * @property Carbon|null $last_run_at
 * @property Carbon|null $next_run_at
 * @property string|null $last_result
 * @property int $consecutive_failures
 */
#[Fillable([
    'household_id', 'enabled', 'frequency', 'run_at', 'weekday', 'day_of_month',
    'keep_count', 'keep_days', 'last_run_at', 'next_run_at', 'last_result',
    'consecutive_failures',
])]
class SnapshotSchedule extends Model
{
    protected function casts(): array
    {
        return [
            'enabled' => 'boolean',
            'weekday' => 'integer',
            'day_of_month' => 'integer',
            'keep_count' => 'integer',
            'keep_days' => 'integer',
            'last_run_at' => 'datetime',
            'next_run_at' => 'datetime',
            'consecutive_failures' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Household, $this>
     */
    public function household(): BelongsTo
    {
        return $this->belongsTo(Household::class);
    }
}
