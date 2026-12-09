<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $ai_rule_candidate_id
 * @property int|null $user_id
 * @property int $sample_count
 * @property int $matched_count
 * @property bool $passed
 * @property array<string, mixed>|null $result
 * @property Carbon $ran_at
 */
#[Fillable([
    'ai_rule_candidate_id', 'user_id', 'sample_count', 'matched_count', 'passed',
    'result', 'ran_at',
])]
class AiRuleTestRun extends Model
{
    protected function casts(): array
    {
        return [
            'sample_count' => 'integer',
            'matched_count' => 'integer',
            'passed' => 'boolean',
            'result' => 'array',
            'ran_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<AiRuleCandidate, $this>
     */
    public function candidate(): BelongsTo
    {
        return $this->belongsTo(AiRuleCandidate::class, 'ai_rule_candidate_id');
    }
}
