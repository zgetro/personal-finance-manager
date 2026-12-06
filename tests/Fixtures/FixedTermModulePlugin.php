<?php

namespace Tests\Fixtures;

class FixedTermModulePlugin extends ModuleFixturePlugin
{
    public function key(): string
    {
        return 'test-fixed';
    }

    public function name(): string
    {
        return 'Fixed-term test module';
    }

    /**
     * @return array{required: bool, term: string, term_days: int}
     */
    public function licensePolicy(): array
    {
        return [
            'required' => true,
            'term' => 'fixed',
            'term_days' => 365,
        ];
    }
}
