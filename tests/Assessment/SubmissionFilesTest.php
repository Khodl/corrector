<?php

namespace App\Tests\Assessment;

use App\Ai\Storage\StoredFileManager;
use App\Assessment\SubmissionFiles;
use App\Entity\Ai\StoredFile;
use App\Entity\Assessment\Submission;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class SubmissionFilesTest extends TestCase
{
    public function testContentIsStoredAndAttachedUnderItsBaseName(): void
    {
        $stored = (new StoredFile())->setOriginalName('copie élève.txt');
        $manager = $this->createMock(StoredFileManager::class);
        $manager->expects(self::once())
            ->method('importContent')
            ->with('Réponse : O(n)', 'copie élève.txt', 'text/plain')
            ->willReturn($stored);

        $submission = new Submission();
        $file = (new SubmissionFiles($manager))->attachContent($submission, 'Réponse : O(n)', '../../etc/copie élève.txt', 'text/plain');

        self::assertSame($stored, $file);
        self::assertTrue($submission->getFiles()->contains($stored));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function refusedFiles(): iterable
    {
        yield 'empty content' => ['', 'vide.txt'];
        yield 'no name' => ['x', '  '];
        yield 'parent directory' => ['x', 'cours/..'];
        yield 'too large' => [str_repeat('a', SubmissionFiles::MAX_SIZE + 1), 'gros.bin'];
    }

    #[DataProvider('refusedFiles')]
    public function testFileIsRefused(string $content, string $fileName): void
    {
        $manager = $this->createMock(StoredFileManager::class);
        $manager->expects(self::never())->method('importContent');

        $this->expectException(\InvalidArgumentException::class);

        (new SubmissionFiles($manager))->attachContent(new Submission(), $content, $fileName);
    }
}
