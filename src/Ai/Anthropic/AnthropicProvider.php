<?php

namespace App\Ai\Anthropic;

use Anthropic\Client;
use Anthropic\Core\Exceptions\APIConnectionException;
use Anthropic\Core\Exceptions\APIException;
use Anthropic\Core\Exceptions\APIStatusException;
use Anthropic\Core\Exceptions\InternalServerException;
use Anthropic\Core\Exceptions\RateLimitException;
use Anthropic\Beta\Messages\MessageCreateParams;
use Anthropic\Core\FileParam;
use App\Ai\AiAnswer;
use App\Ai\AiPrompt;
use App\Ai\AiProviderException;
use App\Ai\AiProviderInterface;
use App\Ai\AiUploadResult;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Claude, through the official Anthropic PHP SDK: Messages API (structured outputs,
 * server-side refusal fallback) and Files API.
 */
class AnthropicProvider implements AiProviderInterface
{
    public const NAME = 'anthropic';

    /** Lets the API retry on another model when the requested one declines for policy reasons. */
    private const FALLBACK_BETA = 'server-side-fallback-2026-07-01';

    private const IMAGE_TYPES = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];

    private ?Client $client = null;

    public function __construct(
        #[Autowire('%env(default::ANTHROPIC_API_KEY)%')]
        #[\SensitiveParameter]
        private readonly ?string $apiKey = null,
        /** Seconds to keep uploaded files on Anthropic's side; null keeps them until deleted. */
        #[Autowire('%env(int:AI_REMOTE_FILE_TTL)%')]
        private readonly ?int $remoteFileTtl = null,
    ) {
    }

    public static function getName(): string
    {
        return self::NAME;
    }

    public function ask(AiPrompt $prompt): AiAnswer
    {
        $params = $this->buildMessageParams($prompt);

        try {
            $response = $this->client()->beta->messages->raw->create($params);
            $message = $response->parse();
        } catch (APIException $e) {
            throw $this->wrap($e, 'Anthropic message request failed');
        }

        $rawResponse = json_decode((string) json_encode($message, \JSON_THROW_ON_ERROR), true, flags: \JSON_THROW_ON_ERROR);

        return $this->mapResponse(
            $rawResponse,
            $this->wireRequest($params),
            $response->getRequestID(),
            null !== $prompt->outputSchema,
        );
    }

    public function uploadFile(string $absolutePath, string $filename, string $mimeType): AiUploadResult
    {
        $handle = fopen($absolutePath, 'r');
        if (false === $handle) {
            throw new AiProviderException(\sprintf('Cannot open "%s".', $absolutePath));
        }

        try {
            $metadata = $this->client()->files->upload(
                file: FileParam::fromResource($handle, $filename, self::uploadContentType($mimeType)),
                expiresInSeconds: $this->remoteFileTtl ?: null,
            );
        } catch (APIException $e) {
            throw $this->wrap($e, 'Anthropic file upload failed');
        } finally {
            if (\is_resource($handle)) {
                fclose($handle);
            }
        }

        return new AiUploadResult(
            $metadata->id,
            null !== $metadata->expiresAt ? \DateTimeImmutable::createFromInterface($metadata->expiresAt) : null,
            json_decode((string) json_encode($metadata, \JSON_THROW_ON_ERROR), true, flags: \JSON_THROW_ON_ERROR),
        );
    }

    public function deleteFile(string $remoteId): void
    {
        try {
            $this->client()->files->delete($remoteId);
        } catch (APIException $e) {
            throw $this->wrap($e, 'Anthropic file deletion failed');
        }
    }

    /**
     * Parameters for the SDK's raw beta messages call (camelCase keys, as the SDK expects).
     *
     * @return array<string, mixed>
     */
    public function buildMessageParams(AiPrompt $prompt): array
    {
        $content = [];
        foreach ($prompt->attachments as $attachment) {
            $source = ['type' => 'file', 'fileID' => $attachment->remoteId];
            if (\in_array($attachment->mimeType, self::IMAGE_TYPES, true)) {
                $content[] = ['type' => 'image', 'source' => $source];
            } elseif (self::isDocument($attachment->mimeType)) {
                $block = ['type' => 'document', 'source' => $source];
                if (null !== $attachment->title) {
                    $block['title'] = $attachment->title;
                }
                $content[] = $block;
            } else {
                throw new AiProviderException(\sprintf('Files of type "%s" cannot be sent to Claude (PDF, text and images only).', $attachment->mimeType));
            }
        }
        if (null !== $prompt->inputData) {
            $content[] = ['type' => 'text', 'text' => "<data>\n".json_encode(
                $prompt->inputData,
                \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES | \JSON_PRETTY_PRINT,
            )."\n</data>"];
        }
        // Files and data first, then the question: Claude answers better about documents placed before the request.
        $content[] = ['type' => 'text', 'text' => $prompt->prompt];

        $outputConfig = [];
        if (null !== $prompt->effort) {
            $outputConfig['effort'] = $prompt->effort;
        }
        if (null !== $prompt->outputSchema) {
            $outputConfig['format'] = ['type' => 'json_schema', 'schema' => $prompt->outputSchema];
        }

        $params = [
            'model' => $prompt->model,
            'maxTokens' => $prompt->maxTokens,
            'messages' => [['role' => 'user', 'content' => $content]],
            'fallbacks' => 'default',
            'betas' => [self::FALLBACK_BETA],
        ];
        if (null !== $prompt->systemPrompt && '' !== trim($prompt->systemPrompt)) {
            $params['system'] = $prompt->systemPrompt;
        }
        if ([] !== $outputConfig) {
            $params['outputConfig'] = $outputConfig;
        }

        return $params;
    }

    /**
     * Turns the decoded response body into an answer.
     *
     * @param array<string, mixed> $rawResponse
     * @param array<string, mixed> $rawRequest
     */
    public function mapResponse(array $rawResponse, array $rawRequest, ?string $requestId, bool $structured): AiAnswer
    {
        $texts = [];
        foreach ($rawResponse['content'] ?? [] as $block) {
            if ('text' === ($block['type'] ?? null)) {
                $texts[] = (string) ($block['text'] ?? '');
            }
        }
        $text = [] !== $texts ? implode("\n", $texts) : null;
        $stopReason = $rawResponse['stop_reason'] ?? null;
        $refused = 'refusal' === $stopReason;

        $structuredOutput = null;
        if ($structured && !$refused && null !== $text) {
            $decoded = json_decode($text, true);
            $structuredOutput = \is_array($decoded) ? $decoded : null;
        }

        $usage = $rawResponse['usage'] ?? [];
        $model = (string) ($rawResponse['model'] ?? $rawRequest['model'] ?? '');
        $input = isset($usage['input_tokens']) ? (int) $usage['input_tokens'] : null;
        $output = isset($usage['output_tokens']) ? (int) $usage['output_tokens'] : null;
        $cacheRead = isset($usage['cache_read_input_tokens']) ? (int) $usage['cache_read_input_tokens'] : null;
        $cacheCreation = isset($usage['cache_creation_input_tokens']) ? (int) $usage['cache_creation_input_tokens'] : null;

        return new AiAnswer(
            model: $model,
            text: $text,
            structuredOutput: $structuredOutput,
            stopReason: $stopReason,
            refused: $refused,
            inputTokens: $input,
            outputTokens: $output,
            cacheReadInputTokens: $cacheRead,
            cacheCreationInputTokens: $cacheCreation,
            costUsd: null !== $input && null !== $output
                ? AnthropicPricing::cost($model, $input, $output, $cacheRead ?? 0, $cacheCreation ?? 0)
                : null,
            requestId: $requestId,
            rawRequest: $rawRequest,
            rawResponse: $rawResponse,
        );
    }

    /**
     * Text-like files are uploaded as text/plain so they can be read as documents.
     */
    public static function uploadContentType(string $mimeType): string
    {
        return self::isDocument($mimeType) && 'application/pdf' !== $mimeType ? 'text/plain' : $mimeType;
    }

    private static function isDocument(string $mimeType): bool
    {
        return 'application/pdf' === $mimeType
            || str_starts_with($mimeType, 'text/')
            || \in_array($mimeType, ['application/json', 'application/xml', 'application/x-yaml', 'application/yaml'], true);
    }

    /**
     * The request as sent on the wire (snake_case body + beta header), serialized by the SDK itself.
     * Credentials are headers, so they are never part of it.
     *
     * @param array<string, mixed> $params
     *
     * @return array<string, mixed>
     */
    private function wireRequest(array $params): array
    {
        $betas = $params['betas'] ?? [];
        unset($params['betas']);
        try {
            [$body] = MessageCreateParams::parseRequest($params, null);
            $wire = json_decode((string) json_encode($body, \JSON_THROW_ON_ERROR), true, flags: \JSON_THROW_ON_ERROR);
        } catch (\Throwable) {
            $wire = $params; // SDK internals changed: keep the SDK-shaped parameters rather than nothing.
        }

        return ['anthropic-beta' => $betas] + (\is_array($wire) ? $wire : $params);
    }

    private function client(): Client
    {
        // Without a key, the SDK falls back to the other credentials it knows (`ant auth login` profile…).
        return $this->client ??= new Client(apiKey: '' !== (string) $this->apiKey ? $this->apiKey : null);
    }

    private function wrap(APIException $e, string $context): AiProviderException
    {
        $retryable = $e instanceof RateLimitException
            || $e instanceof InternalServerException
            || $e instanceof APIConnectionException;

        $detail = $e instanceof APIStatusException ? \sprintf('%s (%s)', $e->getMessage(), $e->getType()) : $e->getMessage();

        return new AiProviderException($context.': '.$detail, $retryable, $e);
    }
}
