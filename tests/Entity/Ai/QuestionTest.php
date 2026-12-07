<?php

namespace App\Tests\Entity\Ai;

use App\Ai\AiAnswer;
use App\Entity\Ai\Question;
use App\Entity\Ai\RemoteFile;
use App\Entity\File\StoredFile;
use App\Enum\Ai\QuestionStatus;
use PHPUnit\Framework\TestCase;

class QuestionTest extends TestCase
{
    public function testFingerprintDependsOnContentNotFileOrder(): void
    {
        $a = (new StoredFile())->setSha256(str_repeat('a', 64));
        $b = (new StoredFile())->setSha256(str_repeat('b', 64));

        $first = $this->question()->addFile($a)->addFile($b)->refreshFingerprint();
        $second = $this->question()->addFile($b)->addFile($a)->refreshFingerprint();
        $other = $this->question()->addFile($a)->setInputData(['élève' => 'Zoé'])->refreshFingerprint();

        self::assertSame($first->getFingerprint(), $second->getFingerprint());
        self::assertNotSame($first->getFingerprint(), $other->getFingerprint());
    }

    public function testRecordsAStructuredAnswer(): void
    {
        $question = $this->question()->setOutputSchema(['type' => 'object']);
        $question->markRunning(new \DateTimeImmutable('2026-12-06 10:00:00'));
        $question->recordAnswer($this->answer('{"note": 12}', ['note' => 12], 'end_turn'), new \DateTimeImmutable('2026-12-06 10:00:02.500'));

        self::assertSame(QuestionStatus::Succeeded, $question->getStatus());
        self::assertSame(['note' => 12], $question->getStructuredOutput());
        self::assertSame(2500, $question->getDurationMs());
        self::assertSame(1, $question->getAttempts());
    }

    public function testInvalidStructuredAnswerIsAFailureButKeepsTheRawResponse(): void
    {
        $question = $this->question()->setOutputSchema(['type' => 'object']);
        $question->markRunning(new \DateTimeImmutable());
        $question->recordAnswer($this->answer('{"note": 1', null, 'max_tokens'), new \DateTimeImmutable());

        self::assertSame(QuestionStatus::Failed, $question->getStatus());
        self::assertStringContainsString('max_tokens', (string) $question->getError());
        self::assertSame('{"note": 1', $question->getAnswerText());
        self::assertNotEmpty($question->getRawResponse());
    }

    public function testRefusal(): void
    {
        $question = $this->question()->setOutputSchema(['type' => 'object']);
        $question->markRunning(new \DateTimeImmutable());
        $question->recordAnswer($this->answer(null, null, 'refusal', true), new \DateTimeImmutable());

        self::assertSame(QuestionStatus::Refused, $question->getStatus());
        self::assertNull($question->getError());
    }

    public function testFindsTheLatestUsableRemoteCopy(): void
    {
        $now = new \DateTimeImmutable('2026-12-06 12:00:00');
        $file = new StoredFile();
        $expired = (new RemoteFile())->setProvider('anthropic')->setRemoteId('old')->setExpiresAt($now->modify('-1 day'))->setCreatedAt($now->modify('-31 days'));
        $deleted = (new RemoteFile())->setProvider('anthropic')->setRemoteId('deleted')->setDeletedAt($now)->setCreatedAt($now->modify('-1 hour'));
        $current = (new RemoteFile())->setProvider('anthropic')->setRemoteId('current')->setExpiresAt($now->modify('+29 days'))->setCreatedAt($now->modify('-1 day'));
        $otherProvider = (new RemoteFile())->setProvider('other')->setRemoteId('elsewhere')->setCreatedAt($now);
        $file->addRemoteFile($expired)->addRemoteFile($deleted)->addRemoteFile($current)->addRemoteFile($otherProvider);

        self::assertSame($current, $file->findUsableRemoteFile('anthropic', $now));
        self::assertNull((new StoredFile())->findUsableRemoteFile('anthropic', $now));
    }

    private function question(): Question
    {
        return (new Question())->setProvider('anthropic')->setModel('claude-opus-5-5')->setPrompt('Corrige la copie.');
    }

    /**
     * @param array<string, mixed>|null $structured
     */
    private function answer(?string $text, ?array $structured, string $stopReason, bool $refused = false): AiAnswer
    {
        return new AiAnswer('claude-opus-5-5', $text, $structured, $stopReason, $refused, 100, 20, 0, 0, '0.000800', 'req_1', ['model' => 'claude-opus-5-5'], ['stop_reason' => $stopReason]);
    }
}
