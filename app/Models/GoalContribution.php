<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $goal_id
 * @property int $amount_minor
 * @property Carbon $contributed_on
 */
#[Fillable(['goal_id', 'user_id', 'amount_minor', 'contributed_on', 'notes'])]
class GoalContribution extends Model
{
    protected function casts(): array
    {
        return [
            'amount_minor' => 'integer',
            'contributed_on' => 'date',
        ];
    }

    /**
     * @return BelongsTo<Goal, $this>
     */
    public function goal(): BelongsTo
    {
        return $this->belongsTo(Goal::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
