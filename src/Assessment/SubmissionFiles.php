<?php

namespace App\Assessment;

use App\Ai\Storage\StoredFileManager;
use App\Entity\Ai\StoredFile;
use App\Entity\Assessment\Submission;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * Attaches handed-in files to submissions. Files go to the content-addressed store shared with the AI calls,
 * so the same content is kept once and can later be sent to a provider for grading.
 */
class SubmissionFiles
{
    public const MAX_SIZE = 10 * 1024 * 1024;

    public function __construct(private readonly StoredFileManager $fileManager)
    {
    }

    /**
     * Attaches in-memory content (text, or decoded base64). Not flushed.
     *
     * @throws \InvalidArgumentException when the file is empty, too large or badly named
     */
    public function attachContent(Submission $submission, string $content, string $fileName, ?string $mimeType = null): StoredFile
    {
        $fileName = self::checkName($fileName);
        self::checkSize(\strlen($content), $fileName);

        $file = $this->fileManager->importContent($content, $fileName, $mimeType);
        $submission->addFile($file);

        return $file;
    }

    /**
     * Attaches a file uploaded through a form. Not flushed.
     *
     * @throws \InvalidArgumentException when the file is empty or too large
     */
    public function attachUpload(Submission $submission, UploadedFile $upload): StoredFile
    {
        $fileName = self::checkName($upload->getClientOriginalName());
        self::checkSize((int) $upload->getSize(), $fileName);

        $file = $this->fileManager->import($upload->getPathname(), $fileName);
        $submission->addFile($file);

        return $file;
    }

    public function localPath(StoredFile $file): string
    {
        return $this->fileManager->localPath($file);
    }

    /** Keeps the base name only: no directories. */
    private static function checkName(string $fileName): string
    {
        $fileName = trim(basename(str_replace('\\', '/', $fileName)));
        if (\in_array($fileName, ['', '.', '..'], true) || mb_strlen($fileName) > 255) {
            throw new \InvalidArgumentException('The file needs a name of 1 to 255 characters, such as "copie.pdf".');
        }

        return $fileName;
    }

    private static function checkSize(int $size, string $fileName): void
    {
        if (0 === $size) {
            throw new \InvalidArgumentException(\sprintf('The file "%s" is empty.', $fileName));
        }
        if ($size > self::MAX_SIZE) {
            throw new \InvalidArgumentException(\sprintf('The file "%s" is larger than %d MB.', $fileName, self::MAX_SIZE / 1024 / 1024));
        }
    }
}
