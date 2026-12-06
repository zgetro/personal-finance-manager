<?php

namespace App\Licensing;

final class LicenseIssuer
{
    public function issue(LicenseClaims $claims, string $privateKeyBase64): string
    {
        return LicenseToken::sign($claims, $privateKeyBase64);
    }
}
