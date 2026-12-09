<?php

namespace App\Http\Controllers\Api;

use App\Enums\AiProviderType;
use App\Enums\AiRequestStatus;
use App\Enums\AiTask;
use App\Models\AiRequest;
use App\Services\Ai\AiPlanningAssistant;
use App\Services\Ai\AiPrivacyGateway;
use App\Services\Ai\Exceptions\AiPolicyViolationException;
use App\Services\Ai\Exceptions\AiUnavailableException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AiController extends ApiController
{
    public function providers(Request $request): JsonResponse
    {
        $this->ensureAbility($request, 'read');
        $household = $this->household($request);

        return response()->json([
            'data' => [
                'provider_types' => AiProviderType::options(),
                'connections' => $household->aiConnections()
                    ->with('provider')
                    ->orderBy('name')
                    ->get()
                    ->map(fn ($connection) => [
                        'id' => $connection->id,
                        'name' => $connection->name,
                        'provider_type' => $connection->provider?->key,
                        'is_local' => $connection->is_local,
                        'is_enabled' => $connection->is_enabled,
                        'status' => $connection->status->value,
                        'default_model' => $connection->default_model,
                        'last_tested_at' => $connection->last_tested_at?->toIso8601String(),
                    ]),
            ],
        ]);
    }

    public function tasks(Request $request, AiPrivacyGateway $privacy): JsonResponse
    {
        $this->ensureAbility($request, 'read');
        $household = $this->household($request);

        return response()->json([
            'data' => collect(AiTask::routable())
                ->map(function (AiTask $task) use ($privacy, $household) {
                    $policy = $privacy->policy($task, $household);

                    return [
                        'task' => $task->value,
                        'label' => $task->label(),
                        'data_class' => $task->dataClass(),
                        'allow_hosted' => $policy->allow_hosted,
                        'allowed_fields' => $policy->allowed_fields,
                        'policy_version' => $policy->policy_version,
                    ];
                })
                ->values(),
        ]);
    }

    public function usage(Request $request): JsonResponse
    {
        $this->ensureAbility($request, 'read');
        $household = $this->household($request);
        $membership = $this->membership($request);

        abort_unless($membership->canViewAiUsage(), 403, 'You do not have permission to view AI usage.');

        $requests = $household->aiRequests()
            ->with(['usage', 'connection.provider', 'model', 'user'])
            ->when($request->filled('task'), fn ($query) => $query->where('task', $request->string('task')->toString()))
            ->when($request->filled('status'), fn ($query) => $query->where('status', $request->string('status')->toString()))
            ->latest()
            ->limit(100)
            ->get()
            ->map(fn ($aiRequest) => [
                'id' => $aiRequest->id,
                'task' => $aiRequest->task->value,
                'status' => $aiRequest->status->value,
                'provider' => $aiRequest->connection?->provider?->name,
                'model' => $aiRequest->actual_model,
                'duration_ms' => $aiRequest->duration_ms,
                'fallback_used' => $aiRequest->fallback_used,
                'policy_version' => $aiRequest->policy_version,
                'policy_decision' => $aiRequest->policy_decision,
                'error_category' => $aiRequest->error_category,
                'created_at' => $aiRequest->created_at?->toIso8601String(),
                'tokens' => [
                    'input' => $aiRequest->usage?->input_tokens ?? 0,
                    'output' => $aiRequest->usage?->output_tokens ?? 0,
                    'total' => $aiRequest->usage?->total_tokens ?? 0,
                    'source' => $aiRequest->usage?->token_source->value ?? 'unavailable',
                ],
            ]);

        return response()->json(['data' => $requests]);
    }

    public function plan(Request $request, AiPlanningAssistant $assistant): JsonResponse
    {
        $this->ensureAbility($request, 'read');
        $household = $this->household($request);
        $this->membership($request);

        $validated = $request->validate([
            'task' => ['required', Rule::in(collect(AiTask::planning())->map(fn (AiTask $task) => $task->value)->all())],
            'period' => ['nullable', Rule::in(['monthly', 'next_quarter', 'year_to_date'])],
        ]);

        try {
            $aiRequest = $assistant->request(
                AiTask::from($validated['task']),
                $household,
                $request->user(),
                $validated['period'] ?? 'monthly',
            );
        } catch (AiUnavailableException|AiPolicyViolationException $exception) {
            return response()->json([
                'message' => $exception instanceof AiUnavailableException
                    ? $exception->safeMessage
                    : 'The request was blocked by the privacy policy.',
                'category' => $exception instanceof AiUnavailableException ? $exception->category : 'policy',
                'request_id' => $exception instanceof AiUnavailableException ? $exception->requestId : null,
            ], 422);
        }

        $aiRequest->refresh();

        if ($aiRequest->status === AiRequestStatus::Success) {
            return response()->json([
                'data' => $aiRequest->result,
                'status' => AiRequestStatus::Success->value,
                'request_id' => $aiRequest->id,
            ]);
        }

        return response()->json([
            'status' => $aiRequest->status->value,
            'request_id' => $aiRequest->id,
            'poll_url' => route('ai.planning.status', ['aiRequest' => $aiRequest->id]),
        ], 202);
    }

    public function planStatus(Request $request, AiRequest $aiRequest): JsonResponse
    {
        $this->ensureAbility($request, 'read');
        $household = $this->household($request);
        $this->membership($request);

        abort_unless($aiRequest->household_id === $household->id, 404);

        return response()->json([
            'status' => $aiRequest->status->value,
            'request_id' => $aiRequest->id,
            'error_message' => $aiRequest->status->isPending() ? null : $aiRequest->error_message,
            'data' => $aiRequest->status === AiRequestStatus::Success ? $aiRequest->result : null,
        ]);
    }
}
