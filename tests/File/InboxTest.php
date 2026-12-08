<?php

namespace App\Tests\File;

use App\Entity\File\InboxFile;
use App\Entity\File\StoredFile;
use App\File\FileStorage;
use App\File\Inbox;
use App\Repository\File\InboxFileRepository;
use App\Repository\File\StoredFileRepository;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;

class InboxTest extends TestCase
{
    /** @var list<string> */
    private array $tempFiles = [];

    /** @var array<string, StoredFile> stored by content hash, as FileStorage would */
    private array $stored = [];

    protected function tearDown(): void
    {
        array_map('unlink', array_filter($this->tempFiles, 'is_file'));
    }

    public function testLooseFileIsAddedWithoutOrigin(): void
    {
        $import = $this->inbox()->addUpload($this->upload('copie élève.pdf', '%PDF-1.4 copie'));

        self::assertSame([], $import->skipped);
        self::assertCount(1, $import->added);
        self::assertSame('copie élève.pdf', $import->added[0]->getFileName());
        self::assertNull($import->added[0]->getOrigin());
    }

    public function testArchiveIsUnpackedWithTheFoldersAsOrigin(): void
    {
        $zip = $this->zip([
            'Dupré Élodie_101_assignsubmission_file_/copie.pdf' => '%PDF-1.4 Élodie',
            'Smith Anna_102_assignsubmission_file_/src/index.php' => '<?php echo "Anna";',
            'Smith Anna_102_assignsubmission_file_/' => null,
            '__MACOSX/Smith Anna_102_assignsubmission_file_/._index.php' => 'junk',
            '.DS_Store' => 'junk',
            'Dupré Élodie_101_assignsubmission_file_/Thumbs.db' => 'junk',
            'Vide_103_assignsubmission_file_/vide.txt' => '',
        ]);

        $import = $this->inbox()->addUpload($this->upload('rendus TP3.zip', (string) file_get_contents($zip)));

        self::assertSame(
            [
                ['copie.pdf', 'rendus TP3.zip › Dupré Élodie_101_assignsubmission_file_/copie.pdf'],
                ['index.php', 'rendus TP3.zip › Smith Anna_102_assignsubmission_file_/src/index.php'],
            ],
            array_map(fn (InboxFile $f) => [$f->getFileName(), $f->getOrigin()], $import->added),
        );
        self::assertCount(1, $import->skipped, 'Only the empty file is reported; folders and system files are left out silently.');
        self::assertStringContainsString('Vide_103_assignsubmission_file_/vide.txt', $import->skipped[0]);
    }

    public function testTooLargeEntryIsSkippedAndTheRestKept(): void
    {
        $zip = $this->zip([
            'gros.bin' => str_repeat('a', FileStorage::MAX_SIZE + 1),
            'petit.txt' => 'ok',
        ]);

        $import = $this->inbox()->addArchive($zip, 'archive.zip');

        self::assertSame(['petit.txt'], array_map(fn (InboxFile $f) => $f->getFileName(), $import->added));
        self::assertStringContainsString('gros.bin: larger than 10 MB', $import->skipped[0]);
    }

    public function testBrokenArchiveIsReported(): void
    {
        $import = $this->inbox()->addUpload($this->upload('rendus.zip', 'not a zip at all'));

        self::assertSame([], $import->added);
        self::assertSame(['rendus.zip: not a readable ZIP archive'], $import->skipped);
    }

    public function testContentAlreadyInTheInboxIsNotAddedTwice(): void
    {
        $waiting = (new InboxFile())->setFileName('copie.pdf');
        $inboxFiles = $this->createStub(InboxFileRepository::class);
        $inboxFiles->method('findOneByStoredFile')->willReturn($waiting);

        $import = $this->inbox($inboxFiles)->addContent('%PDF', 'copie (1).pdf');

        self::assertSame([], $import->added);
        self::assertSame(['copie (1).pdf: already in the inbox'], $import->skipped);
    }

    public function testDiscardDeletesTheContentOnlyWhenNothingElseUsesIt(): void
    {
        foreach ([false => 2, true => 1] as $used => $removals) {
            $file = (new InboxFile())->setStoredFile(new StoredFile())->setFileName('copie.pdf');
            $storedFiles = $this->createStub(StoredFileRepository::class);
            $storedFiles->method('isUsed')->willReturn((bool) $used);
            $em = $this->createMock(EntityManagerInterface::class);
            $em->expects(self::exactly($removals))->method('remove');

            $this->inbox(null, $storedFiles, $em)->discard($file);
        }
    }

    private function inbox(?InboxFileRepository $inboxFiles = null, ?StoredFileRepository $storedFiles = null, ?EntityManagerInterface $em = null): Inbox
    {
        $storage = $this->createStub(FileStorage::class);
        $storage->method('storeContent')->willReturnCallback(function (string $content, string $name) {
            if ('' === $content || \strlen($content) > FileStorage::MAX_SIZE) {
                throw new \InvalidArgumentException(\sprintf('The file "%s" is empty or too large.', $name));
            }

            return $this->stored[hash('sha256', $content)] ??= (new StoredFile())->setOriginalName($name)->setSha256(hash('sha256', $content));
        });

        return new Inbox(
            $storage,
            $em ?? $this->createStub(EntityManagerInterface::class),
            $inboxFiles ?? $this->createStub(InboxFileRepository::class),
            $storedFiles ?? $this->createStub(StoredFileRepository::class),
        );
    }

    /** @param array<string, string|null> $entries null for a folder */
    private function zip(array $entries): string
    {
        $path = $this->tempFiles[] = (string) tempnam(sys_get_temp_dir(), 'inbox-test');
        $zip = new \ZipArchive();
        $zip->open($path, \ZipArchive::OVERWRITE);
        foreach ($entries as $name => $content) {
            null === $content ? $zip->addEmptyDir(rtrim($name, '/')) : $zip->addFromString($name, $content);
        }
        $zip->close();

        return $path;
    }

    private function upload(string $name, string $content): UploadedFile
    {
        $path = $this->tempFiles[] = (string) tempnam(sys_get_temp_dir(), 'inbox-upload');
        file_put_contents($path, $content);

        return new UploadedFile($path, $name, null, null, true);
    }
}
