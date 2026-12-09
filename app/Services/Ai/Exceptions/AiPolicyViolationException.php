<?php

namespace App\Services\Ai\Exceptions;

use RuntimeException;

class AiPolicyViolationException extends RuntimeException
{
    public function __construct(public readonly string $reason)
    {
        parent::__construct('AI request blocked by privacy policy: '.$reason);
    }
}
