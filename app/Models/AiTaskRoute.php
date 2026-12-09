<?php

namespace App\Models;

use App\Enums\AiTask;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $household_id
 * @property AiTask $task
 * @property int|null $ai_connection_id
 * @property int|null $ai_model_id
 * @property string|null $model_override
 * @property bool $is_enabled
 * @property int $priority
 */
#[Fillable([
    'household_id', 'task', 'ai_connection_id', 'ai_model_id', 'model_override',
    'is_enabled', 'priority',
])]
class AiTaskRoute extends Model
{
    protected function casts(): array
    {
        return [
            'task' => AiTask::class,
            'is_enabled' => 'boolean',
            'priority' => 'integer',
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
     * @return BelongsTo<AiModel, $this>
     */
    public function model(): BelongsTo
    {
        return $this->belongsTo(AiModel::class, 'ai_model_id');
    }
}
