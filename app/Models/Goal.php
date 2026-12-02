<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $household_id
 * @property int|null $member_id
 * @property string $name
 * @property int $target_amount_minor
 * @property string $currency_code
 * @property Carbon $start_date
 * @property Carbon|null $target_date
 * @property string $status
 */
#[Fillable([
    'household_id', 'member_id', 'name', 'description', 'target_amount_minor',
    'currency_code', 'start_date', 'target_date', 'priority', 'status',
])]
class Goal extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'target_amount_minor' => 'integer',
            'start_date' => 'date',
            'target_date' => 'date',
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
     * @return BelongsTo<User, $this>
     */
    public function member(): BelongsTo
    {
        return $this->belongsTo(User::class, 'member_id');
    }

    /**
     * @return HasMany<GoalContribution, $this>
     */
    public function contributions(): HasMany
    {
        return $this->hasMany(GoalContribution::class);
    }

    public function contributedMinor(): int
    {
        return (int) $this->contributions()->sum('amount_minor');
    }

    public function progressPercent(): int
    {
        if ($this->target_amount_minor <= 0) {
            return 0;
        }

        return (int) min(100, round($this->contributedMinor() / $this->target_amount_minor * 100));
    }

    public function remainingMinor(): int
    {
        return max(0, $this->target_amount_minor - $this->contributedMinor());
    }
}
