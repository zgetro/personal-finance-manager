<?php

namespace App\Services\Ai\Adapters;

use App\Enums\AiCapability;
use App\Enums\AiTokenSource;
use App\Models\AiConnection;
use App\Services\Ai\Adapters\Concerns\MapsProviderErrors;
use App\Services\Ai\Contracts\AiAdapter;
use App\Services\Ai\Dto\AiCompletionRequest;
use App\Services\Ai\Dto\AiCompletionResult;
use App\Services\Ai\Dto\AiTestResult;
use App\Services\Ai\Exceptions\AiProviderException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

class AnthropicAdapter implements AiAdapter
{
    use MapsProviderErrors;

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
            return AiTestResult::failure($exception->category, $exception->safeMessage, (int) round((microtime(true) - $started) * 1000));
        }

        return AiTestResult::success($result->model, (int) round((microtime(true) - $started) * 1000), $result->inputTokens, $result->outputTokens);
    }

    public function complete(AiConnection $connection, string $model, AiCompletionRequest $request): AiCompletionResult
    {
        $body = [
            'model' => $model,
            'max_tokens' => $request->maxTokens,
            'temperature' => $request->temperature,
            'messages' => [
                ['role' => 'user', 'content' => $request->json
                    ? $request->prompt."\n\nRespond with a single valid JSON object and nothing else."
                    : $request->prompt],
            ],
        ];

        if ($request->system !== '') {
            $body['system'] = $request->system;
        }

        try {
            $response = Http::withHeaders([
                'x-api-key' => (string) $connection->api_key,
                'anthropic-version' => '2023-06-01',
                'Content-Type' => 'application/json',
                'Accept' => 'application/json',
            ])
                ->timeout($connection->timeout_seconds)
                ->retry(max(1, $connection->max_retries), 200)
                ->post($this->anthropicEndpoint($connection), $body);
        } catch (ConnectionException $exception) {
            $this->connectionFailure($exception);
        }

        if ($response->failed()) {
            $this->responseFailure($response);
        }

        $payload = $this->decode($response);
        $text = data_get($payload, 'content.0.text');

        if (! is_string($text) || trim($text) === '') {
            throw AiProviderException::unsupportedResponse();
        }

        $input = (int) data_get($payload, 'usage.input_tokens', 0);
        $output = (int) data_get($payload, 'usage.output_tokens', 0);

        return new AiCompletionResult(
            text: $text,
            model: (string) (data_get($payload, 'model') ?: $model),
            inputTokens: $input,
            outputTokens: $output,
            tokenSource: ($input + $output) > 0 ? AiTokenSource::ProviderReported : AiTokenSource::Unavailable,
            meta: ['stop_reason' => data_get($payload, 'stop_reason')],
        );
    }

    public function listModels(AiConnection $connection): array
    {
        try {
            $response = Http::withHeaders([
                'x-api-key' => (string) $connection->api_key,
                'anthropic-version' => '2023-06-01',
                'Accept' => 'application/json',
            ])->timeout($connection->timeout_seconds)->get($this->anthropicEndpoint($connection, 'models'));
        } catch (ConnectionException $exception) {
            $this->connectionFailure($exception);
        }

        if ($response->failed()) {
            $this->responseFailure($response);
        }

        $rows = data_get($this->decode($response), 'data', []);

        if (! is_array($rows)) {
            return [];
        }

        return collect($rows)
            ->filter(fn ($row) => is_array($row) && isset($row['id']))
            ->map(fn (array $row) => [
                'id' => (string) $row['id'],
                'display_name' => (string) ($row['display_name'] ?? $row['id']),
                'capabilities' => [AiCapability::Chat->value, AiCapability::StructuredJson->value],
            ])
            ->values()
            ->all();
    }

    private function anthropicEndpoint(AiConnection $connection, string $resource = 'messages'): string
    {
        $base = rtrim((string) $connection->resolvedBaseUrl(), '/');

        if (str_ends_with($base, '/v1')) {
            return $base.'/'.$resource;
        }

        return $base.'/v1/'.$resource;
    }
}
