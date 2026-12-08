<?php

namespace App\File;

use App\Entity\File\InboxFile;
use App\Repository\File\InboxFileRepository;
use App\Repository\File\StoredFileRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * The inbox: files uploaded in bulk, waiting to be attached somewhere (e.g. to submissions, by Claude through MCP).
 * ZIP archives are unpacked: each file inside becomes an inbox file, with its path in the archive as origin.
 *
 * Files are saved one by one (flushed as they come), so a large archive does not pile up in memory.
 */
class Inbox
{
    /** Largest archive accepted (each file inside is still limited to FileStorage::MAX_SIZE). */
    public const MAX_ARCHIVE_SIZE = 64 * 1024 * 1024;
    public const MAX_ARCHIVE_ENTRIES = 500;
    /** Bytes an archive may unpack to, all files together (against ZIP bombs). */
    public const MAX_UNPACKED_SIZE = 256 * 1024 * 1024;

    /** Files that archives carry but nobody handed in. */
    private const JUNK = ['thumbs.db', 'desktop.ini'];

    public function __construct(
        private readonly FileStorage $fileStorage,
        private readonly EntityManagerInterface $em,
        private readonly InboxFileRepository $inboxFiles,
        private readonly StoredFileRepository $storedFiles,
    ) {
    }

    /**
     * Adds an uploaded file, or the files of an uploaded ZIP archive.
     */
    public function addUpload(UploadedFile $upload): InboxImport
    {
        $name = self::baseName($upload->getClientOriginalName());
        if (!$upload->isValid()) {
            return self::skip($name, $upload->getErrorMessage());
        }
        if (self::isArchive($name, (string) $upload->getMimeType())) {
            return $this->addArchive($upload->getPathname(), $name);
        }

        return $this->addContent((string) file_get_contents($upload->getPathname()), $name);
    }

    /**
     * Adds one file. Content already waiting in the inbox is not added twice.
     */
    public function addContent(string $content, string $fileName, ?string $origin = null): InboxImport
    {
        $label = $origin ?? $fileName;
        try {
            $stored = $this->fileStorage->storeContent($content, $fileName);
        } catch (\InvalidArgumentException $e) {
            return self::skip($label, $e->getMessage());
        }
        if (null !== $this->inboxFiles->findOneByStoredFile($stored)) {
            return self::skip($label, 'already in the inbox');
        }

        $file = (new InboxFile())->setStoredFile($stored)->setFileName($fileName)->setOrigin($origin);
        $this->em->persist($file);
        $this->em->flush();
        // The bytes are saved: let them go from memory.
        if (null !== $stored->getContent() && $this->em->contains($stored->getContent())) {
            $this->em->detach($stored->getContent());
        }

        $import = new InboxImport();
        $import->added[] = $file;

        return $import;
    }

    /**
     * Adds every file of a ZIP archive, skipping folders, system files (__MACOSX, .DS_Store…), empty or
     * too large files, and files protected by a password.
     */
    public function addArchive(string $path, string $archiveName): InboxImport
    {
        $import = new InboxImport();
        if (filesize($path) > self::MAX_ARCHIVE_SIZE) {
            return self::skip($archiveName, \sprintf('archives are limited to %d MB', self::MAX_ARCHIVE_SIZE / 1024 / 1024));
        }
        $zip = new \ZipArchive();
        if (true !== $zip->open($path, \ZipArchive::RDONLY)) {
            return self::skip($archiveName, 'not a readable ZIP archive');
        }
        try {
            if ($zip->numFiles > self::MAX_ARCHIVE_ENTRIES) {
                return self::skip($archiveName, \sprintf('more than %d files in the archive', self::MAX_ARCHIVE_ENTRIES));
            }
            $unpacked = 0;
            for ($i = 0; $i < $zip->numFiles; ++$i) {
                $stat = $zip->statIndex($i);
                if (false === $stat) {
                    continue;
                }
                $entry = self::utf8($stat['name']);
                $origin = $archiveName.' › '.$entry;
                if (self::isJunk($entry)) {
                    continue;
                }
                if (0 !== ($stat['encryption_method'] ?? 0)) {
                    $import->skipped[] = $origin.': protected by a password';
                    continue;
                }
                if ($stat['size'] > FileStorage::MAX_SIZE) {
                    $import->skipped[] = \sprintf('%s: larger than %d MB', $origin, FileStorage::MAX_SIZE / 1024 / 1024);
                    continue;
                }
                if ($unpacked + $stat['size'] > self::MAX_UNPACKED_SIZE) {
                    $import->skipped[] = \sprintf('%s: the archive unpacks to more than %d MB, the rest was left out', $origin, self::MAX_UNPACKED_SIZE / 1024 / 1024);
                    break;
                }
                // Reads one byte more than allowed: a size announced smaller than the real one is caught too.
                $content = $zip->getFromIndex($i, FileStorage::MAX_SIZE + 1);
                if (false === $content) {
                    $import->skipped[] = $origin.': cannot be unpacked';
                    continue;
                }
                $unpacked += \strlen($content);
                $import->merge($this->addContent($content, self::baseName($entry), $origin));
            }
        } finally {
            $zip->close();
        }

        return $import;
    }

    /**
     * Removes a file from the inbox, and its content from the database when nothing else uses it. Flushed.
     */
    public function discard(InboxFile $file): void
    {
        $stored = $file->getStoredFile();
        $this->em->remove($file);
        if (null !== $stored && !$this->storedFiles->isUsed($stored, $file)) {
            $this->em->remove($stored);
        }
        $this->em->flush();
    }

    /**
     * Takes a file out of the inbox once it is attached somewhere. Not flushed.
     */
    public function take(InboxFile $file): void
    {
        $this->em->remove($file);
    }

    /**
     * Reads the content of a file waiting in the inbox.
     *
     * @throws FileContentMissingException
     */
    public function read(InboxFile $file): string
    {
        return $this->fileStorage->read($file->getStoredFile() ?? throw new \LogicException('An inbox file always has a stored file.'));
    }

    public static function isArchive(string $fileName, string $mimeType = ''): bool
    {
        return str_ends_with(mb_strtolower($fileName), '.zip') || \in_array($mimeType, ['application/zip', 'application/x-zip-compressed'], true);
    }

    private static function isJunk(string $entry): bool
    {
        if (str_ends_with($entry, '/')) {
            return true; // A folder.
        }
        foreach (explode('/', $entry) as $part) {
            if ('__MACOSX' === $part || str_starts_with($part, '.')) {
                return true; // macOS resource forks, .DS_Store, hidden files and folders.
            }
        }

        return \in_array(mb_strtolower(self::baseName($entry)), self::JUNK, true);
    }

    private static function baseName(string $path): string
    {
        $name = trim(basename(str_replace('\\', '/', $path)));

        return '' === $name ? 'file' : mb_substr($name, 0, 255);
    }

    /** Names in archives made on Windows are often not UTF-8 (CP850): converted, accents kept. */
    private static function utf8(string $name): string
    {
        return mb_check_encoding($name, 'UTF-8') ? $name : mb_convert_encoding($name, 'UTF-8', 'CP850');
    }

    private static function skip(string $label, string $reason): InboxImport
    {
        $import = new InboxImport();
        $import->skipped[] = $label.': '.$reason;

        return $import;
    }
}
