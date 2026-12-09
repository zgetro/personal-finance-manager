<?php

namespace App\Services\Ai\Exceptions;

use RuntimeException;

class AiProviderException extends RuntimeException
{
    public function __construct(
        public readonly string $category,
        public readonly string $safeMessage,
        public readonly bool $retryable = false,
        ?\Throwable $previous = null,
    ) {
        parent::__construct($safeMessage, 0, $previous);
    }

    public static function authentication(?\Throwable $previous = null): self
    {
        return new self('authentication', 'Authentication was rejected. Check the API key and try again.', false, $previous);
    }

    public static function endpointUnavailable(?\Throwable $previous = null): self
    {
        return new self('endpoint_unavailable', 'The endpoint could not be reached. Check the base URL and that the service is running.', true, $previous);
    }

    public static function modelUnavailable(?\Throwable $previous = null): self
    {
        return new self('model_unavailable', 'The configured model is unavailable on this endpoint.', false, $previous);
    }

    public static function timeout(?\Throwable $previous = null): self
    {
        return new self('timeout', 'The provider did not respond in time.', true, $previous);
    }

    public static function rateLimited(?\Throwable $previous = null): self
    {
        return new self('rate_limit', 'The provider rate limit was reached. Try again shortly.', true, $previous);
    }

    public static function unsupportedResponse(?\Throwable $previous = null): self
    {
        return new self('unsupported_response', 'The provider returned an unsupported response.', false, $previous);
    }

    public static function unknown(?\Throwable $previous = null): self
    {
        return new self('unknown', 'The provider returned an error. Check the connection settings.', false, $previous);
    }
}
