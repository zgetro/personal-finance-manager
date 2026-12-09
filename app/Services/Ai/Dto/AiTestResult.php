<?php

namespace App\Services\Ai\Dto;

use App\Enums\AiRequestStatus;

final class AiTestResult
{
    public function __construct(
        public AiRequestStatus $status,
        public ?string $errorCategory,
        public ?string $modelUsed,
        public int $latencyMs,
        public string $message,
        public int $inputTokens = 0,
        public int $outputTokens = 0,
    ) {}

    public static function success(string $model, int $latencyMs, int $inputTokens = 0, int $outputTokens = 0): self
    {
        return new self(
            AiRequestStatus::Success,
            null,
            $model,
            $latencyMs,
            sprintf('Connected · %s answered in %s s', $model, number_format($latencyMs / 1000, 1)),
            $inputTokens,
            $outputTokens,
        );
    }

    public static function failure(string $category, string $message, int $latencyMs = 0): self
    {
        return new self(AiRequestStatus::Failed, $category, null, $latencyMs, $message);
    }

    public function isSuccess(): bool
    {
        return $this->status === AiRequestStatus::Success;
    }
}
