<?php

namespace App\Ai;

/**
 * A file already uploaded to the provider, referenced by its remote id in a prompt.
 */
final readonly class AiAttachment
{
    public function __construct(
        public string $remoteId,
        public string $mimeType,
        public ?string $title = null,
    ) {
    }
}
