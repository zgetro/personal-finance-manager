<?php

namespace App\Models;

use App\Enums\AiRequestStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $household_id
 * @property int $ai_connection_id
 * @property int|null $user_id
 * @property AiRequestStatus $status
 * @property string|null $error_category
 * @property string|null $model_used
 * @property int|null $latency_ms
 * @property string $safe_message
 * @property Carbon $tested_at
 */
#[Fillable([
    'household_id', 'ai_connection_id', 'user_id', 'status', 'error_category',
    'model_used', 'latency_ms', 'safe_message', 'tested_at',
])]
class AiConnectionTest extends Model
{
    protected function casts(): array
    {
        return [
            'status' => AiRequestStatus::class,
            'latency_ms' => 'integer',
            'tested_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<AiConnection, $this>
     */
    public function connection(): BelongsTo
    {
        return $this->belongsTo(AiConnection::class, 'ai_connection_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
