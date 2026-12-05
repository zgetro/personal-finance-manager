<?php

namespace App\Services;

use App\Models\ApiUsageLog;
use App\Models\PluginDependency;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class ApiUsageLogger
{
    /**
     * Record a third-party API call without ever persisting the API key itself.
     */
    public function record(
        string $pluginKey,
        string $dependencyKey,
        string $method,
        string $endpoint,
        ?int $statusCode,
        bool $success,
        int $durationMs,
        ?string $error = null,
    ): ApiUsageLog {
        $dependency = PluginDependency::query()
            ->where('plugin_key', $pluginKey)
            ->where('key', $dependencyKey)
            ->first();

        $log = ApiUsageLog::create([
            'plugin_key' => $pluginKey,
            'dependency_key' => $dependencyKey,
            'method' => strtoupper($method),
            'endpoint' => Str::before($endpoint, '?'),
            'status_code' => $statusCode,
            'success' => $success,
            'duration_ms' => $durationMs,
            'api_key_fingerprint' => $dependency?->apiKeyFingerprint(),
            'error' => $error === null ? null : Str::limit($error, 500),
        ]);

        if ($dependency !== null && $dependency->status !== 'disabled') {
            $dependency->update([
                'status' => $success ? 'healthy' : 'unavailable',
                'status_message' => $success
                    ? 'Last API call succeeded.'
                    : ($error ?? 'The API call failed.'),
                'last_checked_at' => now(),
            ]);
        }

        return $log;
    }

    /**
     * @return array{
     *     calls_24h: int,
     *     failures_24h: int,
     *     last_call_at: string|null,
     *     recent: Collection<int, array<string, mixed>>
     * }
     */
    public function summary(string $pluginKey, int $limit = 8): array
    {
        $query = ApiUsageLog::query()->where('plugin_key', $pluginKey);
        $lastCall = (clone $query)->latest('created_at')->first();

        return [
            'calls_24h' => (clone $query)
                ->where('created_at', '>=', now()->subDay())
                ->count(),
            'failures_24h' => (clone $query)
                ->where('created_at', '>=', now()->subDay())
                ->where('success', false)
                ->count(),
            'last_call_at' => $lastCall?->created_at?->format('d M Y, H:i:s'),
            'recent' => (clone $query)
                ->latest('created_at')
                ->limit($limit)
                ->get()
                ->map(fn (ApiUsageLog $log) => [
                    'id' => $log->id,
                    'dependency_key' => $log->dependency_key,
                    'method' => $log->method,
                    'endpoint' => $log->endpoint,
                    'status_code' => $log->status_code,
                    'success' => $log->success,
                    'duration_ms' => $log->duration_ms,
                    'api_key_fingerprint' => $log->api_key_fingerprint,
                    'occurred_at' => $log->created_at?->format('d M Y, H:i:s'),
                ])
                ->values(),
        ];
    }
}
