<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $key
 * @property string $name
 * @property string $family
 * @property string|null $default_base_url
 * @property bool $requires_api_key
 * @property bool $is_local
 * @property bool $supports_model_discovery
 * @property array<int, string> $capabilities
 * @property bool $is_active
 */
#[Fillable([
    'key', 'name', 'family', 'default_base_url', 'requires_api_key', 'is_local',
    'supports_model_discovery', 'capabilities', 'is_active',
])]
class AiProvider extends Model
{
    protected function casts(): array
    {
        return [
            'requires_api_key' => 'boolean',
            'is_local' => 'boolean',
            'supports_model_discovery' => 'boolean',
            'capabilities' => 'array',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return HasMany<AiConnection, $this>
     */
    public function connections(): HasMany
    {
        return $this->hasMany(AiConnection::class);
    }
}
