<?php

namespace App\Models;

use App\Enums\AiRequestStatus;
use App\Enums\AiTask;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $household_id
 * @property int|null $user_id
 * @property AiTask $task
 * @property int|null $ai_connection_id
 * @property int|null $ai_model_id
 * @property string|null $requested_provider
 * @property string|null $requested_model
 * @property string|null $actual_provider
 * @property string|null $actual_model
 * @property AiRequestStatus $status
 * @property string|null $error_category
 * @property string|null $error_message
 * @property int|null $duration_ms
 * @property string|null $policy_version
 * @property string|null $policy_decision
 * @property string|null $payload_fingerprint
 * @property array<string, mixed>|null $payload
 * @property string|null $system_prompt
 * @property array<string, mixed>|null $result
 * @property Carbon|null $queued_at
 * @property Carbon|null $started_at
 * @property int $attempts
 * @property bool $fallback_used
 * @property Carbon|null $completed_at
 */
#[Fillable([
    'household_id', 'user_id', 'task', 'ai_connection_id', 'ai_model_id',
    'requested_provider', 'requested_model', 'actual_provider', 'actual_model',
    'status', 'error_category', 'error_message', 'duration_ms', 'policy_version',
    'policy_decision', 'payload_fingerprint', 'payload', 'system_prompt', 'result',
    'queued_at', 'started_at', 'attempts', 'fallback_used', 'completed_at',
])]
class AiRequest extends Model
{
    protected function casts(): array
    {
        return [
            'task' => AiTask::class,
            'status' => AiRequestStatus::class,
            'duration_ms' => 'integer',
            'fallback_used' => 'boolean',
            'payload' => 'array',
            'result' => 'array',
            'attempts' => 'integer',
            'queued_at' => 'datetime',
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
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<AiConnection, $this>
     */
    public function connection(): BelongsTo
    {
        return $this->belongsTo(AiConnection::class, 'ai_connection_id');
    }

    /**
     * @return BelongsTo<AiModel, $this>
     */
    public function model(): BelongsTo
    {
        return $this->belongsTo(AiModel::class, 'ai_model_id');
    }

    /**
     * @return HasOne<AiUsageRecord, $this>
     */
    public function usage(): HasOne
    {
        return $this->hasOne(AiUsageRecord::class);
    }
}
