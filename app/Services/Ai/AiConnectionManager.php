<?php

namespace App\Services\Ai;

use App\Enums\AiConnectionStatus;
use App\Models\AiConnection;
use App\Models\AiConnectionTest;
use App\Models\AiProvider;
use App\Models\Household;
use App\Models\User;
use Illuminate\Validation\ValidationException;

class AiConnectionManager
{
    public function __construct(
        private readonly AiProviderRegistry $registry,
        private readonly AiConnectionTester $tester,
        private readonly AiAuditLogger $audit,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(Household $household, ?User $user, array $data): AiConnection
    {
        $provider = $this->registry->find($data['provider_key']);

        $apiKey = $this->cleanString($data['api_key'] ?? null);
        $baseUrl = $this->cleanString($data['base_url'] ?? null) ?: $provider->default_base_url;
        $defaultModel = $this->cleanString($data['default_model'] ?? null);

        $connection = AiConnection::create([
            'household_id' => $household->id,
            'ai_provider_id' => $provider->id,
            'name' => $data['name'],
            'base_url' => $baseUrl,
            'api_key' => $apiKey,
            'organisation' => $this->cleanString($data['organisation'] ?? null),
            'default_model' => $defaultModel,
            'timeout_seconds' => (int) ($data['timeout_seconds'] ?? config('ai.default_timeout')),
            'max_retries' => (int) ($data['max_retries'] ?? config('ai.default_max_retries')),
            'capabilities' => $provider->capabilities,
            'is_local' => $provider->is_local,
            'status' => $this->configurationComplete($provider, $baseUrl, $apiKey, $defaultModel)
                ? AiConnectionStatus::NotTested
                : AiConnectionStatus::NotConfigured,
            'is_enabled' => false,
            'secret_rotated_at' => $apiKey ? now() : null,
            'created_by' => $user?->id,
            'updated_by' => $user?->id,
        ]);

        $this->syncDefaultModel($connection, $provider, $defaultModel);

        $this->audit->connectionEvent($household, $user, 'ai.connection.created', $connection, [
            'provider' => $provider->key,
            'local' => $provider->is_local,
            'base_url' => $baseUrl,
        ]);

        return $connection->refresh();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(AiConnection $connection, ?User $user, array $data): AiConnection
    {
        $connection->loadMissing('provider');
        $provider = $connection->provider;
        $old = $connection->only(['name', 'base_url', 'default_model', 'organisation', 'timeout_seconds', 'max_retries']);

        $attributes = [
            'name' => $data['name'] ?? $connection->name,
            'base_url' => $this->cleanString($data['base_url'] ?? null) ?: $provider->default_base_url,
            'organisation' => $this->cleanString($data['organisation'] ?? null),
            'default_model' => $this->cleanString($data['default_model'] ?? null),
            'timeout_seconds' => (int) ($data['timeout_seconds'] ?? $connection->timeout_seconds),
            'max_retries' => (int) ($data['max_retries'] ?? $connection->max_retries),
            'updated_by' => $user?->id,
        ];

        if (array_key_exists('api_key', $data)) {
            $newKey = $this->cleanString($data['api_key']);

            if ($newKey !== null) {
                $attributes['api_key'] = $newKey;
                $attributes['secret_rotated_at'] = now();
            }
        }

        if ((bool) ($data['remove_api_key'] ?? false)) {
            $attributes['api_key'] = null;
            $attributes['secret_rotated_at'] = now();
        }

        $connection->update($attributes);

        $this->syncDefaultModel($connection, $provider, $connection->default_model);

        if ($connection->status === AiConnectionStatus::Connected
            && (($old['base_url'] ?? null) !== $connection->base_url
                || ($old['default_model'] ?? null) !== $connection->default_model
                || array_key_exists('api_key', $attributes))) {
            $connection->update(['status' => AiConnectionStatus::NotTested]);
        }

        if ($connection->status === AiConnectionStatus::NotConfigured
            && $this->configurationComplete($provider, $connection->base_url, $connection->api_key, $connection->default_model)) {
            $connection->update(['status' => AiConnectionStatus::NotTested]);
        }

        $this->audit->connectionEvent($connection->household, $user, 'ai.connection.updated', $connection, [
            'old' => $old,
            'new' => $connection->only(['name', 'base_url', 'default_model', 'organisation', 'timeout_seconds', 'max_retries']),
            'secret_rotated' => array_key_exists('api_key', $attributes) || array_key_exists('remove_api_key', $attributes),
        ]);

        return $connection->refresh();
    }

    public function test(AiConnection $connection, ?User $user): AiConnectionTest
    {
        return $this->tester->test($connection, $user);
    }

    /**
     * @return array<int, array{id: string, display_name: string, capabilities: array<int, string>}>
     */
    public function refreshModels(AiConnection $connection, ?User $user): array
    {
        return $this->tester->discoverModels($connection, $user);
    }

    public function enable(AiConnection $connection, ?User $user): AiConnection
    {
        if ($connection->unlinked_at !== null) {
            throw ValidationException::withMessages(['connection' => 'An unlinked connection cannot be enabled.']);
        }

        $connection->loadMissing('provider');

        if (! $connection->resolvedBaseUrl()) {
            throw ValidationException::withMessages(['connection' => 'Set a base URL before enabling this provider.']);
        }

        if ($connection->provider->requires_api_key && ! $connection->api_key) {
            throw ValidationException::withMessages(['connection' => 'Add an API key before enabling this provider.']);
        }

        if (! $connection->default_model) {
            throw ValidationException::withMessages(['connection' => 'Choose a default model before enabling this provider.']);
        }

        $connection->update([
            'is_enabled' => true,
            'status' => $connection->status === AiConnectionStatus::NotConfigured
                ? AiConnectionStatus::NotTested
                : $connection->status,
            'updated_by' => $user?->id,
        ]);

        $this->audit->connectionEvent($connection->household, $user, 'ai.connection.enabled', $connection);

        return $connection->refresh();
    }

    public function disable(AiConnection $connection, ?User $user): AiConnection
    {
        $connection->update([
            'is_enabled' => false,
            'status' => AiConnectionStatus::Disabled,
            'updated_by' => $user?->id,
        ]);

        $this->audit->connectionEvent($connection->household, $user, 'ai.connection.disabled', $connection);

        return $connection->refresh();
    }

    public function unlink(AiConnection $connection, ?User $user): AiConnection
    {
        $connection->update([
            'is_enabled' => false,
            'status' => AiConnectionStatus::Unlinked,
            'api_key' => null,
            'secret_rotated_at' => now(),
            'unlinked_at' => now(),
            'updated_by' => $user?->id,
        ]);

        $connection->taskRoutes()->update(['is_enabled' => false]);

        $this->audit->connectionEvent($connection->household, $user, 'ai.connection.unlinked', $connection, [
            'historical_records_preserved' => true,
        ]);

        return $connection->refresh();
    }

    private function syncDefaultModel(AiConnection $connection, AiProvider $provider, ?string $defaultModel): void
    {
        if (! $defaultModel) {
            return;
        }

        $connection->models()->updateOrCreate(
            ['model_id' => $defaultModel],
            [
                'household_id' => $connection->household_id,
                'display_name' => $defaultModel,
                'capabilities' => $provider->capabilities,
                'is_default' => true,
                'last_seen_at' => now(),
            ],
        );

        $connection->models()->where('model_id', '!=', $defaultModel)->update(['is_default' => false]);
    }

    private function configurationComplete(AiProvider $provider, ?string $baseUrl, ?string $apiKey, ?string $defaultModel): bool
    {
        if (! $baseUrl || ! $defaultModel) {
            return false;
        }

        return ! $provider->requires_api_key || (bool) $apiKey;
    }

    private function cleanString(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $value = trim($value);

        return $value === '' ? null : $value;
    }
}
