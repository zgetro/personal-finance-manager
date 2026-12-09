<?php

namespace App\Services\Ai;

use App\Enums\AiRequestStatus;
use App\Enums\AiTask;
use App\Enums\AiTokenSource;
use App\Models\AiConnection;
use App\Models\AiModel;
use App\Models\AiRequest;
use App\Models\Household;
use App\Models\User;
use App\Services\Ai\Dto\AiCompletionResult;

class AiUsageRecorder
{
    public function record(
        Household $household,
        ?User $user,
        AiTask $task,
        AiRequestStatus $status,
        ?AiConnection $connection = null,
        ?AiModel $model = null,
        ?AiCompletionResult $result = null,
        ?string $requestedProvider = null,
        ?string $requestedModel = null,
        bool $fallback = false,
        ?string $errorCategory = null,
        ?string $errorMessage = null,
        ?int $durationMs = null,
        ?string $policyVersion = null,
        ?string $policyDecision = null,
        ?string $fingerprint = null,
    ): AiRequest {
        $input = $result?->inputTokens ?? 0;
        $output = $result?->outputTokens ?? 0;
        $tokenSource = $result?->tokenSource ?? AiTokenSource::Unavailable;

        $request = AiRequest::create([
            'household_id' => $household->id,
            'user_id' => $user?->id,
            'task' => $task,
            'ai_connection_id' => $connection?->id,
            'ai_model_id' => $model?->id,
            'requested_provider' => $requestedProvider,
            'requested_model' => $requestedModel,
            'actual_provider' => $connection?->provider?->key,
            'actual_model' => $result?->model ?? $model?->model_id,
            'status' => $status,
            'error_category' => $errorCategory,
            'error_message' => $errorMessage,
            'duration_ms' => $durationMs,
            'policy_version' => $policyVersion ?? config('ai.policy_version'),
            'policy_decision' => $policyDecision ?? ($status === AiRequestStatus::BlockedByPolicy ? 'blocked' : 'allowed'),
            'payload_fingerprint' => $fingerprint,
            'fallback_used' => $fallback,
            'completed_at' => now(),
        ]);

        $request->usage()->create([
            'household_id' => $household->id,
            'input_tokens' => $input,
            'output_tokens' => $output,
            'total_tokens' => $input + $output,
            'token_source' => $tokenSource,
        ]);

        return $request->load(['usage', 'connection.provider', 'model', 'user']);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function start(
        Household $household,
        ?User $user,
        AiTask $task,
        array $payload,
        string $systemPrompt,
        ?AiConnection $connection,
        ?AiModel $model,
        string $policyVersion,
        string $fingerprint,
    ): AiRequest {
        return AiRequest::create([
            'household_id' => $household->id,
            'user_id' => $user?->id,
            'task' => $task,
            'ai_connection_id' => $connection?->id,
            'ai_model_id' => $model?->id,
            'requested_provider' => $connection?->provider?->key,
            'requested_model' => $model?->model_id,
            'status' => AiRequestStatus::Queued,
            'policy_version' => $policyVersion,
            'policy_decision' => 'allowed',
            'payload_fingerprint' => $fingerprint,
            'payload' => $payload,
            'system_prompt' => $systemPrompt,
            'queued_at' => now(),
        ]);
    }

    public function markRunning(AiRequest $request): void
    {
        $request->update([
            'status' => AiRequestStatus::Running,
            'started_at' => now(),
            'attempts' => $request->attempts + 1,
        ]);
    }

    public function complete(
        AiRequest $request,
        AiConnection $connection,
        ?AiModel $model,
        AiCompletionResult $result,
        string $requestedProvider,
        ?string $requestedModel,
        bool $fallback,
        int $durationMs,
        string $policyVersion,
    ): AiRequest {
        $request->update([
            'ai_connection_id' => $connection->id,
            'ai_model_id' => $model?->id,
            'actual_provider' => $connection->provider?->key,
            'actual_model' => $result->model,
            'status' => AiRequestStatus::Success,
            'error_category' => null,
            'error_message' => null,
            'duration_ms' => $durationMs,
            'policy_version' => $policyVersion,
            'policy_decision' => 'allowed',
            'fallback_used' => $fallback,
            'completed_at' => now(),
        ]);

        $request->usage()->updateOrCreate([], [
            'household_id' => $request->household_id,
            'input_tokens' => $result->inputTokens,
            'output_tokens' => $result->outputTokens,
            'total_tokens' => $result->inputTokens + $result->outputTokens,
            'token_source' => $result->tokenSource,
        ]);

        return $request->load(['usage', 'connection.provider', 'model', 'user']);
    }

    public function fail(
        AiRequest $request,
        ?AiConnection $connection,
        ?AiModel $model,
        string $errorCategory,
        string $errorMessage,
        ?int $durationMs,
        bool $fallback,
        string $requestedProvider,
        ?string $requestedModel,
    ): AiRequest {
        $request->update([
            'ai_connection_id' => $connection?->id,
            'ai_model_id' => $model?->id,
            'requested_provider' => $requestedProvider,
            'requested_model' => $requestedModel,
            'actual_provider' => $connection?->provider?->key,
            'status' => AiRequestStatus::Failed,
            'error_category' => $errorCategory,
            'error_message' => $errorMessage,
            'duration_ms' => $durationMs,
            'fallback_used' => $fallback,
            'completed_at' => now(),
        ]);

        return $request->load(['usage', 'connection.provider', 'model', 'user']);
    }

    public function markInvalid(AiRequest $request, string $message = 'The provider response did not match the required schema.'): void
    {
        $request->update([
            'status' => AiRequestStatus::Failed,
            'error_category' => 'unsupported_response',
            'error_message' => $message,
            'completed_at' => now(),
        ]);
    }
}
