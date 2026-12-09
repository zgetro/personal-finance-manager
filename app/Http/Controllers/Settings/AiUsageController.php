<?php

namespace App\Http\Controllers\Settings;

use App\Enums\AiRequestStatus;
use App\Enums\AiTask;
use App\Enums\AiTokenSource;
use App\Http\Controllers\Controller;
use App\Models\AiRequest;
use App\Services\Ai\AiUsageReporter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class AiUsageController extends Controller
{
    public function index(Request $request, AiUsageReporter $reporter): Response
    {
        $household = $this->household($request);
        $this->authorizeAiUsage($request);

        $request->validate([
            'task' => ['nullable', Rule::enum(AiTask::class)],
            'status' => ['nullable', Rule::enum(AiRequestStatus::class)],
            'token_source' => ['nullable', Rule::enum(AiTokenSource::class)],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
            'scope' => ['nullable', Rule::in(['local', 'hosted'])],
            'connection_id' => ['nullable', 'integer'],
            'q' => ['nullable', 'string', 'max:120'],
        ]);

        $query = $this->filteredQuery($request);

        $usage = $reporter->summary(clone $query);

        $requests = $query
            ->with(['usage', 'connection.provider', 'model', 'user'])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(25)
            ->withQueryString()
            ->through(fn (AiRequest $aiRequest) => $this->presentRequest($aiRequest));

        return Inertia::render('settings/ai/usage', [
            'requests' => $requests,
            'summary' => $usage,
            'filters' => $request->only(['task', 'status', 'token_source', 'from', 'to', 'scope', 'connection_id', 'q']),
            'tasks' => AiTask::options(),
            'statuses' => AiRequestStatus::options(),
            'tokenSources' => AiTokenSource::options(),
            'connections' => $household->aiConnections()
                ->with('provider')
                ->orderBy('name')
                ->get()
                ->map(fn ($connection) => [
                    'id' => $connection->id,
                    'name' => $connection->name,
                    'provider' => $connection->provider?->name,
                    'is_local' => $connection->is_local,
                ]),
            'currency' => $household->currency_code,
        ]);
    }

    public function show(Request $request, AiRequest $aiRequest): Response
    {
        $household = $this->household($request);
        $this->authorizeAiUsage($request);
        abort_unless($aiRequest->household_id === $household->id, 404);

        $aiRequest->load(['usage', 'connection.provider', 'model', 'user']);

        return Inertia::render('settings/ai/usage-show', [
            'request' => $this->presentRequest($aiRequest),
        ]);
    }

    /**
     * @return Builder<AiRequest>
     */
    private function filteredQuery(Request $request): Builder
    {
        $household = $this->household($request);

        return AiRequest::query()
            ->where('household_id', $household->id)
            ->when($request->filled('task'), fn (Builder $query) => $query->where('task', $request->string('task')->toString()))
            ->when($request->filled('status'), fn (Builder $query) => $query->where('status', $request->string('status')->toString()))
            ->when($request->filled('connection_id'), fn (Builder $query) => $query->where('ai_connection_id', $request->integer('connection_id')))
            ->when($request->filled('from'), fn (Builder $query) => $query->whereDate('created_at', '>=', $request->date('from')))
            ->when($request->filled('to'), fn (Builder $query) => $query->whereDate('created_at', '<=', $request->date('to')))
            ->when($request->filled('scope'), function (Builder $query) use ($request) {
                $local = $request->string('scope')->toString() === 'local';
                $query->whereHas('connection', fn (Builder $connection) => $connection->where('is_local', $local));
            })
            ->when($request->filled('token_source'), fn (Builder $query) => $query->whereHas(
                'usage',
                fn (Builder $usage) => $usage->where('token_source', $request->string('token_source')->toString()),
            ))
            ->when($request->filled('q'), function (Builder $query) use ($request) {
                $term = '%'.$request->string('q')->toString().'%';
                $query->where(function (Builder $inner) use ($term) {
                    $inner->where('actual_model', 'like', $term)
                        ->orWhere('requested_model', 'like', $term)
                        ->orWhere('actual_provider', 'like', $term)
                        ->orWhereHas('user', fn (Builder $user) => $user->where('name', 'like', $term));
                });
            });
    }

    /**
     * @return array<string, mixed>
     */
    private function presentRequest(AiRequest $aiRequest): array
    {
        return [
            'id' => $aiRequest->id,
            'task' => $aiRequest->task->value,
            'task_label' => $aiRequest->task->label(),
            'status' => $aiRequest->status->value,
            'status_label' => $aiRequest->status->label(),
            'status_tone' => $aiRequest->status->tone(),
            'connection_id' => $aiRequest->ai_connection_id,
            'connection' => $aiRequest->connection?->name,
            'provider' => $aiRequest->connection?->provider?->name,
            'provider_key' => $aiRequest->connection?->provider?->key,
            'is_local' => (bool) $aiRequest->connection?->is_local,
            'requested_provider' => $aiRequest->requested_provider,
            'requested_model' => $aiRequest->requested_model,
            'actual_provider' => $aiRequest->actual_provider,
            'actual_model' => $aiRequest->actual_model,
            'model' => $aiRequest->model?->model_id,
            'user' => $aiRequest->user?->name ?? 'System',
            'duration_ms' => $aiRequest->duration_ms,
            'fallback_used' => $aiRequest->fallback_used,
            'policy_version' => $aiRequest->policy_version,
            'policy_decision' => $aiRequest->policy_decision,
            'payload_fingerprint' => $aiRequest->payload_fingerprint,
            'error_category' => $aiRequest->error_category,
            'error_message' => $aiRequest->error_message,
            'created_at' => $aiRequest->created_at?->format('d M Y, H:i'),
            'created_at_iso' => $aiRequest->created_at?->toIso8601String(),
            'completed_at' => $aiRequest->completed_at?->format('d M Y, H:i'),
            'tokens' => [
                'input' => $aiRequest->usage?->input_tokens ?? 0,
                'output' => $aiRequest->usage?->output_tokens ?? 0,
                'total' => $aiRequest->usage?->total_tokens ?? 0,
                'source' => $aiRequest->usage?->token_source->value ?? AiTokenSource::Unavailable->value,
                'source_label' => $aiRequest->usage?->token_source->label() ?? AiTokenSource::Unavailable->label(),
                'cost_minor' => $aiRequest->usage?->cost_minor,
            ],
        ];
    }
}
