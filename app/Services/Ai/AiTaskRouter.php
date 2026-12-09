<?php

namespace App\Services\Ai;

use App\Enums\AiTask;
use App\Models\AiConnection;
use App\Models\AiTaskPolicy;
use App\Models\AiTaskRoute;
use App\Models\Household;
use Illuminate\Support\Collection;

class AiTaskRouter
{
    public function __construct(private readonly AiPrivacyGateway $privacy) {}

    /**
     * @return Collection<int, AiTaskRoute>
     */
    public function routesFor(AiTask $task, Household $household): Collection
    {
        $policy = $this->privacy->policy($task, $household);
        $required = config('ai.tasks.'.$task->value.'.capabilities', []);

        return AiTaskRoute::query()
            ->with(['connection.provider', 'model'])
            ->where('household_id', $household->id)
            ->where('task', $task->value)
            ->where('is_enabled', true)
            ->orderBy('priority')
            ->orderBy('id')
            ->get()
            ->filter(function (AiTaskRoute $route) use ($task, $policy, $required) {
                $connection = $route->connection;

                if (! $connection instanceof AiConnection || ! $connection->isUsable()) {
                    return false;
                }

                if (! $connection->provider?->is_active) {
                    return false;
                }

                if ($route->ai_model_id !== null && $route->model === null) {
                    return false;
                }

                if (! $this->supports($connection, $required)) {
                    return false;
                }

                return $this->hostingAllowed($connection, $task, $policy);
            })
            ->values();
    }

    public function resolveModel(AiTaskRoute $route): ?string
    {
        return $route->model_override
            ?: $route->model?->model_id
            ?: $route->connection?->default_model;
    }

    /**
     * @param  array<int, string>  $required
     */
    private function supports(AiConnection $connection, array $required): bool
    {
        if ($required === []) {
            return true;
        }

        $capabilities = $connection->resolvedCapabilities();

        return array_diff($required, $capabilities) === [];
    }

    private function hostingAllowed(AiConnection $connection, AiTask $task, AiTaskPolicy $policy): bool
    {
        if ($connection->is_local) {
            return true;
        }

        if ($policy->allow_hosted) {
            return true;
        }

        return $task->dataClass() === 'operation';
    }
}
