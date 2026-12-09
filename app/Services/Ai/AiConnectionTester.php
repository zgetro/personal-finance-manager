<?php

namespace App\Services\Ai;

use App\Enums\AiConnectionStatus;
use App\Enums\AiRequestStatus;
use App\Enums\AiTask;
use App\Enums\AiTokenSource;
use App\Models\AiConnection;
use App\Models\AiConnectionTest;
use App\Models\User;
use App\Services\Ai\Dto\AiCompletionResult;
use App\Services\Ai\Exceptions\AiProviderException;
use Illuminate\Validation\ValidationException;

class AiConnectionTester
{
    public function __construct(
        private readonly AiProviderClient $client,
        private readonly AiUsageRecorder $usage,
        private readonly AiAuditLogger $audit,
    ) {}

    public function test(AiConnection $connection, ?User $user): AiConnectionTest
    {
        $connection->loadMissing('provider');

        $result = $this->client->test($connection, $connection->default_model);

        $status = $result->isSuccess()
            ? AiConnectionStatus::Connected
            : AiConnectionStatus::Failed;

        $connection->update([
            'status' => $status,
            'last_tested_at' => now(),
        ]);

        $test = AiConnectionTest::create([
            'household_id' => $connection->household_id,
            'ai_connection_id' => $connection->id,
            'user_id' => $user?->id,
            'status' => $result->status,
            'error_category' => $result->errorCategory,
            'model_used' => $result->modelUsed,
            'latency_ms' => $result->latencyMs,
            'safe_message' => $result->message,
            'tested_at' => now(),
        ]);

        $model = $connection->default_model
            ? $connection->models()->where('model_id', $connection->default_model)->first()
            : null;

        $completion = new AiCompletionResult(
            text: '',
            model: $result->modelUsed ?? ($connection->default_model ?? ''),
            inputTokens: $result->inputTokens,
            outputTokens: $result->outputTokens,
            tokenSource: ($result->inputTokens + $result->outputTokens) > 0
                ? AiTokenSource::ProviderReported
                : AiTokenSource::Unavailable,
        );

        $this->usage->record(
            $connection->household,
            $user,
            AiTask::ConnectionTest,
            $result->isSuccess() ? AiRequestStatus::Success : AiRequestStatus::Failed,
            $connection,
            $model,
            $completion,
            $connection->provider?->key,
            $connection->default_model,
            false,
            $result->errorCategory,
            $result->isSuccess() ? null : $result->message,
            $result->latencyMs,
            config('ai.policy_version'),
            'allowed',
        );

        $this->audit->connectionEvent($connection->household, $user, 'ai.connection.tested', $connection, [
            'status' => $result->isSuccess() ? 'success' : 'failed',
            'model' => $result->modelUsed,
            'latency_ms' => $result->latencyMs,
            'error_category' => $result->errorCategory,
        ]);

        return $test;
    }

    /**
     * @return array<int, array{id: string, display_name: string, capabilities: array<int, string>}>
     */
    public function discoverModels(AiConnection $connection, ?User $user): array
    {
        $connection->loadMissing('provider');

        try {
            $models = $this->client->listModels($connection);
        } catch (AiProviderException $exception) {
            throw ValidationException::withMessages([
                'connection' => $exception->safeMessage,
            ]);
        }

        foreach ($models as $model) {
            $connection->models()->updateOrCreate(
                ['model_id' => $model['id']],
                [
                    'household_id' => $connection->household_id,
                    'display_name' => $model['display_name'],
                    'capabilities' => $model['capabilities'],
                    'last_seen_at' => now(),
                ],
            );
        }

        $this->audit->connectionEvent($connection->household, $user, 'ai.connection.models_refreshed', $connection, [
            'count' => count($models),
        ]);

        return $models;
    }

    public function lastTest(AiConnection $connection): ?AiConnectionTest
    {
        return $connection->tests()->latest('tested_at')->first();
    }
}
