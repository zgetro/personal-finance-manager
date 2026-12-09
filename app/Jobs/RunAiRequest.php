<?php

namespace App\Jobs;

use App\Enums\AiRequestStatus;
use App\Enums\AiTask;
use App\Models\AiRequest;
use App\Services\Ai\AiPlanningAssistant;
use App\Services\Ai\AiRequestExecutor;
use App\Services\Ai\AiRuleGenerator;
use App\Services\Ai\Exceptions\AiUnavailableException;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Validation\ValidationException;
use Throwable;

class RunAiRequest implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 180;

    public function __construct(public int $requestId) {}

    public function handle(
        AiRequestExecutor $executor,
        AiPlanningAssistant $planning,
        AiRuleGenerator $rules,
    ): void {
        $request = AiRequest::query()
            ->with(['household', 'user'])
            ->find($this->requestId);

        if ($request === null) {
            return;
        }

        if (! in_array($request->status, [AiRequestStatus::Queued, AiRequestStatus::Running], true)) {
            return;
        }

        try {
            $execution = $executor->run($request);
        } catch (AiUnavailableException) {
            return;
        } catch (Throwable $exception) {
            $this->markFailed($request);

            throw $exception;
        }

        try {
            match (true) {
                $request->task->isPlanning() => $planning->finalize($execution),
                $request->task === AiTask::RuleGeneration => $rules->finalize($execution),
                default => $request->update([
                    'result' => ['text' => $execution->completion->text],
                ]),
            };
        } catch (AiUnavailableException|ValidationException) {
            // The finalizer already marked the request as failed.
        } catch (Throwable $exception) {
            $this->markFailed($request);

            throw $exception;
        }
    }

    private function markFailed(AiRequest $request): void
    {
        if ($request->fresh()?->status?->isPending() !== true) {
            return;
        }

        $request->update([
            'status' => AiRequestStatus::Failed,
            'error_category' => 'execution_error',
            'error_message' => 'The AI request could not be completed.',
            'completed_at' => now(),
        ]);
    }
}
