<?php

namespace App\Tests\Ai\Anthropic;

use App\Ai\AiAttachment;
use App\Ai\AiPrompt;
use App\Ai\AiProviderException;
use App\Ai\Anthropic\AnthropicProvider;
use PHPUnit\Framework\TestCase;

class AnthropicProviderTest extends TestCase
{
    public function testBuildsFilesDataAndSchemaBeforeThePrompt(): void
    {
        $schema = ['type' => 'object', 'properties' => ['note' => ['type' => 'number']], 'required' => ['note'], 'additionalProperties' => false];
        $params = (new AnthropicProvider())->buildMessageParams(new AiPrompt(
            model: 'claude-opus-5-5',
            prompt: 'Corrige la copie.',
            systemPrompt: 'Tu es correcteur.',
            outputSchema: $schema,
            attachments: [
                new AiAttachment('file_pdf', 'application/pdf', 'consigne.pdf'),
                new AiAttachment('file_png', 'image/png'),
                new AiAttachment('file_csv', 'text/csv'),
            ],
            effort: 'high',
            inputData: ['barème' => ['syntaxe' => 6]],
        ));

        $content = $params['messages'][0]['content'];
        self::assertSame(['type' => 'document', 'source' => ['type' => 'file', 'fileID' => 'file_pdf'], 'title' => 'consigne.pdf'], $content[0]);
        self::assertSame('image', $content[1]['type']);
        self::assertSame('document', $content[2]['type']);
        self::assertStringContainsString('"barème"', $content[3]['text']);
        self::assertSame(['type' => 'text', 'text' => 'Corrige la copie.'], $content[4]);
        self::assertSame('Tu es correcteur.', $params['system']);
        self::assertSame(['effort' => 'high', 'format' => ['type' => 'json_schema', 'schema' => $schema]], $params['outputConfig']);
        self::assertSame('default', $params['fallbacks']);
    }

    public function testFreeTextQuestionHasNoOutputConfigNorSystem(): void
    {
        $params = (new AnthropicProvider())->buildMessageParams(new AiPrompt('claude-opus-5-5', 'Hello'));

        self::assertArrayNotHasKey('outputConfig', $params);
        self::assertArrayNotHasKey('system', $params);
        self::assertCount(1, $params['messages'][0]['content']);
    }

    public function testRejectsUnsupportedFileTypes(): void
    {
        $this->expectException(AiProviderException::class);

        (new AnthropicProvider())->buildMessageParams(new AiPrompt('claude-opus-5-5', 'Lis ceci', attachments: [
            new AiAttachment('file_docx', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'),
        ]));
    }

    public function testMapsStructuredAnswerUsageAndCost(): void
    {
        $answer = (new AnthropicProvider())->mapResponse([
            'model' => 'claude-opus-5-5',
            'content' => [['type' => 'thinking', 'thinking' => ''], ['type' => 'text', 'text' => '{"note": 14.5, "appréciation": "Très bien"}']],
            'stop_reason' => 'end_turn',
            'usage' => ['input_tokens' => 1_000_000, 'output_tokens' => 100_000, 'cache_read_input_tokens' => 0],
        ], ['model' => 'claude-opus-5-5'], 'req_1', true);

        self::assertSame(['note' => 14.5, 'appréciation' => 'Très bien'], $answer->structuredOutput);
        self::assertFalse($answer->refused);
        self::assertSame('6.000000', $answer->costUsd); // 1M × $4 + 0.1M × $20
        self::assertSame('req_1', $answer->requestId);
    }

    public function testMapsRefusal(): void
    {
        $answer = (new AnthropicProvider())->mapResponse([
            'model' => 'claude-opus-5-5',
            'content' => [],
            'stop_reason' => 'refusal',
            'usage' => ['input_tokens' => 10, 'output_tokens' => 0],
        ], [], null, true);

        self::assertTrue($answer->refused);
        self::assertNull($answer->text);
        self::assertNull($answer->structuredOutput);
    }

    public function testTextLikeFilesAreUploadedAsPlainText(): void
    {
        self::assertSame('text/plain', AnthropicProvider::uploadContentType('text/markdown'));
        self::assertSame('text/plain', AnthropicProvider::uploadContentType('application/json'));
        self::assertSame('application/pdf', AnthropicProvider::uploadContentType('application/pdf'));
        self::assertSame('image/png', AnthropicProvider::uploadContentType('image/png'));
    }
}
