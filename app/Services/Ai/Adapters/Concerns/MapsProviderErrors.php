<?php

namespace App\Services\Ai\Adapters\Concerns;

use App\Models\AiConnection;
use App\Services\Ai\Exceptions\AiProviderException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;

trait MapsProviderErrors
{
    protected function endpoint(AiConnection $connection, string $path): string
    {
        $base = rtrim((string) $connection->resolvedBaseUrl(), '/');

        return $base.'/'.ltrim($path, '/');
    }

    protected function connectionFailure(ConnectionException $exception): never
    {
        $message = strtolower($exception->getMessage());

        if (str_contains($message, 'timed out') || str_contains($message, 'timeout')) {
            throw AiProviderException::timeout($exception);
        }

        throw AiProviderException::endpointUnavailable($exception);
    }

    protected function responseFailure(Response $response): never
    {
        throw match (true) {
            in_array($response->status(), [401, 403], true) => AiProviderException::authentication(),
            $response->status() === 404 => AiProviderException::modelUnavailable(),
            $response->status() === 429 => AiProviderException::rateLimited(),
            $response->status() === 408 => AiProviderException::timeout(),
            default => AiProviderException::unknown(),
        };
    }

    /**
     * @return array<string, mixed>
     */
    protected function decode(Response $response): array
    {
        $decoded = $response->json();

        if (! is_array($decoded)) {
            throw AiProviderException::unsupportedResponse();
        }

        return $decoded;
    }

    /**
     * @return array<string, string>
     */
    protected function baseHeaders(AiConnection $connection): array
    {
        $headers = [
            'Accept' => 'application/json',
            'Content-Type' => 'application/json',
        ];

        if ($connection->api_key) {
            $headers['Authorization'] = 'Bearer '.$connection->api_key;
        }

        if ($connection->organisation) {
            $headers['OpenAI-Organization'] = $connection->organisation;
        }

        return $headers;
    }
}
