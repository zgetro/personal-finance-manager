<?php

namespace App\Services\Ai\Dto;

use App\Enums\AiTokenSource;

final class AiCompletionResult
{
    /**
     * @param  array<string, mixed>  $meta
     */
    public function __construct(
        public string $text,
        public string $model,
        public int $inputTokens = 0,
        public int $outputTokens = 0,
        public AiTokenSource $tokenSource = AiTokenSource::Unavailable,
        public array $meta = [],
    ) {}

    public function totalTokens(): int
    {
        return $this->inputTokens + $this->outputTokens;
    }
}
