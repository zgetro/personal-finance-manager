<?php

namespace App\Services\Ai;

use App\Enums\AiCapability;
use App\Enums\AiProviderType;
use App\Enums\AiTokenSource;
use App\Models\AiConnection;
use App\Services\Ai\Dto\AiCompletionRequest;
use App\Services\Ai\Dto\AiCompletionResult;
use App\Services\Ai\Dto\AiTestResult;
use App\Services\Ai\Exceptions\AiProviderException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Laravel\Ai\Ai;
use Laravel\Ai\Exceptions\InsufficientCreditsException;
use Laravel\Ai\Exceptions\InvalidApiKeyException;
use Laravel\Ai\Exceptions\ProviderConnectionException;
use Laravel\Ai\Exceptions\ProviderOverloadedException;
use Laravel\Ai\Exceptions\RateLimitedException;
use Laravel\Ai\Providers\Provider;
use Throwable;

use function Laravel\Ai\agent;

class AiProviderClient
{
    public function complete(AiConnection $connection, string $model, AiCompletionRequest $request): AiCompletionResult
    {
        $connection->loadMissing('provider');

        try {
            $response = agent(instructions: $request->system)
                ->prompt(
                    $request->prompt,
                    provider: $this->provider($connection, $model),
                    model: $model,
                    timeout: $connection->timeout_seconds,
                );
        } catch (Throwable $exception) {
            throw $this->mapException($exception);
        }

        $input = (int) $response->usage->inputTokens;
        $output = (int) $response->usage->outputTokens;

        return new AiCompletionResult(
            text: $response->text,
            model: $response->meta->model ?? $model,
            inputTokens: $input,
            outputTokens: $output,
            tokenSource: $input + $output > 0
                ? AiTokenSource::ProviderReported
                : AiTokenSource::Unavailable,
        );
    }

    public function test(AiConnection $connection, ?string $model): AiTestResult
    {
        $model ??= $connection->default_model;

        if (! $model) {
            return AiTestResult::failure('model_unavailable', 'Choose a default model before testing the connection.');
        }

        $started = microtime(true);

        try {
            $result = $this->complete($connection, $model, new AiCompletionRequest(
                prompt: 'Reply with the single word: ready',
                maxTokens: 16,
                temperature: 0.0,
            ));
        } catch (AiProviderException $exception) {
            return AiTestResult::failure(
                $exception->category,
                $exception->safeMessage,
                (int) round((microtime(true) - $started) * 1000),
            );
        }

        return AiTestResult::success(
            $result->model,
            (int) round((microtime(true) - $started) * 1000),
            $result->inputTokens,
            $result->outputTokens,
        );
    }

    /**
     * @return array<int, array{id: string, display_name: string, capabilities: array<int, string>}>
     */
    public function listModels(AiConnection $connection): array
    {
        $connection->loadMissing('provider');
        $type = AiProviderType::tryFrom((string) $connection->provider?->key);

        try {
            [$response, $rowsKey] = match ($type) {
                AiProviderType::Ollama => [
                    Http::withHeaders($this->headers($connection))->timeout($connection->timeout_seconds)->get($this->endpoint($connection, 'api/tags')),
                    'models',
                ],
                AiProviderType::Anthropic => [
                    Http::withHeaders($this->headers($connection) + [
                        'anthropic-version' => '2023-06-01',
                    ])->timeout($connection->timeout_seconds)->get($this->endpoint($connection, 'models')),
                    'data',
                ],
                AiProviderType::Gemini => [
                    Http::timeout($connection->timeout_seconds)->get($this->geminiModelsEndpoint($connection)),
                    'models',
                ],
                default => [
                    Http::withHeaders($this->headers($connection))->timeout($connection->timeout_seconds)->get($this->endpoint($connection, 'models')),
                    'data',
                ],
            };
        } catch (ConnectionException $exception) {
            throw $this->mapException($exception);
        }

        if ($response->failed()) {
            throw $this->responseFailure($response);
        }

        $rows = data_get($response->json(), $rowsKey, []);

        if (! is_array($rows)) {
            return [];
        }

        return collect($rows)
            ->filter(fn ($row) => is_array($row) && (isset($row['id']) || isset($row['name'])))
            ->map(function (array $row) use ($type): array {
                $id = $type === AiProviderType::Gemini
                    ? str_replace('models/', '', (string) $row['name'])
                    : (string) ($row['id'] ?? $row['name']);

                return [
                    'id' => $id,
                    'display_name' => (string) ($row['display_name'] ?? $row['displayName'] ?? $row['name'] ?? $id),
                    'capabilities' => [AiCapability::Chat->value, AiCapability::StructuredJson->value],
                ];
            })
            ->values()
            ->all();
    }

    public function provider(AiConnection $connection, string $model): Provider
    {
        $connection->loadMissing('provider');
        $type = AiProviderType::tryFrom((string) $connection->provider?->key);

        return Ai::build($this->providerConfiguration($connection, $type, $model));
    }

    /**
     * @return array<string, mixed>
     */
    private function providerConfiguration(AiConnection $connection, ?AiProviderType $type, string $model): array
    {
        $driver = match ($type) {
            AiProviderType::Ollama => 'ollama',
            AiProviderType::Anthropic => 'anthropic',
            AiProviderType::Gemini => 'gemini',
            default => 'openai-compatible',
        };

        $config = [
            'driver' => $driver,
            'key' => (string) ($connection->api_key ?? ''),
            'models' => [
                'text' => ['default' => $model],
            ],
        ];

        if ($url = $this->normalisedBaseUrl($connection, $type)) {
            $config['url'] = $url;
        }

        return $config;
    }

    private function normalisedBaseUrl(AiConnection $connection, ?AiProviderType $type): ?string
    {
        $url = $connection->resolvedBaseUrl();

        if (blank($url)) {
            return null;
        }

        $url = rtrim((string) $url, '/');

        if ($type === AiProviderType::Anthropic && ! str_ends_with($url, '/v1')) {
            $url .= '/v1';
        }

        if ($type === AiProviderType::Gemini && ! preg_match('#/v1(?:beta)?$#', $url)) {
            $url .= '/v1beta';
        }

        return $url;
    }

    private function mapException(Throwable $exception): AiProviderException
    {
        return match (true) {
            $exception instanceof AiProviderException => $exception,
            $exception instanceof RateLimitedException => AiProviderException::rateLimited($exception),
            $exception instanceof ProviderOverloadedException => AiProviderException::endpointUnavailable($exception),
            $exception instanceof InsufficientCreditsException => new AiProviderException(
                'insufficient_credits',
                'The provider account does not have enough credit for this request.',
                false,
                $exception,
            ),
            $exception instanceof InvalidApiKeyException => AiProviderException::authentication($exception),
            $exception instanceof ProviderConnectionException => AiProviderException::endpointUnavailable($exception),
            $exception instanceof ConnectionException => str_contains(strtolower($exception->getMessage()), 'timed out')
                ? AiProviderException::timeout($exception)
                : AiProviderException::endpointUnavailable($exception),
            default => AiProviderException::unknown($exception),
        };
    }

    private function responseFailure(Response $response): AiProviderException
    {
        return match (true) {
            in_array($response->status(), [401, 403], true) => AiProviderException::authentication(),
            $response->status() === 404 => AiProviderException::modelUnavailable(),
            $response->status() === 429 => AiProviderException::rateLimited(),
            $response->status() === 408 => AiProviderException::timeout(),
            default => AiProviderException::unknown(),
        };
    }

    /**
     * @return array<string, string>
     */
    private function headers(AiConnection $connection): array
    {
        $headers = ['Accept' => 'application/json'];

        if ($connection->api_key) {
            $headers['Authorization'] = 'Bearer '.$connection->api_key;
        }

        return $headers;
    }

    private function endpoint(AiConnection $connection, string $path): string
    {
        return rtrim((string) $this->normalisedBaseUrl($connection, AiProviderType::tryFrom((string) $connection->provider?->key)), '/')
            .'/'.ltrim($path, '/');
    }

    private function geminiModelsEndpoint(AiConnection $connection): string
    {
        $base = $this->normalisedBaseUrl($connection, AiProviderType::Gemini);

        return rtrim((string) $base, '/').'/models?key='.urlencode((string) $connection->api_key);
    }
}
