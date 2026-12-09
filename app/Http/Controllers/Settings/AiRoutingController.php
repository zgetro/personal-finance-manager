<?php

namespace App\Http\Controllers\Settings;

use App\Enums\AiTask;
use App\Http\Controllers\Controller;
use App\Models\AiTaskPolicy;
use App\Models\AiTaskRoute;
use App\Services\Ai\AiAuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class AiRoutingController extends Controller
{
    public function index(Request $request): Response
    {
        $household = $this->household($request);
        $this->authorizeAiAdmin($request);

        $connections = $household->aiConnections()
            ->with(['provider', 'models'])
            ->usable()
            ->orderBy('name')
            ->get()
            ->map(fn ($connection) => [
                'id' => $connection->id,
                'name' => $connection->name,
                'provider' => $connection->provider?->name,
                'provider_key' => $connection->provider?->key,
                'is_local' => $connection->is_local,
                'default_model' => $connection->default_model,
                'capabilities' => $connection->resolvedCapabilities(),
                'models' => $connection->models
                    ->map(fn ($model) => ['model_id' => $model->model_id, 'display_name' => $model->display_name])
                    ->values(),
            ]);

        $routes = $household->aiTaskRoutes()->get()->keyBy(fn (AiTaskRoute $route) => $route->task->value);
        $policies = $household->aiTaskPolicies()->get()->keyBy(fn (AiTaskPolicy $policy) => $policy->task->value);

        $tasks = collect(AiTask::routable())
            ->map(function (AiTask $task) use ($routes, $policies) {
                $route = $routes->get($task->value);
                $policy = $policies->get($task->value);
                $definition = config('ai.tasks.'.$task->value);

                return [
                    'task' => $task->value,
                    'label' => $task->label(),
                    'group' => $task->group(),
                    'data_class' => $task->dataClass(),
                    'capabilities' => $definition['capabilities'],
                    'default_allow_hosted' => $definition['default_allow_hosted'],
                    'route' => [
                        'connection_id' => $route?->ai_connection_id,
                        'model_override' => $route?->model_override,
                        'is_enabled' => (bool) ($route?->is_enabled ?? false),
                        'allow_hosted' => (bool) ($policy?->allow_hosted ?? $definition['default_allow_hosted']),
                        'allow_transaction_detail' => (bool) ($policy?->allow_transaction_detail ?? $definition['default_allow_transaction_detail']),
                        'policy_version' => $policy?->policy_version ?? config('ai.policy_version'),
                    ],
                ];
            })
            ->values();

        return Inertia::render('settings/ai/routing', [
            'connections' => $connections,
            'tasks' => $tasks,
            'policyVersion' => config('ai.policy_version'),
        ]);
    }

    public function update(Request $request, AiAuditLogger $audit): RedirectResponse
    {
        $household = $this->household($request);
        $this->authorizeAiAdmin($request);

        $validated = $request->validate([
            'tasks' => ['required', 'array'],
            'tasks.*.task' => ['required', Rule::enum(AiTask::class)],
            'tasks.*.connection_id' => ['nullable', 'integer'],
            'tasks.*.model_override' => ['nullable', 'string', 'max:160'],
            'tasks.*.is_enabled' => ['required', 'boolean'],
            'tasks.*.allow_hosted' => ['required', 'boolean'],
            'tasks.*.allow_transaction_detail' => ['required', 'boolean'],
        ]);

        $connectionIds = $household->aiConnections()->pluck('id');

        foreach ($validated['tasks'] as $row) {
            $task = AiTask::from($row['task']);

            if ($task === AiTask::ConnectionTest) {
                continue;
            }

            $connectionId = isset($row['connection_id']) && $row['connection_id'] !== ''
                ? (int) $row['connection_id']
                : null;

            if ($connectionId !== null && ! $connectionIds->contains($connectionId)) {
                continue;
            }

            $household->aiTaskRoutes()->where('task', $task->value)->delete();

            if ($connectionId !== null && (bool) $row['is_enabled']) {
                $connection = $household->aiConnections()->with('models')->find($connectionId);
                $modelName = ($row['model_override'] ?? null) ?: $connection?->default_model;
                $modelId = $connection?->models?->firstWhere('model_id', $modelName)?->id;

                AiTaskRoute::create([
                    'household_id' => $household->id,
                    'task' => $task,
                    'ai_connection_id' => $connectionId,
                    'ai_model_id' => $modelId,
                    'model_override' => ($row['model_override'] ?? null) ?: null,
                    'is_enabled' => true,
                    'priority' => 0,
                ]);
            }

            $definition = config('ai.tasks.'.$task->value);

            AiTaskPolicy::updateOrCreate(
                ['household_id' => $household->id, 'task' => $task->value],
                [
                    'policy_version' => config('ai.policy_version'),
                    'data_class' => $definition['data_class'],
                    'allow_hosted' => (bool) $row['allow_hosted'],
                    'allow_transaction_detail' => (bool) $row['allow_transaction_detail'],
                    'allowed_fields' => $definition['allowed_fields'],
                    'is_enabled' => true,
                ],
            );

            $audit->record($household, $request->user(), 'ai.task_route.updated', null, [
                'task' => $task->value,
                'connection_id' => $connectionId,
                'enabled' => (bool) $row['is_enabled'],
                'allow_hosted' => (bool) $row['allow_hosted'],
            ]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Task routing and privacy policies updated.']);

        return back();
    }
}
