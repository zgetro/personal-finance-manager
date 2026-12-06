<?php

namespace App\Plugins;

use App\Plugins\Contracts\Plugin as PluginContract;
use App\Services\CurrencyExchange;

class CurrencyExchangePlugin implements PluginContract
{
    public function __construct(protected CurrencyExchange $exchange) {}

    public function key(): string
    {
        return CurrencyExchange::PLUGIN_KEY;
    }

    public function name(): string
    {
        return 'Multi-Currency Support';
    }

    public function description(): string
    {
        return 'Lets household members earn and keep accounts in their own currencies while balances, budgets, goals, investments and reports stay accurate in the household base currency.';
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
        $config = config('plugins.currency_exchange');

        return [
            [
                'key' => CurrencyExchange::DEPENDENCY_KEY,
                'name' => 'Currency Exchange Rates',
                'provider' => (string) $config['provider'],
                'endpoint' => (string) $config['endpoint'],
                'is_third_party' => true,
                'is_free' => (bool) $config['is_free'],
                'requires_api_key' => (bool) $config['requires_api_key'],
                'registration_url' => $config['registration_url'] ?? null,
                'docs_url' => $config['docs_url'] ?? null,
                'api_key_header' => $config['api_key']['header'] ?? null,
                'api_key_prefix' => $config['api_key']['prefix'] ?? null,
            ],
        ];
    }

    public function healthCheck(): array
    {
        return $this->exchange->probe();
    }
}
