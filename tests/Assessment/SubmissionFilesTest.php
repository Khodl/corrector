<?php

namespace App\Tests\Assessment;

use App\Assessment\SubmissionFiles;
use App\Entity\Assessment\Submission;
use App\Entity\Assessment\Test;
use App\Entity\File\StoredFile;
use App\Entity\File\InboxFile;
use App\File\FileStorage;
use App\File\Inbox;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Validator\Validation;

class SubmissionFilesTest extends TestCase
{
    public function testContentIsStoredAndAttachedUnderItsBaseName(): void
    {
        $stored = self::file('copie élève.txt');
        $storage = $this->createMock(FileStorage::class);
        $storage->expects(self::once())
            ->method('storeContent')
            ->with('Réponse : O(n)', 'copie élève.txt', 'text/plain')
            ->willReturn($stored);

        $submission = self::submission(maxFiles: 1);
        $file = (new SubmissionFiles($storage, $this->createStub(Inbox::class)))->attachContent($submission, 'Réponse : O(n)', '../../etc/copie élève.txt', 'text/plain');

        self::assertSame($stored, $file);
        self::assertTrue($submission->getFiles()->contains($stored));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function refusedNames(): iterable
    {
        yield 'no name' => ['  '];
        yield 'parent directory' => ['cours/..'];
    }

    #[DataProvider('refusedNames')]
    public function testBadNameIsRefused(string $fileName): void
    {
        $storage = $this->createMock(FileStorage::class);
        $storage->expects(self::never())->method('storeContent');

        $this->expectException(\InvalidArgumentException::class);

        (new SubmissionFiles($storage, $this->createStub(Inbox::class)))->attachContent(self::submission(maxFiles: 1), 'x', $fileName);
    }

    public function testOneFileByDefault(): void
    {
        $storage = $this->createStub(FileStorage::class);
        $storage->method('storeContent')->willReturnCallback(fn (string $c, string $name) => self::file($name));
        $files = new SubmissionFiles($storage, $this->createStub(Inbox::class));
        $submission = self::submission();

        self::assertSame(1, $submission->getMaxFiles(), 'A new test accepts one file.');
        self::assertSame(1, $files->remainingSlots($submission));

        $files->attachContent($submission, 'a', 'copie.txt');
        self::assertSame(0, $files->remainingSlots($submission));

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('accepts 1 file per submission');
        $files->attachContent($submission, 'b', 'autre.txt');
    }

    public function testRoomForSeveralFilesWithOrWithoutReplacing(): void
    {
        $files = new SubmissionFiles($this->createStub(FileStorage::class), $this->createStub(Inbox::class));
        $submission = self::submission(maxFiles: 3);
        $submission->addFile(self::file('schéma.pdf'))->addFile(self::file('code.php'));

        $files->checkRoomFor($submission, 1);
        $files->checkRoomFor($submission, 3, removing: 2);

        $this->expectException(\InvalidArgumentException::class);
        $files->checkRoomFor($submission, 2);
    }

    public function testSameContentAttachedTwiceCountsOnce(): void
    {
        $same = self::file('copie.pdf');
        $storage = $this->createStub(FileStorage::class);
        $storage->method('storeContent')->willReturn($same);
        $files = new SubmissionFiles($storage, $this->createStub(Inbox::class));
        $submission = self::submission(maxFiles: 1);

        $files->attachContent($submission, '%PDF', 'copie.pdf');
        $files->attachContent($submission, '%PDF', 'copie (1).pdf');

        self::assertCount(1, $submission->getFiles());
    }

    public function testInboxFilesAreAttachedAllOrNothingAndLeaveTheInbox(): void
    {
        $inbox = $this->createMock(Inbox::class);
        $files = new SubmissionFiles($this->createStub(FileStorage::class), $inbox);
        $submission = self::submission(maxFiles: 2);
        $old = self::file('ancienne-copie.pdf');
        $submission->addFile($old);
        $pdf = self::inboxFile('copie élève.pdf');
        $php = self::inboxFile('index.php');

        $inbox->expects(self::exactly(2))->method('take');

        try {
            $files->attachFromInbox($submission, [$pdf, $php]);
            self::fail('1 + 2 files do not fit in 2.');
        } catch (\InvalidArgumentException) {
            self::assertSame([$old], $submission->getFiles()->toArray(), 'Nothing changed.');
        }

        $removed = $files->attachFromInbox($submission, [$pdf, $php], replaceExisting: true);

        self::assertSame(['ancienne-copie.pdf'], $removed);
        self::assertSame([$pdf->getStoredFile(), $php->getStoredFile()], array_values($submission->getFiles()->toArray()));
    }

    public function testSameInboxContentTwiceCountsOnce(): void
    {
        $files = new SubmissionFiles($this->createStub(FileStorage::class), $this->createStub(Inbox::class));
        $submission = self::submission(maxFiles: 1);
        $stored = self::file('copie.pdf');
        $first = (new InboxFile())->setStoredFile($stored)->setFileName('copie.pdf');
        $again = (new InboxFile())->setStoredFile($stored)->setFileName('copie (1).pdf');

        $files->attachFromInbox($submission, [$first, $again]);

        self::assertCount(1, $submission->getFiles());
    }

    private static function inboxFile(string $name): InboxFile
    {
        return (new InboxFile())->setStoredFile(self::file($name))->setFileName($name);
    }

    public function testValidationRefusesMoreFilesThanTheTestAccepts(): void
    {
        $validator = Validation::createValidatorBuilder()->enableAttributeMapping()->getValidator();
        $submission = self::submission(maxFiles: 1);
        $submission->addFile(self::file('a.pdf'))->addFile(self::file('b.pdf'));

        $violations = $validator->validateProperty($submission, 'files');
        $all = $validator->validate($submission);

        self::assertCount(0, $violations);
        self::assertContains('submission.too_many_files', array_map(fn ($v) => $v->getMessageTemplate(), iterator_to_array($all)));

        // Lowering the test's limit below the files already handed in is refused too.
        $test = $submission->getTest();
        $test->setMaxFiles(2);
        self::assertCount(0, $validator->validate($test));
        $test->setMaxFiles(1);
        self::assertSame('test.max_files_below_submissions', $validator->validate($test)[0]->getMessageTemplate());
    }

    private static function submission(int $maxFiles = 1): Submission
    {
        $test = (new Test())->setTitle('Évaluation finale');
        if (1 !== $maxFiles) {
            $test->setMaxFiles($maxFiles);
        }
        $submission = new Submission();
        $test->addSubmission($submission);

        return $submission;
    }

    private static function file(string $name): StoredFile
    {
        return (new StoredFile())->setOriginalName($name)->setSha256(hash('sha256', $name));
    }
}
