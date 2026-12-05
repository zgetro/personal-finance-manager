<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $plugin_key
 * @property string $key
 * @property string $name
 * @property string|null $provider
 * @property string|null $endpoint
 * @property bool $is_third_party
 * @property bool $is_free
 * @property bool $requires_api_key
 * @property string|null $registration_url
 * @property string|null $docs_url
 * @property string|null $api_key_header
 * @property string|null $api_key_prefix
 * @property string|null $api_key
 * @property Carbon|null $api_key_set_at
 * @property string $status
 * @property string|null $status_message
 * @property Carbon|null $last_checked_at
 */
#[Fillable([
    'plugin_key', 'key', 'name', 'provider', 'endpoint', 'is_third_party', 'is_free',
    'requires_api_key', 'registration_url', 'docs_url', 'api_key_header', 'api_key_prefix',
    'api_key', 'api_key_set_at', 'status', 'status_message', 'last_checked_at',
])]
class PluginDependency extends Model
{
    protected function casts(): array
    {
        return [
            'is_third_party' => 'boolean',
            'is_free' => 'boolean',
            'requires_api_key' => 'boolean',
            'api_key' => 'encrypted',
            'api_key_set_at' => 'datetime',
            'last_checked_at' => 'datetime',
        ];
    }

    /**
     * @return HasMany<ApiUsageLog, $this>
     */
    public function usageLogs(): HasMany
    {
        return $this->hasMany(ApiUsageLog::class, 'dependency_key', 'key')
            ->where('plugin_key', $this->plugin_key);
    }

    public function hasApiKey(): bool
    {
        return filled($this->api_key);
    }

    /**
     * A stable, non-reversible identifier so API usage can be traced to a key
     * without ever storing or displaying the key itself.
     */
    public function apiKeyFingerprint(): ?string
    {
        if (! $this->hasApiKey()) {
            return null;
        }

        return substr(hash('sha256', (string) $this->api_key), 0, 16);
    }

    public function maskedApiKey(): ?string
    {
        if (! $this->hasApiKey()) {
            return null;
        }

        $key = (string) $this->api_key;

        return '••••••••'.substr($key, -4);
    }
}
