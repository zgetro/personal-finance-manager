<?php

namespace App\Services\Ai;

use App\Enums\AiRequestStatus;
use App\Enums\AiTask;
use App\Jobs\RunAiRequest;
use App\Models\AiRequest;
use App\Models\Household;
use App\Models\User;
use App\Services\Ai\Dto\AiCompletionRequest;
use App\Services\Ai\Dto\AiExecution;
use App\Services\Ai\Exceptions\AiPolicyViolationException;
use App\Services\Ai\Exceptions\AiProviderException;
use App\Services\Ai\Exceptions\AiUnavailableException;

class AiRequestExecutor
{
    public function __construct(
        private readonly AiProviderClient $client,
        private readonly AiTaskRouter $router,
        private readonly AiPrivacyGateway $privacy,
        private readonly AiUsageRecorder $usage,
        private readonly AiAuditLogger $audit,
    ) {}

    /**
     * Validate the payload, persist a queued request, and hand execution to the queue.
     *
     * @param  array<string, mixed>  $payload
     */
    public function queue(
        AiTask $task,
        Household $household,
        User $user,
        array $payload,
        string $system,
    ): AiRequest {
        $policy = $this->privacy->policy($task, $household);

        if (! $policy->is_enabled) {
            $request = $this->usage->record(
                $household,
                $user,
                $task,
                AiRequestStatus::BlockedByPolicy,
                errorCategory: 'policy',
                errorMessage: 'This task is disabled by policy.',
                policyVersion: $policy->policy_version,
                policyDecision: 'blocked',
            );

            throw new AiUnavailableException('This AI task is disabled by policy.', 'policy', $request->id);
        }

        try {
            $this->privacy->assertSafePayload($payload, $task, $policy);
        } catch (AiPolicyViolationException $exception) {
            $request = $this->usage->record(
                $household,
                $user,
                $task,
                AiRequestStatus::BlockedByPolicy,
                errorCategory: 'policy',
                errorMessage: $exception->reason,
                policyVersion: $policy->policy_version,
                policyDecision: 'blocked',
            );

            throw new AiUnavailableException('The request was blocked by the privacy policy.', 'policy', $request->id);
        }

        $fingerprint = $this->privacy->fingerprint($payload);
        $routes = $this->router->routesFor($task, $household);

        if ($routes->isEmpty()) {
            $request = $this->usage->record(
                $household,
                $user,
                $task,
                AiRequestStatus::NoProvider,
                errorCategory: 'no_provider',
                errorMessage: 'No eligible provider is routed for this task.',
                policyVersion: $policy->policy_version,
                fingerprint: $fingerprint,
            );

            throw new AiUnavailableException(
                'No eligible AI provider is routed for this task. Configure one in AI Integrations → Task routing.',
                'no_provider',
                $request->id,
            );
        }

        $first = $routes->first();

        $request = $this->usage->start(
            $household,
            $user,
            $task,
            $payload,
            $system,
            $first->connection,
            $first->model,
            $policy->policy_version,
            $fingerprint,
        );

        RunAiRequest::dispatch($request->id);

        return $request;
    }

    public function run(AiRequest $request): AiExecution
    {
        $request->loadMissing(['household', 'user']);

        $household = $request->household;
        $task = $request->task;
        $user = $request->user;
        $policy = $this->privacy->policy($task, $household);

        $this->usage->markRunning($request);

        $payload = $request->payload ?? [];

        try {
            $this->privacy->assertSafePayload($payload, $task, $policy);
        } catch (AiPolicyViolationException $exception) {
            $this->usage->fail(
                $request,
                $request->connection,
                $request->model,
                'policy',
                $exception->reason,
                0,
                false,
                (string) $request->requested_provider,
                $request->requested_model,
            );

            throw new AiUnavailableException('The request was blocked by the privacy policy.', 'policy', $request->id);
        }

        $fingerprint = $request->payload_fingerprint ?? $this->privacy->fingerprint($payload);
        $routes = $this->router->routesFor($task, $household);

        if ($routes->isEmpty()) {
            $this->usage->fail(
                $request,
                null,
                null,
                'no_provider',
                'No eligible provider is routed for this task.',
                0,
                false,
                (string) $request->requested_provider,
                $request->requested_model,
            );

            throw new AiUnavailableException(
                'No eligible AI provider is routed for this task. Configure one in AI Integration → Task routing.',
                'no_provider',
                $request->id,
            );
        }

        $first = $routes->first();
        $requestedProvider = $first->connection?->provider?->key;
        $requestedModel = $this->router->resolveModel($first);
        $started = microtime(true);
        $lastError = null;

        foreach ($routes as $index => $route) {
            $connection = $route->connection;
            $modelName = $this->router->resolveModel($route);

            if ($connection === null || $modelName === null) {
                $lastError = AiProviderException::modelUnavailable();

                continue;
            }

            $model = $route->model ?? $connection->models()->where('model_id', $modelName)->first();
            $connectionPayload = $payload;

            if (! $connection->is_local) {
                unset($connectionPayload['merchant_pattern']);
            }

            try {
                $this->privacy->assertSafePayload($connectionPayload, $task, $policy);

                $result = $this->client->complete(
                    $connection,
                    $modelName,
                    new AiCompletionRequest(
                        prompt: json_encode($connectionPayload, JSON_THROW_ON_ERROR),
                        system: (string) $request->system_prompt,
                        json: true,
                        maxTokens: 1600,
                    ),
                );
            } catch (AiProviderException $exception) {
                $lastError = $exception;

                continue;
            } catch (AiPolicyViolationException $exception) {
                $lastError = new AiProviderException('policy', $exception->reason, false, $exception);

                continue;
            }

            $duration = (int) round((microtime(true) - $started) * 1000);

            $request = $this->usage->complete(
                $request,
                $connection,
                $model,
                $result,
                $requestedProvider ?? '',
                $requestedModel,
                $index > 0,
                $duration,
                $policy->policy_version,
            );

            $this->audit->record($household, $user, 'ai.request.completed', $request, [
                'task' => $task->value,
                'status' => 'success',
                'model' => $result->model,
                'duration_ms' => $duration,
                'fallback' => $index > 0,
            ]);

            return new AiExecution($request, $result, $connection, $model, $modelName, $payload, $policy->policy_version);
        }

        $duration = (int) round((microtime(true) - $started) * 1000);
        $lastError ??= AiProviderException::unknown();

        $request = $this->usage->fail(
            $request,
            $first->connection,
            $first->model,
            $lastError->category,
            $lastError->safeMessage,
            $duration,
            $routes->count() > 1,
            $requestedProvider ?? '',
            $requestedModel,
        );

        $this->audit->record($household, $user, 'ai.request.failed', $request, [
            'task' => $task->value,
            'status' => 'failed',
            'error_category' => $lastError->category,
            'duration_ms' => $duration,
        ]);

        throw new AiUnavailableException($lastError->safeMessage, $lastError->category, $request->id);
    }
}
