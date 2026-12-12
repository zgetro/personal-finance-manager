<?php

namespace App\Plugins;

use App\Plugins\Contracts\Plugin as PluginContract;

class AssetsNetWorthPlugin implements PluginContract
{
    public const KEY = 'assets-net-worth';

    public function key(): string
    {
        return self::KEY;
    }

    public function name(): string
    {
        return 'Assets & Net Worth';
    }

    public function description(): string
    {
        return 'Register personal, family and business assets, track ownership and dated valuations, and roll approved values into net worth.';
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

    public function licensePolicy(): array
    {
        return [
            'required' => false,
            'term' => 'perpetual',
        ];
    }

    public function dependencies(): array
    {
        return [];
    }

    public function healthCheck(): array
    {
        return [
            'status' => 'healthy',
            'message' => 'Assets & Net Worth runs entirely inside this application.',
        ];
    }
}
