<?php

use App\Plugins\AssetsNetWorthPlugin;
use App\Plugins\BackupSnapshotPlugin;
use App\Plugins\CurrencyExchangePlugin;

return [

    /*
    |--------------------------------------------------------------------------
    | Registered plugins
    |--------------------------------------------------------------------------
    |
    | Add plugin classes here to make them available in the plugin manager
    | and the Settings → Plugins screen. Every plugin is disabled by
    | default and can be toggled on or off by a household admin.
    |
    */

    'definitions' => [
        CurrencyExchangePlugin::class,
        AssetsNetWorthPlugin::class,
        BackupSnapshotPlugin::class,
    ],

    /*
    |--------------------------------------------------------------------------
    | Multi-Currency Support → Currency Exchange Rates dependency
    |--------------------------------------------------------------------------
    |
    | The exchange-rate provider is a third-party dependency of the plugin.
    | Free providers need no credentials; future paid providers can require
    | an API key, which is stored encrypted and tracked in the usage log.
    |
    */

    'currency_exchange' => [
        'provider' => 'frankfurter.dev (ECB reference rates)',
        'endpoint' => 'https://api.frankfurter.dev/v1/latest',
        'base_query' => 'from',
        'cache_hours' => 12,
        'timeout' => 8,
        'is_free' => true,
        'requires_api_key' => false,
        'supported_currencies' => ['INR', 'USD', 'GBP', 'EUR', 'SGD', 'AUD', 'CAD'],
        'registration_url' => null,
        'docs_url' => 'https://frankfurter.dev/',
        'api_key' => [
            'header' => 'Authorization',
            'prefix' => 'Bearer',
        ],
    ],

];
