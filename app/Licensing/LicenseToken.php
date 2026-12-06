<?php

namespace App\Licensing;

use JsonException;

final readonly class LicenseToken
{
    private const PREFIX = 'PFL1';

    private function __construct(
        private string $encodedPayload,
        private string $encodedSignature,
        private LicenseClaims $claims,
    ) {}

    public static function fromString(string $token): self
    {
        $token = preg_replace('/\s+/', '', trim($token)) ?? '';
        $parts = explode('.', $token);

        if (count($parts) !== 3 || $parts[0] !== self::PREFIX) {
            throw LicenseException::malformed('the key is not in the expected format.');
        }

        [, $payload, $signature] = $parts;

        $json = self::decode($payload);

        try {
            $data = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw LicenseException::malformed('the key payload could not be read.');
        }

        if (! is_array($data)) {
            throw LicenseException::malformed('the key payload could not be read.');
        }

        return new self($payload, $signature, LicenseClaims::fromArray($data));
    }

    public function claims(): LicenseClaims
    {
        return $this->claims;
    }

    public function verify(string $publicKeyBase64): void
    {
        $publicKey = self::decodeKey($publicKeyBase64, SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES);
        $signature = self::decode($this->encodedSignature);

        if ($signature === '' || strlen($signature) !== SODIUM_CRYPTO_SIGN_BYTES) {
            throw LicenseException::invalidSignature();
        }

        $message = self::PREFIX.'.'.$this->encodedPayload;

        if (! sodium_crypto_sign_verify_detached($signature, $message, $publicKey)) {
            throw LicenseException::invalidSignature();
        }
    }

    public static function sign(LicenseClaims $claims, string $privateKeyBase64): string
    {
        $secretKey = self::decodeKey($privateKeyBase64, SODIUM_CRYPTO_SIGN_SECRETKEYBYTES);

        try {
            $json = json_encode($claims->toArray(), JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw LicenseException::malformed('the key payload could not be encoded.');
        }

        $payload = self::encode($json);
        $signature = sodium_crypto_sign_detached(self::PREFIX.'.'.$payload, $secretKey);

        return self::PREFIX.'.'.$payload.'.'.self::encode($signature);
    }

    private static function encode(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }

    private static function decode(string $value): string
    {
        $value = strtr($value, '-_', '+/');
        $value .= str_repeat('=', (4 - strlen($value) % 4) % 4);

        $decoded = base64_decode($value, true);

        if ($decoded === false) {
            throw LicenseException::malformed('the key contains invalid characters.');
        }

        return $decoded;
    }

    /**
     * @return non-empty-string
     */
    private static function decodeKey(string $value, int $expectedBytes): string
    {
        $decoded = self::decode(trim($value));

        if ($decoded === '' || strlen($decoded) !== $expectedBytes) {
            throw LicenseException::malformed('the signing key is not configured correctly.');
        }

        return $decoded;
    }
}
