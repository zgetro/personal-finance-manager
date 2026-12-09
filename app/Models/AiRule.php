<?php

namespace App\Models;

use App\Enums\AiRuleStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $household_id
 * @property int|null $ai_rule_candidate_id
 * @property string $rule_type
 * @property string $title
 * @property array<string, mixed> $condition
 * @property array<string, mixed> $action
 * @property array<string, mixed>|null $scope
 * @property int $version
 * @property AiRuleStatus $status
 * @property string $content_hash
 * @property int|null $previous_rule_id
 */
#[Fillable([
    'household_id', 'ai_rule_candidate_id', 'rule_type', 'title', 'condition',
    'action', 'scope', 'version', 'status', 'content_hash', 'published_at',
    'published_by', 'previous_rule_id', 'meta',
])]
class AiRule extends Model
{
    protected function casts(): array
    {
        return [
            'condition' => 'array',
            'action' => 'array',
            'scope' => 'array',
            'meta' => 'array',
            'version' => 'integer',
            'status' => AiRuleStatus::class,
            'published_at' => 'datetime',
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
     * @return BelongsTo<AiRuleCandidate, $this>
     */
    public function candidate(): BelongsTo
    {
        return $this->belongsTo(AiRuleCandidate::class, 'ai_rule_candidate_id');
    }

    /**
     * @return BelongsTo<AiRule, $this>
     */
    public function previous(): BelongsTo
    {
        return $this->belongsTo(self::class, 'previous_rule_id');
    }
}
