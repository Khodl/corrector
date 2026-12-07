<?php

namespace App\Ai;

/**
 * A provider's answer, with what is needed to audit it (raw request/response, usage, cost).
 */
final readonly class AiAnswer
{
    /**
     * @param array<string, mixed>|null $structuredOutput decoded JSON when an output schema was requested
     * @param array<string, mixed>      $rawRequest       request body sent (without credentials)
     * @param array<string, mixed>      $rawResponse      response body received
     */
    public function __construct(
        public string $model,
        public ?string $text,
        public ?array $structuredOutput,
        public ?string $stopReason,
        public bool $refused,
        public ?int $inputTokens,
        public ?int $outputTokens,
        public ?int $cacheReadInputTokens,
        public ?int $cacheCreationInputTokens,
        public ?string $costUsd,
        public ?string $requestId,
        public array $rawRequest,
        public array $rawResponse,
    ) {
    }
}
