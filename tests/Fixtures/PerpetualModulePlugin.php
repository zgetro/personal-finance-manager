<?php

namespace Tests\Fixtures;

class PerpetualModulePlugin extends ModuleFixturePlugin
{
    public function key(): string
    {
        return 'test-perpetual';
    }

    public function name(): string
    {
        return 'Perpetual test module';
    }

    /**
     * @return array{required: bool, term: string}
     */
    public function licensePolicy(): array
    {
        return [
            'required' => true,
            'term' => 'perpetual',
        ];
    }
}
