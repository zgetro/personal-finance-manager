<?php

namespace App\Http\Controllers\Settings;

use App\Enums\AiProviderType;
use App\Enums\AiRequestStatus;
use App\Enums\AiTask;
use App\Http\Controllers\Controller;
use App\Models\AiConnection;
use App\Services\Ai\AiConnectionManager;
use App\Services\Ai\AiUsageReporter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class AiIntegrationController extends Controller
{
    public function index(Request $request, AiUsageReporter $reporter): Response
    {
        $household = $this->household($request);
        $this->authorizeAiAdmin($request);

        $connections = $household->aiConnections()
            ->with(['provider', 'models', 'latestTest'])
            ->whereNull('unlinked_at')
            ->orderBy('name')
            ->get()
            ->map(fn (AiConnection $connection) => $this->presentConnection($connection));

        $usageQuery = $household->aiRequests()->getQuery();

        return Inertia::render('settings/ai/index', [
            'connections' => $connections,
            'providerTypes' => AiProviderType::options(),
            'tasks' => AiTask::options(),
            'usage' => $reporter->summary($usageQuery),
            'routedTasks' => $household->aiTaskRoutes()->where('is_enabled', true)->count(),
            'policyVersion' => config('ai.policy_version'),
            'defaults' => [
                'timeout_seconds' => config('ai.default_timeout'),
                'max_retries' => config('ai.default_max_retries'),
            ],
        ]);
    }

    public function store(Request $request, AiConnectionManager $manager): RedirectResponse
    {
        $household = $this->household($request);
        $this->authorizeAiAdmin($request);

        $validated = $request->validate([
            'provider_key' => ['required', 'string', Rule::in(array_keys(config('ai.catalog', [])))],
            'name' => ['required', 'string', 'max:120'],
            'base_url' => ['nullable', 'string', 'max:255'],
            'api_key' => ['nullable', 'string', 'max:1000'],
            'organisation' => ['nullable', 'string', 'max:120'],
            'default_model' => ['required', 'string', 'max:160'],
            'timeout_seconds' => ['nullable', 'integer', 'min:5', 'max:120'],
            'max_retries' => ['nullable', 'integer', 'min:0', 'max:3'],
        ]);

        $manager->create($household, $request->user(), $validated);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Provider connection saved. Test it before enabling.']);

        return back();
    }

    public function update(Request $request, AiConnection $connection, AiConnectionManager $manager): RedirectResponse
    {
        $household = $this->household($request);
        $this->authorizeAiAdmin($request);
        abort_unless($connection->household_id === $household->id, 404);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'base_url' => ['nullable', 'string', 'max:255'],
            'api_key' => ['nullable', 'string', 'max:1000'],
            'remove_api_key' => ['nullable', 'boolean'],
            'organisation' => ['nullable', 'string', 'max:120'],
            'default_model' => ['required', 'string', 'max:160'],
            'timeout_seconds' => ['nullable', 'integer', 'min:5', 'max:120'],
            'max_retries' => ['nullable', 'integer', 'min:0', 'max:3'],
        ]);

        $manager->update($connection, $request->user(), $validated);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Provider connection updated.']);

        return back();
    }

    public function test(Request $request, AiConnection $connection, AiConnectionManager $manager): RedirectResponse
    {
        $household = $this->household($request);
        $this->authorizeAiAdmin($request);
        abort_unless($connection->household_id === $household->id, 404);

        $test = $manager->test($connection, $request->user());

        Inertia::flash('toast', [
            'type' => $test->status === AiRequestStatus::Success ? 'success' : 'error',
            'message' => $test->safe_message,
        ]);

        return back();
    }

    public function refreshModels(Request $request, AiConnection $connection, AiConnectionManager $manager): RedirectResponse
    {
        $household = $this->household($request);
        $this->authorizeAiAdmin($request);
        abort_unless($connection->household_id === $household->id, 404);

        $models = $manager->refreshModels($connection, $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => count($models).' model(s) discovered.']);

        return back();
    }

    public function enable(Request $request, AiConnection $connection, AiConnectionManager $manager): RedirectResponse
    {
        $household = $this->household($request);
        $this->authorizeAiAdmin($request);
        abort_unless($connection->household_id === $household->id, 404);

        $manager->enable($connection, $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Provider enabled. Route tasks to it explicitly.']);

        return back();
    }

    public function disable(Request $request, AiConnection $connection, AiConnectionManager $manager): RedirectResponse
    {
        $household = $this->household($request);
        $this->authorizeAiAdmin($request);
        abort_unless($connection->household_id === $household->id, 404);

        $manager->disable($connection, $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Provider disabled. It will not be selected for any task.']);

        return back();
    }

    public function destroy(Request $request, AiConnection $connection, AiConnectionManager $manager): RedirectResponse
    {
        $household = $this->household($request);
        $this->authorizeAiAdmin($request);
        abort_unless($connection->household_id === $household->id, 404);

        $manager->unlink($connection, $request->user());

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => 'Connection unlinked. The credential was removed and historical usage/audit records were preserved.',
        ]);

        return back();
    }

    /**
     * @return array<string, mixed>
     */
    private function presentConnection(AiConnection $connection): array
    {
        $test = $connection->latestTest;

        return [
            'id' => $connection->id,
            'name' => $connection->name,
            'provider_key' => $connection->provider?->key,
            'provider_name' => $connection->provider?->name,
            'family' => $connection->provider?->family,
            'is_local' => $connection->is_local,
            'base_url' => $connection->resolvedBaseUrl(),
            'organisation' => $connection->organisation,
            'default_model' => $connection->default_model,
            'masked_api_key' => $connection->maskedApiKey(),
            'requires_api_key' => (bool) $connection->provider?->requires_api_key,
            'status' => $connection->status->value,
            'status_label' => $connection->status->label(),
            'status_tone' => $connection->status->tone(),
            'is_enabled' => $connection->is_enabled,
            'last_tested_at' => $connection->last_tested_at?->format('d M Y, H:i'),
            'capabilities' => $connection->resolvedCapabilities(),
            'timeout_seconds' => $connection->timeout_seconds,
            'max_retries' => $connection->max_retries,
            'models' => $connection->models
                ->sortByDesc('is_default')
                ->map(fn ($model) => [
                    'id' => $model->id,
                    'model_id' => $model->model_id,
                    'display_name' => $model->display_name,
                    'is_default' => $model->is_default,
                ])
                ->values(),
            'last_test' => $test ? [
                'status' => $test->status->value,
                'status_label' => $test->status->label(),
                'message' => $test->safe_message,
                'model' => $test->model_used,
                'latency_ms' => $test->latency_ms,
                'tested_at' => $test->tested_at->format('d M Y, H:i'),
            ] : null,
        ];
    }
}
