<?php

namespace App\Mcp;

use App\Assessment\SubmissionFiles;
use App\Entity\Assessment\Submission;
use App\Entity\File\InboxFile;
use App\File\FileContentMissingException;
use App\File\Inbox;
use App\Repository\File\InboxFileRepository;
use Doctrine\Persistence\ManagerRegistry;
use Mcp\Capability\Attribute\McpTool;
use Mcp\Capability\Attribute\Schema;
use Mcp\Exception\ToolCallException;
use Mcp\Schema\Content\Content;
use Mcp\Schema\ToolAnnotations;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/**
 * MCP tools for the inbox: files the teacher uploaded in bulk on the web page, waiting to be attached to submissions.
 */
final class InboxTools extends AbstractAdminTools
{
    public function __construct(
        ManagerRegistry $registry,
        ValidatorInterface $validator,
        private readonly Inbox $inbox,
        private readonly InboxFileRepository $inboxFiles,
        private readonly SubmissionFiles $submissionFiles,
        private readonly UrlGeneratorInterface $urls,
    ) {
        parent::__construct($registry, $validator);
    }

    /**
     * Lists the files waiting in the inbox, oldest first, and gives the web page where the teacher uploads them
     * (one by one or in ZIP archives). "origin" is the path inside the archive the file came from: folder names
     * often tell whose file it is (e.g. "Dupré Élodie_12345_assignsubmission_file_/copie.pdf").
     *
     * @return array<string, mixed>
     */
    #[McpTool(name: 'list_inbox', annotations: new ToolAnnotations(readOnlyHint: true))]
    public function listInbox(): array
    {
        $this->em();
        $files = $this->inboxFiles->findAllOrdered();

        return [
            'uploadPage' => $this->urls->generate('app_inbox', [], UrlGeneratorInterface::ABSOLUTE_URL),
            'count' => \count($files),
            'files' => array_map(self::inboxFileSummary(...), $files),
        ];
    }

    /**
     * Reads a file waiting in the inbox, e.g. to find the student's name in it: text files come back as text,
     * images as images, other files (PDF…) as an embedded resource.
     *
     * @param string $id Inbox file id (see list_inbox)
     *
     * @return list<Content>
     */
    #[McpTool(name: 'read_inbox_file', annotations: new ToolAnnotations(readOnlyHint: true))]
    public function readInboxFile(string $id): array
    {
        $file = $this->find($this->em(), InboxFile::class, $id);
        try {
            $data = $this->inbox->read($file);
        } catch (FileContentMissingException $e) {
            throw new ToolCallException($e->getMessage());
        }

        return self::fileContents(self::inboxFileSummary($file), $file->getStoredFile(), $data, \sprintf('corrector://inbox/%s', $id));
    }

    /**
     * Attaches files from the inbox to a submission, and takes them out of the inbox. All or none: the call is
     * refused when they would go over the number of files the test accepts (maxFiles). With replaceExisting, the
     * submission's current files are removed first. Create the submission first (create_submission) if needed.
     *
     * @param string       $submissionId    Submission id
     * @param list<string> $inboxFileIds    Ids of the inbox files (see list_inbox)
     * @param bool         $replaceExisting Remove the submission's current files first
     *
     * @return array<string, mixed>
     */
    #[McpTool(name: 'attach_inbox_files')]
    public function attachInboxFiles(
        string $submissionId,
        #[Schema(items: ['type' => 'string'], minItems: 1)] array $inboxFileIds,
        bool $replaceExisting = false,
    ): array {
        if ([] === $inboxFileIds) {
            throw new ToolCallException('Give at least one inbox file id.');
        }
        $em = $this->em();
        $submission = $this->find($em, Submission::class, $submissionId);
        $files = $this->findAll($em, InboxFile::class, $inboxFileIds);
        try {
            $removed = $this->submissionFiles->attachFromInbox($submission, $files, $replaceExisting);
        } catch (\InvalidArgumentException $e) {
            throw new ToolCallException($e->getMessage());
        }
        $this->save($em, $submission);

        return [
            'submissionId' => $submissionId,
            'students' => $submission->getStudentNames(),
            'attached' => array_map(fn (InboxFile $f) => $f->getFileName(), $files),
            'removed' => $removed,
            'files' => array_values($submission->getFiles()->map(self::fileSummary(...))->toArray()),
            'maxFiles' => $submission->getMaxFiles(),
            'leftInInbox' => $this->inboxFiles->count([]),
        ];
    }

    /**
     * Deletes files from the inbox (wrong file, duplicate, not handed in…). Their content is deleted too, unless
     * it is attached somewhere.
     *
     * @param list<string> $inboxFileIds Ids of the inbox files (see list_inbox)
     *
     * @return array<string, mixed>
     */
    #[McpTool(name: 'delete_inbox_files', annotations: new ToolAnnotations(destructiveHint: true, idempotentHint: true))]
    public function deleteInboxFiles(#[Schema(items: ['type' => 'string'], minItems: 1)] array $inboxFileIds): array
    {
        $em = $this->em();
        $deleted = [];
        foreach ($this->findAll($em, InboxFile::class, $inboxFileIds) as $file) {
            $deleted[] = $file->getFileName();
            $this->inbox->discard($file);
        }

        return ['deleted' => $deleted, 'leftInInbox' => $this->inboxFiles->count([])];
    }

    /** @return array<string, mixed> */
    private static function inboxFileSummary(InboxFile $file): array
    {
        $stored = $file->getStoredFile();

        return [
            'id' => (string) $file->getId(),
            'fileName' => $file->getFileName(),
            'origin' => $file->getOrigin(),
            'mimeType' => $stored?->getMimeType(),
            'size' => $stored?->getSize(),
            'addedAt' => $file->getCreatedAt()?->format(\DATE_ATOM),
        ];
    }
}
