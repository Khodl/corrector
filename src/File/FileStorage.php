<?php

namespace App\File;

use App\Entity\File\StoredFile;
use App\Entity\File\StoredFileContent;
use App\Repository\File\StoredFileRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Mime\MimeTypes;

/**
 * Stores files in the database (StoredFile + StoredFileContent), once per content: storing the same bytes again
 * returns the existing StoredFile. Use it from anywhere that needs files; link the StoredFile to your entity.
 */
class FileStorage
{
    /** Hard limit per file: the whole database is 1 GB on the Heroku essential-0 plan. */
    public const MAX_SIZE = 10 * 1024 * 1024;

    public function __construct(
        private readonly StoredFileRepository $repository,
        private readonly EntityManagerInterface $entityManager,
        #[Autowire('%kernel.cache_dir%/files')]
        private readonly string $localCopyDir,
    ) {
    }

    /**
     * Stores a file from the disk (e.g. an uploaded file's temporary path). Not flushed.
     *
     * @throws \InvalidArgumentException when the file cannot be read, is empty or too large
     */
    public function store(string $path, ?string $originalName = null, ?string $mimeType = null): StoredFile
    {
        if (!is_file($path) || !is_readable($path)) {
            throw new \InvalidArgumentException(\sprintf('File "%s" cannot be read.', $path));
        }
        $originalName ??= basename($path);
        self::checkSize((int) filesize($path), $originalName);

        return $this->doStore((string) file_get_contents($path), $originalName, $mimeType ?? self::guessMimeType($path, $originalName));
    }

    /**
     * Stores in-memory content (text from MCP, decoded base64, generated files…). Not flushed.
     *
     * @throws \InvalidArgumentException when the content is empty or too large
     */
    public function storeContent(string $content, string $originalName, ?string $mimeType = null): StoredFile
    {
        self::checkSize(\strlen($content), $originalName);
        if (null === $mimeType) {
            // Guessing needs a file: content sniffing first, then the extension.
            $filesystem = new Filesystem();
            $tmp = $filesystem->tempnam(sys_get_temp_dir(), 'file_');
            try {
                $filesystem->dumpFile($tmp, $content);
                $mimeType = self::guessMimeType($tmp, $originalName);
            } finally {
                $filesystem->remove($tmp);
            }
        }

        return $this->doStore($content, $originalName, $mimeType);
    }

    /**
     * @throws FileContentMissingException
     */
    public function read(StoredFile $file): string
    {
        $content = $file->getContent() ?? throw new FileContentMissingException($file);

        return $content->getData();
    }

    /**
     * A local copy of the file, for libraries that need a path (uploads to AI providers).
     * Kept in the cache directory, named after the content hash; rebuilt from the database when missing.
     *
     * @throws FileContentMissingException
     */
    public function localPath(StoredFile $file): string
    {
        $extension = strtolower((string) preg_replace('/[^A-Za-z0-9]/', '', pathinfo((string) $file->getOriginalName(), \PATHINFO_EXTENSION)));
        $path = $this->localCopyDir.'/'.$file->getSha256().('' !== $extension ? '.'.$extension : '');
        if (!is_file($path)) {
            (new Filesystem())->dumpFile($path, $this->read($file));
        }

        return $path;
    }

    /**
     * Content sniffing first; when it only says "text" or "binary", the extension is more precise (.md, .csv…).
     */
    public static function guessMimeType(string $path, string $originalName): string
    {
        $mimeTypes = MimeTypes::getDefault();
        $guessed = $mimeTypes->guessMimeType($path) ?? 'application/octet-stream';
        if (\in_array($guessed, ['text/plain', 'application/octet-stream'], true)) {
            $byExtension = $mimeTypes->getMimeTypes(strtolower(pathinfo($originalName, \PATHINFO_EXTENSION)))[0] ?? null;
            if (null !== $byExtension && ('application/octet-stream' === $guessed || str_starts_with($byExtension, 'text/'))) {
                return $byExtension;
            }
        }

        return $guessed;
    }

    private function doStore(string $content, string $originalName, string $mimeType): StoredFile
    {
        $sha256 = hash('sha256', $content);

        $file = $this->repository->findOneBy(['sha256' => $sha256]);
        if (null !== $file) {
            // Same content already stored: keep a single copy, and restore its bytes if they were lost.
            if (!$file->hasContent()) {
                $file->setContent(new StoredFileContent($content));
            }

            return $file;
        }

        $file = (new StoredFile())
            ->setOriginalName($originalName)
            ->setMimeType($mimeType)
            ->setSize(\strlen($content))
            ->setSha256($sha256)
            ->setContent(new StoredFileContent($content));
        $this->entityManager->persist($file);

        return $file;
    }

    private static function checkSize(int $size, string $name): void
    {
        if (0 === $size) {
            throw new \InvalidArgumentException(\sprintf('The file "%s" is empty.', $name));
        }
        if ($size > self::MAX_SIZE) {
            throw new \InvalidArgumentException(\sprintf('The file "%s" is larger than %d MB.', $name, self::MAX_SIZE / 1024 / 1024));
        }
    }
}
