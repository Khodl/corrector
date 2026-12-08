<?php

namespace App\Assessment;

use App\Entity\Assessment\Submission;
use App\Entity\File\InboxFile;
use App\Entity\File\StoredFile;
use App\File\FileStorage;
use App\File\Inbox;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * Attaches handed-in files to submissions, within the number of files the test accepts (Test::getMaxFiles()).
 * Files go to the database file storage, shared with the AI calls.
 */
class SubmissionFiles
{
    public function __construct(
        private readonly FileStorage $fileStorage,
        private readonly Inbox $inbox,
    ) {
    }

    /** How many more files the submission can take. */
    public function remainingSlots(Submission $submission): int
    {
        return max(0, $submission->getMaxFiles() - $submission->getFiles()->count());
    }

    /**
     * Attaches in-memory content (text, or decoded base64). Not flushed.
     *
     * @throws \InvalidArgumentException when the test accepts no more files, or the file is empty, too large or badly named
     */
    public function attachContent(Submission $submission, string $content, string $fileName, ?string $mimeType = null): StoredFile
    {
        $fileName = self::checkName($fileName);
        $file = $this->fileStorage->storeContent($content, $fileName, $mimeType);

        return $this->attach($submission, $file);
    }

    /**
     * Attaches a file uploaded through a form. Not flushed.
     *
     * @throws \InvalidArgumentException when the test accepts no more files, or the file is empty or too large
     */
    public function attachUpload(Submission $submission, UploadedFile $upload): StoredFile
    {
        $fileName = self::checkName($upload->getClientOriginalName());
        $file = $this->fileStorage->store($upload->getPathname(), $fileName);

        return $this->attach($submission, $file);
    }

    /**
     * Attaches files waiting in the inbox, all or none, and takes them out of the inbox. With $replaceExisting,
     * the submission's current files are removed first. Not flushed.
     *
     * @param list<InboxFile> $inboxFiles
     *
     * @return list<string> names of the files removed from the submission
     *
     * @throws \InvalidArgumentException when they do not fit in the test's limit
     */
    public function attachFromInbox(Submission $submission, array $inboxFiles, bool $replaceExisting = false): array
    {
        $current = $submission->getFiles()->toArray();
        // The same content twice counts once.
        $incoming = [];
        foreach ($inboxFiles as $inboxFile) {
            $stored = $inboxFile->getStoredFile();
            if (null !== $stored && ($replaceExisting || !$submission->getFiles()->contains($stored))) {
                $incoming[spl_object_id($stored)] = $stored;
            }
        }
        $this->checkRoomFor($submission, \count($incoming), $replaceExisting ? \count($current) : 0);

        $removed = [];
        if ($replaceExisting) {
            foreach ($current as $file) {
                if (!\in_array($file, $incoming, true)) {
                    $removed[] = (string) $file->getOriginalName();
                }
                $submission->removeFile($file);
            }
        }
        foreach ($incoming as $stored) {
            $submission->addFile($stored);
        }
        foreach ($inboxFiles as $inboxFile) {
            $this->inbox->take($inboxFile);
        }

        return $removed;
    }

    /**
     * Fails when the submission cannot take $count more files (after removing $removing of its current ones).
     *
     * @throws \InvalidArgumentException
     */
    public function checkRoomFor(Submission $submission, int $count, int $removing = 0): void
    {
        $max = $submission->getMaxFiles();
        $after = $submission->getFiles()->count() - $removing + $count;
        if ($after > $max) {
            throw new \InvalidArgumentException(\sprintf(
                'The test "%s" accepts %d file%s per submission; this one has %d and %d would be added. Remove files first, or replace them.',
                $submission->getTest()?->getTitle(),
                $max,
                1 === $max ? '' : 's',
                $submission->getFiles()->count() - $removing,
                $count,
            ));
        }
    }

    /**
     * @throws \App\File\FileContentMissingException
     */
    public function read(StoredFile $file): string
    {
        return $this->fileStorage->read($file);
    }

    private function attach(Submission $submission, StoredFile $file): StoredFile
    {
        // The same content attached twice counts once.
        if (!$submission->getFiles()->contains($file)) {
            $this->checkRoomFor($submission, 1);
            $submission->addFile($file);
        }

        return $file;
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
}
