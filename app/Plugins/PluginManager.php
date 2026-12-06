<?php

namespace App\Plugins;

use App\Licensing\LicenseManager;
use App\Models\Household;
use App\Models\Plugin as PluginModel;
use App\Models\PluginDependency;
use App\Plugins\Contracts\Plugin as PluginContract;
use Illuminate\Support\Collection;
use Throwable;

class PluginManager
{
    public function __construct(private readonly LicenseManager $licenses) {}

    /**
     * @return array<int, PluginContract>
     */
    public function definitions(): array
    {
        return array_map(
            fn (string $plugin) => app($plugin),
            config('plugins.definitions', []),
        );
    }

    /**
     * @return Collection<int, PluginModel>
     */
    public function all(): Collection
    {
        return collect($this->definitions())
            ->map(fn (PluginContract $definition) => $this->record($definition))
            ->values();
    }

    public function find(string $key): ?PluginContract
    {
        foreach ($this->definitions() as $definition) {
            if ($definition->key() === $key) {
                return $definition;
            }
        }

        return null;
    }

    public function record(PluginContract $definition): PluginModel
    {
        $plugin = PluginModel::query()->firstOrCreate(
            ['key' => $definition->key()],
            [
                'name' => $definition->name(),
                'description' => $definition->description(),
                'version' => $definition->version(),
                'provider' => $definition->provider(),
                'is_third_party' => $definition->isThirdParty(),
                'is_enabled' => false,
                'status' => 'unknown',
            ],
        );

        $metadata = [
            'name' => $definition->name(),
            'description' => $definition->description(),
            'version' => $definition->version(),
            'provider' => $definition->provider(),
            'is_third_party' => $definition->isThirdParty(),
        ];

        $plugin->fill($metadata);

        if ($plugin->isDirty()) {
            $plugin->save();
        }

        return $plugin;
    }

    /**
     * Synchronise the declared third-party dependencies for a plugin.
     *
     * @return Collection<int, PluginDependency>
     */
    public function dependencies(string $pluginKey): Collection
    {
        $definition = $this->find($pluginKey);

        abort_if($definition === null, 404);

        return collect($definition->dependencies())
            ->map(function (array $dependency) use ($definition) {
                $record = PluginDependency::query()->firstOrCreate(
                    ['plugin_key' => $definition->key(), 'key' => $dependency['key']],
                    [
                        'name' => $dependency['name'],
                        'provider' => $dependency['provider'],
                        'endpoint' => $dependency['endpoint'],
                        'is_third_party' => $dependency['is_third_party'],
                        'is_free' => $dependency['is_free'],
                        'requires_api_key' => $dependency['requires_api_key'],
                        'registration_url' => $dependency['registration_url'] ?? null,
                        'docs_url' => $dependency['docs_url'] ?? null,
                        'api_key_header' => $dependency['api_key_header'] ?? null,
                        'api_key_prefix' => $dependency['api_key_prefix'] ?? null,
                        'status' => 'unknown',
                    ],
                );

                $record->fill([
                    'name' => $dependency['name'],
                    'provider' => $dependency['provider'],
                    'endpoint' => $dependency['endpoint'],
                    'is_third_party' => $dependency['is_third_party'],
                    'is_free' => $dependency['is_free'],
                    'requires_api_key' => $dependency['requires_api_key'],
                    'registration_url' => $dependency['registration_url'] ?? null,
                    'docs_url' => $dependency['docs_url'] ?? null,
                    'api_key_header' => $dependency['api_key_header'] ?? null,
                    'api_key_prefix' => $dependency['api_key_prefix'] ?? null,
                ]);

                if ($record->isDirty()) {
                    $record->save();
                }

                return $record;
            })
            ->values();
    }

    public function dependency(string $pluginKey, string $dependencyKey): PluginDependency
    {
        $dependency = $this->dependencies($pluginKey)
            ->firstWhere('key', $dependencyKey);

        abort_if($dependency === null, 404);

        return $dependency;
    }

    public function saveDependencyKey(string $pluginKey, string $dependencyKey, ?string $apiKey): PluginDependency
    {
        $dependency = $this->dependency($pluginKey, $dependencyKey);

        $apiKey = trim((string) $apiKey);

        $dependency->update([
            'api_key' => $apiKey === '' ? null : $apiKey,
            'api_key_set_at' => $apiKey === '' ? null : now(),
        ]);

        return $dependency;
    }

    public function clearDependencyKey(string $pluginKey, string $dependencyKey): PluginDependency
    {
        return $this->saveDependencyKey($pluginKey, $dependencyKey, null);
    }

    public function isEnabled(string $key): bool
    {
        return (bool) PluginModel::query()
            ->where('key', $key)
            ->value('is_enabled');
    }

    public function setEnabled(string $key, bool $enabled, ?Household $household = null): PluginModel
    {
        $definition = $this->find($key);

        abort_if($definition === null, 404);

        if ($enabled) {
            $this->licenses->assertModuleActive($household, $key);
        }

        $plugin = $this->record($definition);
        $plugin->update([
            'is_enabled' => $enabled,
            'status' => $enabled ? 'unknown' : 'disabled',
            'status_message' => $enabled ? 'Not checked yet.' : 'Plugin disabled.',
            'last_checked_at' => $enabled ? null : now(),
        ]);

        $this->dependencies($key)->each(function (PluginDependency $dependency) use ($enabled) {
            $dependency->update([
                'status' => $enabled ? 'unknown' : 'disabled',
                'status_message' => $enabled ? 'Not checked yet.' : 'Plugin disabled.',
                'last_checked_at' => $enabled ? null : now(),
            ]);
        });

        return $plugin->refresh();
    }

    public function check(string $key): PluginModel
    {
        $definition = $this->find($key);

        abort_if($definition === null, 404);

        $plugin = $this->record($definition);

        if (! $plugin->is_enabled) {
            $plugin->update([
                'status' => 'disabled',
                'status_message' => 'Enable the plugin to run a status check.',
                'last_checked_at' => now(),
            ]);

            return $plugin;
        }

        try {
            $result = $definition->healthCheck();
        } catch (Throwable $exception) {
            report($exception);

            $result = [
                'status' => 'unavailable',
                'message' => $exception->getMessage() !== ''
                    ? $exception->getMessage()
                    : 'The third-party service could not be reached.',
            ];
        }

        $plugin->update([
            'status' => $result['status'],
            'status_message' => $result['message'],
            'last_checked_at' => now(),
        ]);

        return $plugin;
    }
}
