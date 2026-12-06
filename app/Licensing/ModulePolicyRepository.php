<?php

namespace App\Licensing;

use App\Enums\LicenseTerm;
use App\Plugins\Contracts\Plugin;

class ModulePolicyRepository
{
    /**
     * @return array<string, array{required: bool, term: LicenseTerm, term_days: int|null}>
     */
    public function all(): array
    {
        $policies = [];

        foreach ((array) config('plugins.definitions', []) as $definition) {
            $plugin = app($definition);

            if (! $plugin instanceof Plugin) {
                continue;
            }

            $policy = $plugin->licensePolicy();
            $term = LicenseTerm::from($policy['term']);

            $policies[$plugin->key()] = [
                'required' => $policy['required'],
                'term' => $term,
                'term_days' => isset($policy['term_days']) ? (int) $policy['term_days'] : null,
            ];
        }

        return $policies;
    }

    /**
     * @return array{required: bool, term: LicenseTerm, term_days: int|null}|null
     */
    public function for(string $moduleKey): ?array
    {
        return $this->all()[$moduleKey] ?? null;
    }
}
