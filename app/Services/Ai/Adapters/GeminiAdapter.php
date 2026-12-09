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

class GeminiAdapter implements AiAdapter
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
            'contents' => [
                ['role' => 'user', 'parts' => [['text' => $request->prompt]]],
            ],
            'generationConfig' => [
                'temperature' => $request->temperature,
                'maxOutputTokens' => $request->maxTokens,
            ],
        ];

        if ($request->system !== '') {
            $body['systemInstruction'] = ['parts' => [['text' => $request->system]]];
        }

        if ($request->json) {
            $body['generationConfig']['responseMimeType'] = 'application/json';
        }

        try {
            $response = Http::withHeaders(['Content-Type' => 'application/json', 'Accept' => 'application/json'])
                ->timeout($connection->timeout_seconds)
                ->retry(max(1, $connection->max_retries), 200)
                ->post($this->geminiEndpoint($connection, $model), $body);
        } catch (ConnectionException $exception) {
            $this->connectionFailure($exception);
        }

        if ($response->failed()) {
            $this->responseFailure($response);
        }

        $payload = $this->decode($response);
        $parts = data_get($payload, 'candidates.0.content.parts', []);
        $text = is_array($parts)
            ? collect($parts)->pluck('text')->filter()->implode("\n")
            : '';

        if (trim($text) === '') {
            throw AiProviderException::unsupportedResponse();
        }

        $input = (int) data_get($payload, 'usageMetadata.promptTokenCount', 0);
        $output = (int) data_get($payload, 'usageMetadata.candidatesTokenCount', 0);

        return new AiCompletionResult(
            text: $text,
            model: (string) (data_get($payload, 'modelVersion') ?: $model),
            inputTokens: $input,
            outputTokens: $output,
            tokenSource: ($input + $output) > 0 ? AiTokenSource::ProviderReported : AiTokenSource::Unavailable,
            meta: ['finish_reason' => data_get($payload, 'candidates.0.finishReason')],
        );
    }

    public function listModels(AiConnection $connection): array
    {
        try {
            $response = Http::timeout($connection->timeout_seconds)
                ->get($this->geminiEndpoint($connection, '', true));
        } catch (ConnectionException $exception) {
            $this->connectionFailure($exception);
        }

        if ($response->failed()) {
            $this->responseFailure($response);
        }

        $rows = data_get($this->decode($response), 'models', []);

        if (! is_array($rows)) {
            return [];
        }

        return collect($rows)
            ->filter(fn ($row) => is_array($row) && isset($row['name']))
            ->map(fn (array $row) => [
                'id' => str_replace('models/', '', (string) $row['name']),
                'display_name' => (string) ($row['displayName'] ?? $row['name']),
                'capabilities' => [AiCapability::Chat->value, AiCapability::StructuredJson->value],
            ])
            ->values()
            ->all();
    }

    private function geminiEndpoint(AiConnection $connection, string $model, bool $list = false): string
    {
        $base = rtrim((string) $connection->resolvedBaseUrl(), '/');

        if (! str_contains($base, '/v1beta') && ! str_contains($base, '/v1')) {
            $base .= '/v1beta';
        }

        $path = $list
            ? $base.'/models'
            : $base.'/models/'.$model.':generateContent';

        return $path.'?key='.urlencode((string) $connection->api_key);
    }
}
