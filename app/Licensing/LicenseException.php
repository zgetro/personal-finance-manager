<?php

namespace App\Licensing;

use App\Enums\LicenseTerm;
use RuntimeException;

class LicenseException extends RuntimeException
{
    public static function notConfigured(): self
    {
        return new self('Licensing is not configured on this installation. Add the vendor public key before activating modules.');
    }

    public static function malformed(string $detail = ''): self
    {
        return new self($detail !== ''
            ? "This activation key is not valid: {$detail}"
            : 'This activation key is not valid.');
    }

    public static function invalidSignature(): self
    {
        return new self('This activation key is not genuine. Copy the complete key from the business portal and try again.');
    }

    public static function keyMismatch(): self
    {
        return new self('This activation key was issued for a different licensing key.');
    }

    public static function wrongHousehold(): self
    {
        return new self('This activation key belongs to a different household.');
    }

    public static function wrongInstall(): self
    {
        return new self('This activation key was issued for a different installation.');
    }

    public static function alreadyUsed(): self
    {
        return new self('This activation key has already been activated by another household.');
    }

    public static function notYetValid(): self
    {
        return new self('This activation key is not valid yet. Check the server clock and try again.');
    }

    public static function replay(): self
    {
        return new self('A newer activation key is already active. The older key cannot replace it.');
    }

    public static function clockRollback(): self
    {
        return new self('The system clock has moved backwards. Correct the server time before activating or verifying a license.');
    }

    public static function noModules(): self
    {
        return new self('This activation key does not contain any modules.');
    }

    public static function expiredModule(string $key): self
    {
        return new self("The [{$key}] module in this activation key has already expired.");
    }

    public static function termTooLong(string $key): self
    {
        return new self("The [{$key}] module in this activation key is valid for longer than its declared license term.");
    }

    public static function policyMismatch(string $key, LicenseTerm $expected, LicenseTerm $actual): self
    {
        return new self("The [{$key}] module is sold as a {$expected->label()} license, but this key declares a {$actual->label()} license.");
    }

    public static function notEntitled(string $key): self
    {
        return new self("The [{$key}] module is not covered by an active license. Activate a valid key from the business portal to enable it.");
    }
}
