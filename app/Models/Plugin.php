<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $key
 * @property string $name
 * @property string|null $description
 * @property string $version
 * @property string|null $provider
 * @property bool $is_third_party
 * @property bool $is_enabled
 * @property string $status
 * @property string|null $status_message
 * @property Carbon|null $last_checked_at
 * @property array<string, mixed>|null $settings
 */
#[Fillable([
    'key', 'name', 'description', 'version', 'provider', 'is_third_party',
    'is_enabled', 'status', 'status_message', 'last_checked_at', 'settings',
])]
class Plugin extends Model
{
    protected function casts(): array
    {
        return [
            'is_third_party' => 'boolean',
            'is_enabled' => 'boolean',
            'last_checked_at' => 'datetime',
            'settings' => 'array',
        ];
    }

    /**
     * @param  Builder<Plugin>  $query
     */
    public function scopeEnabled(Builder $query): void
    {
        $query->where('is_enabled', true);
    }

    public function isHealthy(): bool
    {
        return $this->status === 'healthy';
    }
}
