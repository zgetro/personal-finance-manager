<?php

namespace App\Services\Ai\Dto;

final class AiCompletionRequest
{
    public function __construct(
        public string $prompt,
        public string $system = '',
        public bool $json = false,
        public int $maxTokens = 1024,
        public float $temperature = 0.2,
    ) {}
}
