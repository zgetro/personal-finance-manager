<?php

namespace App\Licensing;

use Carbon\CarbonImmutable;
use Throwable;

final readonly class LicenseClaims
{
    /**
     * @param  list<LicenseModuleClaim>  $modules
     */
    public function __construct(
        public int $version,
        public string $keyId,
        public string $licenseId,
        public int $householdId,
        public string $installId,
        public CarbonImmutable $issuedAt,
        public CarbonImmutable $notBefore,
        public array $modules,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        $version = (int) ($data['v'] ?? 1);

        if ($version !== 1) {
            throw LicenseException::malformed('this key uses an unsupported license format.');
        }

        $keyId = self::string($data, 'key_id');
        $licenseId = self::string($data, 'license_id');
        $installId = self::string($data, 'install_id');
        $householdId = (int) ($data['household_id'] ?? 0);

        if ($householdId <= 0) {
            throw LicenseException::malformed('the household reference is missing.');
        }

        $issuedAt = self::date($data, 'issued_at');
        $notBefore = isset($data['not_before']) && $data['not_before'] !== ''
            ? self::date($data, 'not_before')
            : $issuedAt;

        $modules = [];

        foreach ((array) ($data['modules'] ?? []) as $module) {
            if (! is_array($module)) {
                throw LicenseException::malformed('a module entry is malformed.');
            }

            $claim = LicenseModuleClaim::fromArray($module);

            if (isset($modules[$claim->key])) {
                throw LicenseException::malformed("the [{$claim->key}] module appears more than once.");
            }

            $modules[$claim->key] = $claim;
        }

        return new self(
            $version,
            $keyId,
            $licenseId,
            $householdId,
            $installId,
            $issuedAt,
            $notBefore,
            array_values($modules),
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'v' => $this->version,
            'key_id' => $this->keyId,
            'license_id' => $this->licenseId,
            'household_id' => $this->householdId,
            'install_id' => $this->installId,
            'issued_at' => $this->issuedAt->toIso8601String(),
            'not_before' => $this->notBefore->toIso8601String(),
            'modules' => array_map(
                fn (LicenseModuleClaim $module) => $module->toArray(),
                $this->modules,
            ),
        ];
    }

    public function expiresAt(): ?CarbonImmutable
    {
        $expiries = array_filter(
            array_map(fn (LicenseModuleClaim $module) => $module->expiresAt, $this->modules),
            fn (?CarbonImmutable $expiresAt) => $expiresAt !== null,
        );

        if ($expiries === []) {
            return null;
        }

        return max($expiries);
    }

    public function hasModule(string $key): bool
    {
        foreach ($this->modules as $module) {
            if ($module->key === $key) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private static function string(array $data, string $key): string
    {
        $value = $data[$key] ?? null;

        if (! is_string($value) || trim($value) === '') {
            throw LicenseException::malformed("the {$key} field is missing.");
        }

        return $value;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private static function date(array $data, string $key): CarbonImmutable
    {
        try {
            return CarbonImmutable::parse((string) self::string($data, $key));
        } catch (Throwable) {
            throw LicenseException::malformed("the {$key} field is not a valid date.");
        }
    }
}
