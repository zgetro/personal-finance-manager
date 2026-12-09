<?php

namespace App\Models;

use App\Enums\AiConnectionStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $household_id
 * @property int $ai_provider_id
 * @property string $name
 * @property string|null $base_url
 * @property string|null $api_key
 * @property string|null $organisation
 * @property string|null $default_model
 * @property int $timeout_seconds
 * @property int $max_retries
 * @property array<int, string>|null $capabilities
 * @property bool $is_local
 * @property AiConnectionStatus $status
 * @property bool $is_enabled
 * @property Carbon|null $last_tested_at
 * @property Carbon|null $secret_rotated_at
 * @property Carbon|null $unlinked_at
 */
#[Fillable([
    'household_id', 'ai_provider_id', 'name', 'base_url', 'api_key', 'organisation',
    'default_model', 'timeout_seconds', 'max_retries', 'capabilities', 'is_local',
    'status', 'is_enabled', 'last_tested_at', 'secret_rotated_at', 'unlinked_at',
    'created_by', 'updated_by', 'meta',
])]
#[Hidden(['api_key'])]
class AiConnection extends Model
{
    protected function casts(): array
    {
        return [
            'api_key' => 'encrypted',
            'capabilities' => 'array',
            'meta' => 'array',
            'is_local' => 'boolean',
            'is_enabled' => 'boolean',
            'status' => AiConnectionStatus::class,
            'last_tested_at' => 'datetime',
            'secret_rotated_at' => 'datetime',
            'unlinked_at' => 'datetime',
            'timeout_seconds' => 'integer',
            'max_retries' => 'integer',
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
     * @return BelongsTo<AiProvider, $this>
     */
    public function provider(): BelongsTo
    {
        return $this->belongsTo(AiProvider::class, 'ai_provider_id');
    }

    /**
     * @return HasMany<AiModel, $this>
     */
    public function models(): HasMany
    {
        return $this->hasMany(AiModel::class);
    }

    /**
     * @return HasMany<AiTaskRoute, $this>
     */
    public function taskRoutes(): HasMany
    {
        return $this->hasMany(AiTaskRoute::class);
    }

    /**
     * @return HasMany<AiConnectionTest, $this>
     */
    public function tests(): HasMany
    {
        return $this->hasMany(AiConnectionTest::class);
    }

    /**
     * @return HasOne<AiConnectionTest, $this>
     */
    public function latestTest(): HasOne
    {
        return $this->hasOne(AiConnectionTest::class)->latestOfMany('tested_at');
    }

    /**
     * @return HasMany<AiRequest, $this>
     */
    public function requests(): HasMany
    {
        return $this->hasMany(AiRequest::class);
    }

    /**
     * @param  Builder<AiConnection>  $query
     */
    public function scopeUsable(Builder $query): void
    {
        $query->where('is_enabled', true)
            ->whereNull('unlinked_at')
            ->whereNotIn('status', [
                AiConnectionStatus::Disabled->value,
                AiConnectionStatus::Unlinked->value,
            ]);
    }

    public function isUsable(): bool
    {
        return $this->is_enabled
            && $this->unlinked_at === null
            && ! in_array($this->status, [AiConnectionStatus::Disabled, AiConnectionStatus::Unlinked], true);
    }

    public function resolvedBaseUrl(): ?string
    {
        return $this->base_url ?: $this->provider?->default_base_url;
    }

    /**
     * @return array<int, string>
     */
    public function resolvedCapabilities(): array
    {
        return $this->capabilities ?: ($this->provider?->capabilities ?? []);
    }

    public function maskedApiKey(): ?string
    {
        if (! $this->api_key) {
            return null;
        }

        return '••••••••'.mb_substr($this->api_key, -4);
    }
}
