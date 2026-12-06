<?php

namespace App\Console\Commands;

use App\Enums\LicenseTerm;
use App\Licensing\LicenseClaims;
use App\Licensing\LicenseIssuer;
use App\Models\Household;
use App\Models\Installation;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

class IssueLicense extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'license:issue
        {household : Household ID to bind the key to}
        {--module=* : Module key(s) to include}
        {--term=perpetual : perpetual or fixed}
        {--days=365 : Term length in days for fixed modules}
        {--license-id= : Override the generated license ID}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Issue a signed activation key for local testing (never available in production)';

    /**
     * Execute the console command.
     */
    public function handle(LicenseIssuer $issuer): int
    {
        if (app()->isProduction()) {
            $this->error('Activation keys are issued by the central business portal. This helper is disabled in production.');

            return self::FAILURE;
        }

        $privateKey = (string) config('licensing.private_key');

        if ($privateKey === '') {
            $this->error('Set LICENSE_PRIVATE_KEY in .env before issuing a key.');

            return self::FAILURE;
        }

        $household = Household::query()->find($this->argument('household'));

        if ($household === null) {
            $this->error('Household not found.');

            return self::FAILURE;
        }

        $term = LicenseTerm::tryFrom((string) $this->option('term'));

        if ($term === null) {
            $this->error('The term must be "perpetual" or "fixed".');

            return self::FAILURE;
        }

        $modules = array_map(
            fn ($module) => (string) $module,
            (array) $this->option('module'),
        );

        if ($modules === []) {
            $this->error('Pass at least one --module key.');

            return self::FAILURE;
        }

        $expiresAt = $term === LicenseTerm::Fixed
            ? now()->addDays((int) $this->option('days'))->toIso8601String()
            : null;

        $claims = LicenseClaims::fromArray([
            'v' => 1,
            'key_id' => (string) config('licensing.key_id'),
            'license_id' => $this->option('license-id') ?: 'lic_'.Str::uuid(),
            'household_id' => $household->id,
            'install_id' => Installation::current()->uuid,
            'issued_at' => now()->toIso8601String(),
            'not_before' => now()->subMinute()->toIso8601String(),
            'modules' => array_map(fn (string $module) => array_filter([
                'key' => $module,
                'term' => $term->value,
                'expires_at' => $expiresAt,
            ]), $modules),
        ]);

        $this->line($issuer->issue($claims, $privateKey));

        return self::SUCCESS;
    }
}
