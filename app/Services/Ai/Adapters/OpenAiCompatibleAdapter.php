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

class OpenAiCompatibleAdapter implements AiAdapter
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

    public function complete(AiConnection $connection, string $model, AiCompletionRequest $request): AiCompletionResult
    {
        $messages = [];

        if ($request->system !== '') {
            $messages[] = ['role' => 'system', 'content' => $request->system];
        }

        $messages[] = ['role' => 'user', 'content' => $request->prompt];

        $body = [
            'model' => $model,
            'messages' => $messages,
            'max_tokens' => $request->maxTokens,
            'temperature' => $request->temperature,
            'stream' => false,
        ];

        if ($request->json) {
            $body['response_format'] = ['type' => 'json_object'];
        }

        try {
            $response = Http::withHeaders($this->baseHeaders($connection))
                ->timeout($connection->timeout_seconds)
                ->retry(max(1, $connection->max_retries), 200)
                ->post($this->endpoint($connection, 'chat/completions'), $body);
        } catch (ConnectionException $exception) {
            $this->connectionFailure($exception);
        }

        if ($response->failed()) {
            $this->responseFailure($response);
        }

        $payload = $this->decode($response);
        $text = data_get($payload, 'choices.0.message.content');

        if (! is_string($text) || trim($text) === '') {
            throw AiProviderException::unsupportedResponse();
        }

        $input = (int) data_get($payload, 'usage.prompt_tokens', 0);
        $output = (int) data_get($payload, 'usage.completion_tokens', 0);

        return new AiCompletionResult(
            text: $text,
            model: (string) (data_get($payload, 'model') ?: $model),
            inputTokens: $input,
            outputTokens: $output,
            tokenSource: ($input + $output) > 0 ? AiTokenSource::ProviderReported : AiTokenSource::Unavailable,
            meta: ['finish_reason' => data_get($payload, 'choices.0.finish_reason')],
        );
    }

    public function listModels(AiConnection $connection): array
    {
        try {
            $response = Http::withHeaders($this->baseHeaders($connection))
                ->timeout($connection->timeout_seconds)
                ->get($this->endpoint($connection, 'models'));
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
                'display_name' => (string) ($row['name'] ?? $row['id']),
                'capabilities' => [AiCapability::Chat->value, AiCapability::StructuredJson->value],
            ])
            ->values()
            ->all();
    }
}
