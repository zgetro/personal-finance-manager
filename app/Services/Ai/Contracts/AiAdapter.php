<?php

namespace App\Services\Ai\Contracts;

use App\Models\AiConnection;
use App\Services\Ai\Dto\AiCompletionRequest;
use App\Services\Ai\Dto\AiCompletionResult;
use App\Services\Ai\Dto\AiTestResult;

interface AiAdapter
{
    public function test(AiConnection $connection, ?string $model): AiTestResult;

    public function complete(AiConnection $connection, string $model, AiCompletionRequest $request): AiCompletionResult;

    /**
     * @return array<int, array{id: string, display_name: string, capabilities: array<int, string>}>
     */
    public function listModels(AiConnection $connection): array;
}
