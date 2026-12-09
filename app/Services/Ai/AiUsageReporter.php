<?php

namespace App\Services\Ai;

use App\Enums\AiRequestStatus;
use App\Models\AiRequest;
use App\Models\AiUsageRecord;
use Illuminate\Database\Eloquent\Builder;

class AiUsageReporter
{
    /**
     * @param  Builder<AiRequest>  $query
     * @return array{requests: int, input_tokens: int, output_tokens: int, total_tokens: int, failures: int, blocked: int, cost_minor: int}
     */
    public function summary(Builder $query): array
    {
        $ids = (clone $query)->select('id');

        $usage = AiUsageRecord::query()
            ->whereIn('ai_request_id', $ids)
            ->selectRaw('COALESCE(SUM(input_tokens), 0) as input_tokens')
            ->selectRaw('COALESCE(SUM(output_tokens), 0) as output_tokens')
            ->selectRaw('COALESCE(SUM(total_tokens), 0) as total_tokens')
            ->selectRaw('COALESCE(SUM(cost_minor), 0) as cost_minor')
            ->first();

        return [
            'requests' => (clone $query)->count(),
            'input_tokens' => (int) ($usage->input_tokens ?? 0),
            'output_tokens' => (int) ($usage->output_tokens ?? 0),
            'total_tokens' => (int) ($usage->total_tokens ?? 0),
            'failures' => (clone $query)->whereIn('status', [
                AiRequestStatus::Failed->value,
                AiRequestStatus::TimedOut->value,
                AiRequestStatus::Cancelled->value,
                AiRequestStatus::NoProvider->value,
            ])->count(),
            'blocked' => (clone $query)->where('status', AiRequestStatus::BlockedByPolicy->value)->count(),
            'cost_minor' => (int) ($usage->cost_minor ?? 0),
        ];
    }
}
