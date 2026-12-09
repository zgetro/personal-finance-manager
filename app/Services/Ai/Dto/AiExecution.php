<?php

namespace App\Services\Ai\Dto;

use App\Models\AiConnection;
use App\Models\AiModel;
use App\Models\AiRequest;

final class AiExecution
{
    /**
     * @param  array<string, mixed>  $payload
     */
    public function __construct(
        public AiRequest $request,
        public AiCompletionResult $completion,
        public AiConnection $connection,
        public ?AiModel $model,
        public string $modelId,
        public array $payload,
        public string $policyVersion,
    ) {}
}
