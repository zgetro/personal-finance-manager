<?php

namespace App\Http\Controllers\Ai;

use App\Enums\AiRequestStatus;
use App\Enums\AiTask;
use App\Http\Controllers\Controller;
use App\Models\AiRequest;
use App\Models\Budget;
use App\Services\Ai\AiPlanningAssistant;
use App\Services\Ai\AiPrivacyGateway;
use App\Services\Ai\AiTaskRouter;
use App\Services\Ai\Exceptions\AiPolicyViolationException;
use App\Services\Ai\Exceptions\AiUnavailableException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class AiAssistantController extends Controller
{
    public function index(Request $request, AiPlanningAssistant $assistant, AiTaskRouter $router, AiPrivacyGateway $privacy): Response
    {
        return Inertia::render('ai/index', [
            ...$this->pageData($request, $router, $privacy),
            'suggestion' => $assistant->latestSuggestion($this->household($request)),
            'aiError' => null,
        ]);
    }

    public function generate(
        Request $request,
        AiPlanningAssistant $assistant,
        AiTaskRouter $router,
        AiPrivacyGateway $privacy,
    ): Response|RedirectResponse {
        $household = $this->household($request);
        $this->membership($request);

        $validated = $request->validate([
            'task' => ['required', Rule::enum(AiTask::class)],
            'period' => ['required', Rule::in(['monthly', 'next_quarter', 'year_to_date'])],
        ]);

        $task = AiTask::from($validated['task']);

        if (! $task->isPlanning()) {
            abort(422, 'Only planning tasks can be generated from the assistant.');
        }

        try {
            $aiRequest = $assistant->request($task, $household, $request->user(), $validated['period']);
        } catch (AiUnavailableException|AiPolicyViolationException $exception) {
            return Inertia::render('ai/index', [
                ...$this->pageData($request, $router, $privacy),
                'suggestion' => null,
                'aiError' => $exception instanceof AiUnavailableException
                    ? $exception->safeMessage
                    : 'The request was blocked by the privacy policy.',
            ]);
        }

        $aiRequest->refresh();

        if ($aiRequest->status === AiRequestStatus::Success && is_array($aiRequest->result)) {
            return Inertia::render('ai/index', [
                ...$this->pageData($request, $router, $privacy),
                'suggestion' => $aiRequest->result,
                'aiError' => null,
            ]);
        }

        Inertia::flash('toast', [
            'type' => $aiRequest->status->isPending() ? 'success' : 'error',
            'message' => $aiRequest->status->isPending()
                ? 'AI request queued. This page updates when the draft is ready.'
                : ($aiRequest->error_message ?? 'The AI request could not be completed.'),
        ]);

        return redirect()->route('ai.index');
    }

    public function accept(Request $request, AiPlanningAssistant $assistant): RedirectResponse
    {
        $household = $this->household($request);
        $this->membership($request);

        $validated = $request->validate([
            'task' => ['required', Rule::enum(AiTask::class)],
            'name' => ['required', 'string', 'max:120'],
            'amount' => ['required', 'numeric', 'gt:0'],
            'description' => ['nullable', 'string', 'max:500'],
            'category_id' => ['nullable', 'integer', Rule::exists('categories', 'id')->where('household_id', $household->id)],
            'target_date' => ['nullable', 'date', 'after:today'],
            'request_id' => ['nullable', 'integer'],
        ]);

        $task = AiTask::from($validated['task']);

        if (! empty($validated['request_id'])) {
            $planningRequest = AiRequest::query()
                ->where('household_id', $household->id)
                ->whereKey($validated['request_id'])
                ->first();

            if ($planningRequest === null) {
                throw ValidationException::withMessages([
                    'request_id' => 'The AI request does not belong to this household.',
                ]);
            }
        }

        $record = $assistant->accept($task, $household, $request->user(), $validated);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => $record instanceof Budget
                ? 'Budget created from your accepted AI suggestion.'
                : 'Goal created from your accepted AI suggestion.',
        ]);

        return redirect()->route('ai.index');
    }

    /**
     * @return array<string, mixed>
     */
    private function pageData(Request $request, AiTaskRouter $router, AiPrivacyGateway $privacy): array
    {
        $household = $this->household($request);

        $tasks = collect(AiTask::planning())
            ->map(function (AiTask $task) use ($router, $privacy, $household) {
                $policy = $privacy->policy($task, $household);

                return [
                    'value' => $task->value,
                    'label' => $task->label(),
                    'allow_hosted' => $policy->allow_hosted,
                    'routed' => $router->routesFor($task, $household)->isNotEmpty(),
                ];
            })
            ->values();

        $recentRequests = $household->aiRequests()
            ->with(['connection.provider', 'usage'])
            ->whereIn('task', collect(AiTask::planning())->map(fn (AiTask $task) => $task->value)->all())
            ->orderByDesc('created_at')
            ->limit(6)
            ->get()
            ->map(fn (AiRequest $aiRequest) => [
                'id' => $aiRequest->id,
                'task' => $aiRequest->task->label(),
                'status' => $aiRequest->status->value,
                'status_label' => $aiRequest->status->label(),
                'status_tone' => $aiRequest->status->tone(),
                'provider' => $aiRequest->connection?->provider?->name,
                'model' => $aiRequest->actual_model,
                'duration_ms' => $aiRequest->duration_ms,
                'created_at' => $aiRequest->created_at?->diffForHumans(),
                'tokens' => $aiRequest->usage?->total_tokens ?? 0,
            ]);

        $planningValues = collect(AiTask::planning())->map(fn (AiTask $task) => $task->value)->all();

        $pendingRequest = $household->aiRequests()
            ->whereIn('task', $planningValues)
            ->whereIn('status', [AiRequestStatus::Queued->value, AiRequestStatus::Running->value])
            ->latest('created_at')
            ->first();

        return [
            'tasks' => $tasks,
            'configured' => $household->aiConnections()->usable()->exists(),
            'recentRequests' => $recentRequests,
            'pendingRequest' => $pendingRequest ? [
                'id' => $pendingRequest->id,
                'task' => $pendingRequest->task->label(),
                'status' => $pendingRequest->status->label(),
            ] : null,
            'categories' => $household->categories()
                ->where('type', 'expense')
                ->where('is_active', true)
                ->orderBy('name')
                ->get(['id', 'name', 'color']),
            'currency' => $household->currency_code,
            'privacyFields' => [
                'labels' => 'Expense category labels',
                'totals' => 'Aggregate income, expense and net totals',
                'period' => 'A planning period with no dates or identities',
            ],
            'policyVersion' => config('ai.policy_version'),
            'usage' => [
                'planning_requests' => $household->aiRequests()->whereIn('task', collect(AiTask::planning())->map(fn (AiTask $task) => $task->value)->all())->count(),
                'failures' => $household->aiRequests()->whereIn('status', [AiRequestStatus::Failed->value, AiRequestStatus::NoProvider->value])->count(),
            ],
        ];
    }
}
