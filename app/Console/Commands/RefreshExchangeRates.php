<?php

namespace App\Console\Commands;

use App\Services\CurrencyExchange;
use Illuminate\Console\Command;
use Throwable;

class RefreshExchangeRates extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'currency:refresh {--base=USD : Base currency to fetch rates for}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Refresh stored currency exchange rates from the configured provider';

    /**
     * Execute the console command.
     */
    public function handle(CurrencyExchange $exchange): int
    {
        if (! $exchange->isEnabled()) {
            $this->warn('The Multi-Currency Support plugin is disabled. Enable it in Settings → Plugins first.');

            return self::SUCCESS;
        }

        try {
            $rates = $exchange->refresh((string) $this->option('base'));
        } catch (Throwable $exception) {
            report($exception);
            $this->error('Unable to refresh exchange rates: '.$exception->getMessage());

            return self::FAILURE;
        }

        $this->info('Stored '.count($rates).' exchange rate(s) from '.(string) config('plugins.currency_exchange.provider').'.');

        return self::SUCCESS;
    }
}
