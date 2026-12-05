<?php

namespace App\Services;

use App\Models\ExchangeRate;
use App\Models\PluginDependency;
use App\Plugins\PluginManager;
use App\Support\Currencies;
use App\Support\Money;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

class CurrencyExchange
{
    public const PLUGIN_KEY = 'multi-currency';

    public const DEPENDENCY_KEY = 'currency-rates';

    public function __construct(
        protected PluginManager $plugins,
        protected ApiUsageLogger $usage,
    ) {}

    public function isEnabled(): bool
    {
        return $this->plugins->isEnabled(self::PLUGIN_KEY);
    }

    /**
     * Currencies a household can pick from while the plugin is enabled.
     *
     * @return array<int, string>
     */
    public function availableCurrencies(string $baseCurrency): array
    {
        $base = strtoupper($baseCurrency);

        if (! $this->isEnabled()) {
            return [$base];
        }

        $codes = $this->supportedCurrencies();

        if (! in_array($base, $codes, true)) {
            $codes[] = $base;
        }

        return $codes;
    }

    /**
     * Currencies the configured provider can quote, regardless of plugin state.
     *
     * @return array<int, string>
     */
    public function supportedCurrencies(): array
    {
        return array_values(array_intersect(
            Currencies::codes(),
            (array) config('plugins.currency_exchange.supported_currencies', Currencies::codes()),
        ));
    }

    /**
     * @return array<int, array{value: string, label: string}>
     */
    public function currencyOptions(string $baseCurrency): array
    {
        return $this->optionsFor($this->availableCurrencies($baseCurrency));
    }

    /**
     * @return array<int, array{value: string, label: string}>
     */
    public function supportedCurrencyOptions(): array
    {
        return $this->optionsFor($this->supportedCurrencies());
    }

    /**
     * @param  array<int, string>  $codes
     * @return array<int, array{value: string, label: string}>
     */
    protected function optionsFor(array $codes): array
    {
        return array_values(array_filter(
            Currencies::options(),
            fn (array $option) => in_array($option['value'], $codes, true),
        ));
    }

    public function dependency(): PluginDependency
    {
        return $this->plugins->dependency(self::PLUGIN_KEY, self::DEPENDENCY_KEY);
    }

    /**
     * Resolve the exchange rate between two currencies.
     *
     * Returns null when the plugin is disabled or no rate can be resolved.
     */
    public function rate(string $from, string $to): ?float
    {
        $from = strtoupper($from);
        $to = strtoupper($to);

        if ($from === $to) {
            return 1.0;
        }

        if (! $this->isEnabled()) {
            return null;
        }

        $stored = $this->storedRate($from, $to);

        if ($stored !== null && $this->isFresh($stored)) {
            return (float) $stored->rate;
        }

        try {
            $this->refresh($from);
            $stored = $this->storedRate($from, $to);
        } catch (Throwable $exception) {
            report($exception);
        }

        if ($stored !== null) {
            return (float) $stored->rate;
        }

        $reverse = $this->storedRate($to, $from);

        if ($reverse !== null && (float) $reverse->rate > 0) {
            return 1 / (float) $reverse->rate;
        }

        return $this->crossRate($from, $to);
    }

    /**
     * Convert a minor-unit amount between currencies.
     */
    public function convert(int $minor, string $from, string $to): ?int
    {
        $from = strtoupper($from);
        $to = strtoupper($to);

        if ($from === $to) {
            return $minor;
        }

        $rate = $this->rate($from, $to);

        if ($rate === null) {
            return null;
        }

        $value = $minor / (10 ** Money::decimals($from));

        return (int) round($value * $rate * (10 ** Money::decimals($to)));
    }

    /**
     * Fetch and persist the latest rates for a base currency.
     *
     * @return array<string, float>
     */
    public function refresh(string $base = 'USD'): array
    {
        $base = strtoupper($base);

        $dependency = $this->dependency();
        $apiKey = $dependency->api_key;

        if ($dependency->requires_api_key && blank($apiKey)) {
            throw new RuntimeException('An API key is required for the '.$dependency->name.' dependency. Add one in Settings → Plugins.');
        }

        $config = config('plugins.currency_exchange');
        $endpoint = rtrim((string) $config['endpoint'], '/');
        $url = $endpoint;

        if (filled($config['base_path'] ?? null)) {
            $url .= '/'.$base;
        }

        if (filled($config['base_query'] ?? null)) {
            $url .= '?'.$config['base_query'].'='.urlencode($base);
        }

        $request = Http::timeout((int) ($config['timeout'] ?? 8))->acceptJson();

        if (filled($apiKey)) {
            $header = (string) ($dependency->api_key_header ?? $config['api_key']['header'] ?? 'Authorization');
            $prefix = (string) ($dependency->api_key_prefix ?? $config['api_key']['prefix'] ?? '');
            $request = $request->withHeaders([$header => trim($prefix.' '.$apiKey)]);
        }

        $startedAt = microtime(true);

        try {
            $response = $request->get($url);
        } catch (Throwable $exception) {
            $duration = (int) round((microtime(true) - $startedAt) * 1000);
            $this->usage->record(self::PLUGIN_KEY, self::DEPENDENCY_KEY, 'GET', $url, null, false, $duration, $exception->getMessage());

            throw $exception;
        }

        $duration = (int) round((microtime(true) - $startedAt) * 1000);

        if (! $response->successful()) {
            $message = 'Exchange rate provider returned HTTP '.$response->status().'.';
            $this->usage->record(self::PLUGIN_KEY, self::DEPENDENCY_KEY, 'GET', $url, $response->status(), false, $duration, $message);

            throw new RuntimeException($message);
        }

        $payload = $response->json();

        if (! is_array($payload['rates'] ?? null)) {
            $message = 'Exchange rate provider returned an unexpected response.';
            $this->usage->record(self::PLUGIN_KEY, self::DEPENDENCY_KEY, 'GET', $url, $response->status(), false, $duration, $message);

            throw new RuntimeException($message);
        }

        $rates = $payload['rates'];
        $fetchedAt = now();
        $provider = (string) ($config['provider'] ?? 'open.er-api.com');

        foreach (Currencies::codes() as $quote) {
            if (! isset($rates[$quote]) || ! is_numeric($rates[$quote])) {
                continue;
            }

            ExchangeRate::query()->updateOrCreate(
                ['base_currency' => $base, 'quote_currency' => $quote],
                [
                    'rate' => (float) $rates[$quote],
                    'provider' => $provider,
                    'fetched_at' => $fetchedAt,
                ],
            );
        }

        // Drop rows left behind by a previous provider so stale quotes can
        // never be used after switching providers.
        ExchangeRate::query()
            ->where('base_currency', $base)
            ->where('provider', '!=', $provider)
            ->delete();

        $this->usage->record(self::PLUGIN_KEY, self::DEPENDENCY_KEY, 'GET', $url, $response->status(), true, $duration);

        return array_filter(
            $rates,
            fn ($rate, $quote) => in_array($quote, Currencies::codes(), true) && is_numeric($rate),
            ARRAY_FILTER_USE_BOTH,
        );
    }

    /**
     * @return array{status: string, message: string}
     */
    public function probe(): array
    {
        $dependency = $this->dependency();

        if ($dependency->requires_api_key && ! $dependency->hasApiKey()) {
            $message = 'An API key is required for the '.$dependency->name.' dependency.';

            $dependency->update([
                'status' => 'degraded',
                'status_message' => $message,
                'last_checked_at' => now(),
            ]);

            return [
                'status' => 'degraded',
                'message' => $message,
            ];
        }

        $rates = $this->refresh('USD');

        if (count($rates) === 0) {
            $message = 'The provider responded but returned no usable rates.';

            $dependency->update([
                'status' => 'degraded',
                'status_message' => $message,
                'last_checked_at' => now(),
            ]);

            return [
                'status' => 'degraded',
                'message' => $message,
            ];
        }

        return [
            'status' => 'healthy',
            'message' => 'Connected to '.(string) config('plugins.currency_exchange.provider').'. '.count($rates).' rates received.',
        ];
    }

    public function lastUpdatedAt(): ?Carbon
    {
        $latest = ExchangeRate::query()->max('fetched_at');

        return $latest === null ? null : Carbon::parse($latest);
    }

    /**
     * Number of stored currency pairs.
     */
    public function storedPairCount(): int
    {
        return ExchangeRate::query()->count();
    }

    protected function storedRate(string $from, string $to): ?ExchangeRate
    {
        return ExchangeRate::query()
            ->where('base_currency', $from)
            ->where('quote_currency', $to)
            ->first();
    }

    protected function isFresh(ExchangeRate $rate): bool
    {
        $hours = (int) config('plugins.currency_exchange.cache_hours', 12);

        return $rate->fetched_at->greaterThan(now()->subHours($hours));
    }

    /**
     * Derive a cross rate through USD when both legs are stored.
     */
    protected function crossRate(string $from, string $to): ?float
    {
        $fromUsd = $this->storedRate('USD', $from);
        $toUsd = $this->storedRate('USD', $to);

        if ($fromUsd === null || $toUsd === null || (float) $fromUsd->rate <= 0) {
            return null;
        }

        return (float) $toUsd->rate / (float) $fromUsd->rate;
    }
}
