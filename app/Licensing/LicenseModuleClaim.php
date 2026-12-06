<?php

namespace App\Licensing;

use App\Enums\LicenseTerm;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Throwable;

final readonly class LicenseModuleClaim
{
    public function __construct(
        public string $key,
        public LicenseTerm $term,
        public ?CarbonImmutable $expiresAt = null,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        $key = $data['key'] ?? null;

        if (! is_string($key) || trim($key) === '') {
            throw LicenseException::malformed('a module entry is missing its key.');
        }

        $term = LicenseTerm::tryFrom((string) ($data['term'] ?? ''));

        if ($term === null) {
            throw LicenseException::malformed("the [{$key}] module has an unknown license term.");
        }

        $expiresAt = null;

        if (isset($data['expires_at']) && $data['expires_at'] !== '') {
            try {
                $expiresAt = CarbonImmutable::parse((string) $data['expires_at']);
            } catch (Throwable) {
                throw LicenseException::malformed("the [{$key}] module has an invalid expiry date.");
            }
        }

        if ($term === LicenseTerm::Fixed && $expiresAt === null) {
            throw LicenseException::malformed("the [{$key}] module is a fixed-term license without an expiry date.");
        }

        return new self($key, $term, $expiresAt);
    }

    /**
     * @return array{key: string, term: string, expires_at?: string}
     */
    public function toArray(): array
    {
        $payload = [
            'key' => $this->key,
            'term' => $this->term->value,
        ];

        if ($this->expiresAt !== null) {
            $payload['expires_at'] = $this->expiresAt->toIso8601String();
        }

        return $payload;
    }

    public function isActiveAt(CarbonInterface $now): bool
    {
        if ($this->term === LicenseTerm::Perpetual) {
            return true;
        }

        return $this->expiresAt !== null && $this->expiresAt->greaterThan($now);
    }
}
