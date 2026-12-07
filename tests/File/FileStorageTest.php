<?php

namespace App\Tests\File;

use App\Entity\File\StoredFile;
use App\Entity\File\StoredFileContent;
use App\File\FileContentMissingException;
use App\File\FileStorage;
use App\Repository\File\StoredFileRepository;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;

class FileStorageTest extends TestCase
{
    private string $cacheDir;

    protected function setUp(): void
    {
        $this->cacheDir = sys_get_temp_dir().'/file-storage-test-'.bin2hex(random_bytes(4));
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->cacheDir);
    }

    public function testNewContentIsStoredWithItsMetadata(): void
    {
        $em = $this->createMock(EntityManagerInterface::class);
        $em->expects(self::once())->method('persist')->with(self::isInstanceOf(StoredFile::class));

        $file = $this->storage(null, $em)->storeContent("Réponse : j'utilise une boucle for.\n", 'réponse.txt');

        self::assertSame('réponse.txt', $file->getOriginalName());
        self::assertSame('text/plain', $file->getMimeType());
        self::assertSame(\strlen("Réponse : j'utilise une boucle for.\n"), $file->getSize());
        self::assertSame(hash('sha256', "Réponse : j'utilise une boucle for.\n"), $file->getSha256());
        self::assertSame("Réponse : j'utilise une boucle for.\n", $this->storage()->read($file));
    }

    public function testSameContentIsStoredOnce(): void
    {
        $existing = (new StoredFile())->setOriginalName('copie.php')->setSha256(hash('sha256', '<?php'))->setContent(new StoredFileContent('<?php'));
        $em = $this->createMock(EntityManagerInterface::class);
        $em->expects(self::never())->method('persist');

        self::assertSame($existing, $this->storage($existing, $em)->storeContent('<?php', 'autre-nom.php'));
    }

    public function testLostContentIsRestoredWhenStoredAgain(): void
    {
        $lost = (new StoredFile())->setOriginalName('copie.pdf')->setSha256(hash('sha256', '%PDF-1.4'));

        try {
            $this->storage()->read($lost);
            self::fail('Reading a file without content must fail.');
        } catch (FileContentMissingException $e) {
            self::assertSame($lost, $e->storedFile);
        }

        $this->storage($lost)->storeContent('%PDF-1.4', 'copie.pdf');

        self::assertSame('%PDF-1.4', $this->storage()->read($lost));
    }

    public function testEmptyOrTooLargeFilesAreRefused(): void
    {
        foreach (['' => 'vide.txt', str_repeat('a', FileStorage::MAX_SIZE + 1) => 'gros.bin'] as $content => $name) {
            try {
                $this->storage()->storeContent((string) $content, $name);
                self::fail(\sprintf('"%s" should be refused.', $name));
            } catch (\InvalidArgumentException) {
                self::addToAssertionCount(1);
            }
        }
    }

    public function testContentReadFromTheDatabaseIsAStream(): void
    {
        $content = new StoredFileContent();
        $stream = fopen('php://memory', 'r+');
        fwrite($stream, "\x89PNG binaire é");
        (new \ReflectionProperty(StoredFileContent::class, 'data'))->setValue($content, $stream);

        self::assertSame("\x89PNG binaire é", $content->getData());
        self::assertSame("\x89PNG binaire é", $content->getData(), 'Readable twice.');
    }

    public function testLocalCopyForProvidersIsRebuiltFromTheDatabase(): void
    {
        $file = (new StoredFile())->setOriginalName('schéma.png')->setSha256(hash('sha256', 'png'))->setContent(new StoredFileContent('png'));

        $path = $this->storage()->localPath($file);

        self::assertSame($this->cacheDir.'/'.hash('sha256', 'png').'.png', $path);
        self::assertSame('png', file_get_contents($path));
    }

    private function storage(?StoredFile $existing = null, ?EntityManagerInterface $em = null): FileStorage
    {
        $repository = $this->createStub(StoredFileRepository::class);
        $repository->method('findOneBy')->willReturn($existing);

        return new FileStorage($repository, $em ?? $this->createStub(EntityManagerInterface::class), $this->cacheDir);
    }
}
