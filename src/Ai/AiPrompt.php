<?php

namespace App\Ai;

/**
 * Everything a provider needs to answer one question.
 */
final readonly class AiPrompt
{
    /**
     * @param array<mixed>|null         $inputData    structured data sent as JSON along with the prompt
     * @param array<string, mixed>|null $outputSchema JSON Schema the answer must follow; null for a free-text answer
     * @param list<AiAttachment>        $attachments
     */
    public function __construct(
        public string $model,
        public string $prompt,
        public ?string $systemPrompt = null,
        public ?array $outputSchema = null,
        public array $attachments = [],
        public int $maxTokens = 16000,
        public ?string $effort = null,
        public ?array $inputData = null,
    ) {
    }
}
