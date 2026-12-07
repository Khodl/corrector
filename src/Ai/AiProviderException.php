<?php

namespace App\Ai;

/**
 * Any provider failure, with the provider's original exception as previous.
 * $retryable tells whether trying again later may succeed (rate limit, overload, network).
 */
class AiProviderException extends \RuntimeException
{
    public function __construct(string $message, public readonly bool $retryable = false, ?\Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
    }
}
