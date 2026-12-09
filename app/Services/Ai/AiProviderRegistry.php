<?php

namespace App\Services\Ai;

use App\Models\AiProvider;
use Illuminate\Support\Collection;

class AiProviderRegistry
{
    private bool $synced = false;

    /**
     * @return Collection<int, AiProvider>
     */
    public function all(): Collection
    {
        $this->sync();

        return AiProvider::query()->where('is_active', true)->orderBy('name')->get();
    }

    public function find(string $key): AiProvider
    {
        $this->sync();

        return AiProvider::query()->where('key', $key)->firstOrFail();
    }

    private function sync(): void
    {
        if ($this->synced) {
            return;
        }

        foreach (config('ai.catalog', []) as $key => $definition) {
            AiProvider::query()->updateOrCreate(
                ['key' => $key],
                [
                    'name' => $definition['name'],
                    'family' => $definition['family'],
                    'default_base_url' => $definition['base_url'],
                    'requires_api_key' => $definition['requires_api_key'],
                    'is_local' => $definition['is_local'],
                    'supports_model_discovery' => $definition['supports_model_discovery'],
                    'capabilities' => $definition['capabilities'],
                    'is_active' => true,
                ],
            );
        }

        $this->synced = true;
    }
}
