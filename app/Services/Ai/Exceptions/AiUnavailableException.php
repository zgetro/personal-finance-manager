<?php

namespace App\Services\Ai\Exceptions;

use RuntimeException;

class AiUnavailableException extends RuntimeException
{
    public function __construct(
        public readonly string $safeMessage,
        public readonly string $category = 'unavailable',
        public readonly ?int $requestId = null,
    ) {
        parent::__construct($safeMessage);
    }
}
