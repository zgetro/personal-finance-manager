<?php

namespace App\Models;

use App\Enums\AiRuleDecision;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $ai_rule_candidate_id
 * @property int|null $reviewer_id
 * @property AiRuleDecision $decision
 * @property string|null $reason
 * @property string|null $notes
 * @property int $rule_version
 * @property string|null $content_hash
 * @property Carbon $reviewed_at
 */
#[Fillable([
    'ai_rule_candidate_id', 'reviewer_id', 'decision', 'reason', 'notes',
    'rule_version', 'content_hash', 'reviewed_at',
])]
class AiRuleReview extends Model
{
    protected function casts(): array
    {
        return [
            'decision' => AiRuleDecision::class,
            'rule_version' => 'integer',
            'reviewed_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<AiRuleCandidate, $this>
     */
    public function candidate(): BelongsTo
    {
        return $this->belongsTo(AiRuleCandidate::class, 'ai_rule_candidate_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewer_id');
    }
}
