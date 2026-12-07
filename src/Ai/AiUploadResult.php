<?php

namespace App\Ai;

final readonly class AiUploadResult
{
    /**
     * @param array<string, mixed> $rawResponse
     */
    public function __construct(
        public string $remoteId,
        public ?\DateTimeImmutable $expiresAt,
        public array $rawResponse,
    ) {
    }
}
