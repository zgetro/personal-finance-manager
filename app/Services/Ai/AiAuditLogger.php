<?php

namespace App\Services\Ai;

use App\Enums\AiTask;
use App\Models\AiAuditLog;
use App\Models\AiConnection;
use App\Models\AiRule;
use App\Models\AiRuleCandidate;
use App\Models\Household;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class AiAuditLogger
{
    /**
     * @param  array<string, mixed>  $meta
     */
    public function record(
        ?Household $household,
        ?User $user,
        string $event,
        ?Model $subject = null,
        array $meta = [],
    ): AiAuditLog {
        return AiAuditLog::record($household, $user, $event, $subject, $this->scrub($meta));
    }

    /**
     * @param  array<string, mixed>  $meta
     */
    public function connectionEvent(?Household $household, ?User $user, string $event, AiConnection $connection, array $meta = []): AiAuditLog
    {
        return $this->record($household, $user, $event, $connection, [
            'connection' => $connection->name,
            'provider' => $connection->provider?->key,
            ...$meta,
        ]);
    }

    public function taskEvent(?Household $household, ?User $user, AiTask $task, string $event, array $meta = []): AiAuditLog
    {
        return $this->record($household, $user, $event, null, ['task' => $task->value, ...$meta]);
    }

    public function ruleEvent(?Household $household, ?User $user, string $event, AiRuleCandidate|AiRule $rule, array $meta = []): AiAuditLog
    {
        return $this->record($household, $user, $event, $rule, [
            'rule_type' => $rule->rule_type,
            'title' => $rule->title,
            'version' => $rule->version,
            ...$meta,
        ]);
    }

    /**
     * Remove any key that looks like a credential or raw financial payload.
     *
     * @param  array<string, mixed>  $meta
     * @return array<string, mixed>
     */
    private function scrub(array $meta): array
    {
        $blocked = ['api_key', 'secret', 'credential', 'password', 'prompt', 'response', 'payload'];

        return collect($meta)
            ->reject(fn ($value, $key) => in_array(strtolower((string) $key), $blocked, true))
            ->all();
    }
}
