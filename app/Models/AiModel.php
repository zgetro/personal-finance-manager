<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $household_id
 * @property int $ai_connection_id
 * @property string $model_id
 * @property string $display_name
 * @property array<int, string>|null $capabilities
 * @property int|null $context_window
 * @property bool $is_default
 */
#[Fillable([
    'household_id', 'ai_connection_id', 'model_id', 'display_name', 'capabilities',
    'context_window', 'is_default', 'last_seen_at', 'meta',
])]
class AiModel extends Model
{
    protected function casts(): array
    {
        return [
            'capabilities' => 'array',
            'meta' => 'array',
            'context_window' => 'integer',
            'is_default' => 'boolean',
            'last_seen_at' => 'datetime',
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
     * @return HasMany<AiTaskRoute, $this>
     */
    public function taskRoutes(): HasMany
    {
        return $this->hasMany(AiTaskRoute::class);
    }
}
