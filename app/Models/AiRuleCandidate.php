<?php

namespace App\Models;

use App\Enums\AiRuleStatus;
use App\Enums\AiTask;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * @property int $id
 * @property int $household_id
 * @property int|null $ai_request_id
 * @property int|null $transaction_id
 * @property AiTask $task
 * @property string $rule_type
 * @property string $title
 * @property array<string, mixed> $condition
 * @property array<string, mixed> $action
 * @property array<string, mixed>|null $scope
 * @property string $rationale
 * @property array<string, mixed>|null $evidence
 * @property int|null $confidence
 * @property AiRuleStatus $status
 * @property int $version
 */
#[Fillable([
    'household_id', 'ai_request_id', 'transaction_id', 'task', 'rule_type', 'title',
    'condition', 'action', 'scope', 'rationale', 'evidence', 'confidence', 'status',
    'version', 'created_by', 'reviewed_by', 'reviewed_at',
])]
class AiRuleCandidate extends Model
{
    protected function casts(): array
    {
        return [
            'task' => AiTask::class,
            'condition' => 'array',
            'action' => 'array',
            'scope' => 'array',
            'evidence' => 'array',
            'confidence' => 'integer',
            'status' => AiRuleStatus::class,
            'version' => 'integer',
            'reviewed_at' => 'datetime',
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
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    /**
     * @return HasMany<AiRuleReview, $this>
     */
    public function reviews(): HasMany
    {
        return $this->hasMany(AiRuleReview::class);
    }

    /**
     * @return HasMany<AiRuleTestRun, $this>
     */
    public function testRuns(): HasMany
    {
        return $this->hasMany(AiRuleTestRun::class);
    }

    /**
     * @return HasOne<AiRule, $this>
     */
    public function publishedRule(): HasOne
    {
        return $this->hasOne(AiRule::class);
    }

    public function latestTestRun(): ?AiRuleTestRun
    {
        return $this->testRuns()->latest('ran_at')->first();
    }

    public function hasPassingTest(): bool
    {
        return $this->testRuns()->where('passed', true)->exists();
    }

    public function contentHash(): string
    {
        return hash('sha256', json_encode([
            'rule_type' => $this->rule_type,
            'title' => $this->title,
            'condition' => $this->condition,
            'action' => $this->action,
            'scope' => $this->scope,
            'version' => $this->version,
        ], JSON_THROW_ON_ERROR));
    }
}
