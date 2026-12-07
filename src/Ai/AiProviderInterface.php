<?php

namespace App\Ai;

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * An external AI service. Implementations only talk to the provider:
 * storing requests and results is the job of {@see QuestionRunner}.
 */
#[AutoconfigureTag(self::TAG)]
interface AiProviderInterface
{
    public const TAG = 'app.ai_provider';

    /** Short identifier stored with every question and uploaded file ("anthropic"…). */
    public static function getName(): string;

    /**
     * @throws AiProviderException
     */
    public function ask(AiPrompt $prompt): AiAnswer;

    /**
     * @throws AiProviderException
     */
    public function uploadFile(string $absolutePath, string $filename, string $mimeType): AiUploadResult;

    /**
     * @throws AiProviderException
     */
    public function deleteFile(string $remoteId): void;
}
