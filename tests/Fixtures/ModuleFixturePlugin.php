<?php

namespace Tests\Fixtures;

use App\Plugins\Contracts\Plugin;

abstract class ModuleFixturePlugin implements Plugin
{
    public function description(): string
    {
        return 'A licensed module used by the test suite.';
    }

    public function version(): string
    {
        return '1.0.0';
    }

    public function provider(): ?string
    {
        return null;
    }

    public function isThirdParty(): bool
    {
        return false;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function dependencies(): array
    {
        return [];
    }

    /**
     * @return array{status: string, message: string}
     */
    public function healthCheck(): array
    {
        return [
            'status' => 'healthy',
            'message' => 'Fixture module is healthy.',
        ];
    }
}
