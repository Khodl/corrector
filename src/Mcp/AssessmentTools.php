<?php

namespace App\Mcp;

use App\Assessment\SubmissionFiles;
use App\File\FileContentMissingException;
use App\Entity\Assessment\GradingSection;
use App\Entity\Assessment\Submission;
use App\Entity\Assessment\Test;
use App\Entity\Course\Lesson;
use App\Entity\School\Student;
use App\Enum\Assessment\SubmissionStatus;
use Doctrine\Persistence\ManagerRegistry;
use Mcp\Capability\Attribute\McpTool;
use Mcp\Capability\Attribute\Schema;
use Mcp\Exception\ToolCallException;
use Mcp\Schema\Content\Content;
use Mcp\Schema\ToolAnnotations;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/**
 * MCP tools for tests, their grading scale and the students' submissions.
 */
final class AssessmentTools extends AbstractAdminTools
{

    public function __construct(
        ManagerRegistry $registry,
        ValidatorInterface $validator,
        private readonly SubmissionFiles $submissionFiles,
    ) {
        parent::__construct($registry, $validator);
    }

    /**
     * Lists every test with its number of lessons, of submissions, of submissions still to grade, and its total points.
     *
     * @return array<string, mixed>
     */
    #[McpTool(name: 'list_tests', annotations: new ToolAnnotations(readOnlyHint: true))]
    public function listTests(): array
    {
        $tests = $this->em()->getRepository(Test::class)->findBy([], ['createdAt' => 'DESC', 'title' => 'ASC']);

        return ['tests' => array_map(self::testSummary(...), $tests)];
    }

    /**
     * Gets a test: its instructions for the students, its grading instructions, its grading scale (sections and
     * their weight), the final grade scale (min and max), its lessons and its submissions (without their content).
     * A submission's grade is points / total × (max − min) + min rounded to the nearest "rounding" step,
     * set once every section is scored.
     *
     * @param string $id Test id
     *
     * @return array<string, mixed>
     */
    #[McpTool(name: 'get_test', annotations: new ToolAnnotations(readOnlyHint: true))]
    public function getTest(string $id): array
    {
        $test = $this->find($this->em(), Test::class, $id);
        $submissions = $test->getSubmissions()->toArray();
        usort($submissions, fn (Submission $a, Submission $b) => $a->getStudentNames() <=> $b->getStudentNames());

        return self::testSummary($test) + [
            'instructions' => $test->getInstructions(),
            'gradingInstructions' => $test->getGradingInstructions(),
            'gradeScale' => $this->gradeScale(),
            'gradingSections' => array_values($test->getGradingSections()->map(self::gradingSectionSummary(...))->toArray()),
            'lessons' => array_values($test->getLessons()->map(self::lessonSummary(...))->toArray()),
            'submissions' => array_map($this->submissionSummary(...), $submissions),
        ];
    }

    /**
     * Creates a test, linked to zero, one or several lessons (possibly from different courses),
     * optionally with its grading scale.
     *
     * @param string                                     $title               Title, 200 characters at most
     * @param string|null                                $instructions        Instructions for the students (what to do, duration, allowed documents…)
     * @param string|null                                $gradingInstructions How to correct it (expected answers, what to check…); not for the students
     * @param list<string>                               $lessonIds           Ids of the lessons the test covers
     * @param list<array{title: string, weight: float, optional?: bool}> $gradingSections Grading scale ("barème"), in order: each section, the points it is worth, and whether it is optional (extra points)
     * @param int                                        $maxFiles            How many files a submission can contain (1 to 20)
     *
     * @return array<string, mixed>
     */
    #[McpTool(name: 'create_test')]
    public function createTest(
        string $title,
        ?string $instructions = null,
        ?string $gradingInstructions = null,
        #[Schema(items: ['type' => 'string'])] array $lessonIds = [],
        #[Schema(items: self::SECTION_SCHEMA)] array $gradingSections = [],
        int $maxFiles = 1,
    ): array {
        $em = $this->em();
        $test = (new Test())
            ->setTitle($title)
            ->setMaxFiles($maxFiles)
            ->setInstructions(self::clearable($instructions, null))
            ->setGradingInstructions(self::clearable($gradingInstructions, null));
        foreach ($this->findAll($em, Lesson::class, $lessonIds) as $lesson) {
            $test->addLesson($lesson);
        }
        foreach ($gradingSections as $i => $item) {
            if (!\is_array($item) || !isset($item['title'], $item['weight']) || !\is_string($item['title']) || !is_numeric($item['weight'])) {
                throw new ToolCallException(\sprintf('gradingSections[%d] needs a "title" (text) and a "weight" (number of points).', $i));
            }
            $test->addGradingSection((new GradingSection())->setTitle($item['title'])->setWeight((float) $item['weight'])->setOptional(true === ($item['optional'] ?? false)));
        }
        $em->persist($test);
        $this->save($em, $test);

        return self::testSummary($test) + [
            'gradingSections' => array_values($test->getGradingSections()->map(self::gradingSectionSummary(...))->toArray()),
        ];
    }

    private const SECTION_SCHEMA = [
        'type' => 'object',
        'properties' => [
            'title' => ['type' => 'string', 'description' => 'Section of the grading scale, e.g. "Syntaxe"'],
            'weight' => ['type' => 'number', 'description' => 'Points the section is worth, e.g. 6'],
            'optional' => ['type' => 'boolean', 'description' => 'Extra points (bonus): not counted in the total, added on top. Default false', 'default' => false],
        ],
        'required' => ['title', 'weight'],
    ];

    /**
     * Updates a test. Omitted fields keep their value; an empty text clears it.
     * lessonIds, when given, replaces the whole list of lessons ([] unlinks them all).
     * Use add_grading_section, update_grading_section and delete_grading_section for its grading scale.
     *
     * @param string            $id                  Test id
     * @param string|null       $title               New title
     * @param string|null       $instructions        New instructions for the students, or "" to clear them
     * @param string|null       $gradingInstructions New grading instructions, or "" to clear them
     * @param list<string>|null $lessonIds           Ids of all the lessons the test covers
     * @param int|null          $maxFiles            How many files a submission can contain (1 to 20); not below the files already handed in
     *
     * @return array<string, mixed>
     */
    #[McpTool(name: 'update_test', annotations: new ToolAnnotations(idempotentHint: true))]
    public function updateTest(
        string $id,
        ?string $title = null,
        ?string $instructions = null,
        ?string $gradingInstructions = null,
        #[Schema(items: ['type' => 'string'])] ?array $lessonIds = null,
        ?int $maxFiles = null,
    ): array {
        $em = $this->em();
        $test = $this->find($em, Test::class, $id);
        if (null !== $title) {
            $test->setTitle($title);
        }
        if (null !== $maxFiles) {
            $test->setMaxFiles($maxFiles);
        }
        $test->setInstructions(self::clearable($instructions, $test->getInstructions()));
        $test->setGradingInstructions(self::clearable($gradingInstructions, $test->getGradingInstructions()));
        if (null !== $lessonIds) {
            $lessons = $this->findAll($em, Lesson::class, $lessonIds);
            foreach ($test->getLessons()->toArray() as $lesson) {
                if (!\in_array($lesson, $lessons, true)) {
                    $test->removeLesson($lesson);
                }
            }
            foreach ($lessons as $lesson) {
                $test->addLesson($lesson);
            }
        }
        $this->save($em, $test);

        return self::testSummary($test);
    }

    /**
     * Deletes a test, its grading scale and all its submissions.
     *
     * @param string $id Test id
     *
     * @return array<string, mixed>
     */
    #[McpTool(name: 'delete_test', annotations: new ToolAnnotations(destructiveHint: true))]
    public function deleteTest(string $id): array
    {
        $em = $this->em();
        $test = $this->find($em, Test::class, $id);
        $submissionCount = $test->countSubmissions();
        $em->remove($test);
        $em->flush();

        return ['deleted' => $id, 'title' => $test->getTitle(), 'deletedSubmissions' => $submissionCount];
    }

    /**
     * Adds a section to a test's grading scale ("barème"). Without a position, it goes after the last section.
     * An optional section gives extra points: its weight is not in the total, the points earned are added on top.
     *
     * @param string   $testId   Test id
     * @param string   $title    Section title, e.g. "Logique", 200 characters at most
     * @param float    $weight   Points the section is worth, e.g. 10
     * @param int|null $position Position in the grading scale (1, 2, 3…)
     * @param bool     $optional Extra points (bonus) rather than part of the total
     *
     * @return array<string, mixed>
     */
    #[McpTool(name: 'add_grading_section')]
    public function addGradingSection(string $testId, string $title, float $weight, ?int $position = null, bool $optional = false): array
    {
        $em = $this->em();
        $test = $this->find($em, Test::class, $testId);
        $section = (new GradingSection())->setTitle($title)->setWeight($weight)->setPosition($position)->setOptional($optional);
        $test->addGradingSection($section);
        $em->persist($section);
        $this->save($em, $section);

        return self::gradingSectionSummary($section) + ['testId' => $testId, 'totalWeight' => $test->getTotalWeight()];
    }

    /**
     * Updates a section of a grading scale. Omitted fields keep their value.
     * A lower weight is refused while a submission has more points than it in this section.
     *
     * @param string      $id       Grading section id
     * @param string|null $title    New title
     * @param float|null  $weight   New number of points the section is worth
     * @param int|null    $position New position in the grading scale
     * @param bool|null   $optional Extra points (true) or part of the total (false)
     *
     * @return array<string, mixed>
     */
    #[McpTool(name: 'update_grading_section', annotations: new ToolAnnotations(idempotentHint: true))]
    public function updateGradingSection(string $id, ?string $title = null, ?float $weight = null, ?int $position = null, ?bool $optional = null): array
    {
        $em = $this->em();
        $section = $this->find($em, GradingSection::class, $id);
        if (null !== $title) {
            $section->setTitle($title);
        }
        if (null !== $optional) {
            $section->setOptional($optional);
        }
        if (null !== $position) {
            $section->setPosition($position);
        }
        if (null !== $weight) {
            foreach ($section->getTest()?->getSubmissions() ?? [] as $submission) {
                $points = $submission->getPoints($section);
                if (null !== $points && $points > $weight) {
                    throw new ToolCallException(\sprintf('%s already has %s points in "%s": lower their points before the weight.', $submission->getStudentNames(), $points, $section->getTitle()));
                }
            }
            $section->setWeight($weight);
        }
        $this->save($em, $section);

        return self::gradingSectionSummary($section) + ['testId' => (string) $section->getTest()?->getId(), 'totalWeight' => $section->getTest()?->getTotalWeight()];
    }

    /**
     * Deletes a section of a grading scale, and with it the points every submission got in it.
     *
     * @param string $id Grading section id
     *
     * @return array<string, mixed>
     */
    #[McpTool(name: 'delete_grading_section', annotations: new ToolAnnotations(destructiveHint: true))]
    public function deleteGradingSection(string $id): array
    {
        $em = $this->em();
        $section = $this->find($em, GradingSection::class, $id);
        $test = $section->getTest();
        $deletedScores = 0;
        foreach ($test?->getSubmissions() ?? [] as $submission) {
            if (null !== $submission->getScore($section)) {
                $submission->setPoints($section, null);
                ++$deletedScores;
            }
        }
        $test?->removeGradingSection($section);
        $em->remove($section);
        $em->flush();

        return ['deleted' => $id, 'title' => $section->getTitle(), 'deletedScores' => $deletedScores, 'totalWeight' => $test?->getTotalWeight()];
    }

    /**
     * Gets a submission with its students, their full answer, the teacher's notes, its files (use get_submission_file
     * to read one) and its points in each section of the grading scale (null while not scored).
     *
     * @param string $id Submission id
     *
     * @return array<string, mixed>
     */
    #[McpTool(name: 'get_submission', annotations: new ToolAnnotations(readOnlyHint: true))]
    public function getSubmission(string $id): array
    {
        return $this->submissionSummary($this->find($this->em(), Submission::class, $id), true);
    }

    /**
     * Records a submission for a test, handed in by one student or by a group of students together.
     * A student has at most one submission per test, alone or in a group. Attach files with add_submission_files, or from the inbox with attach_inbox_files.
     *
     * @param string           $testId     Test id
     * @param list<string>     $studentIds Id of the student, or ids of every member of the group (at least one)
     * @param string|null      $content    The answer as text; leave empty for a paper copy or a file
     * @param string|null      $notes      The teacher's context: handed in late, done at home, oral complement…
     * @param SubmissionStatus $status     Whether it is graded yet, and its grade sent out ("submitted"); "to_review" is set by the app when the correction changes
     *
     * @return array<string, mixed>
     */
    #[McpTool(name: 'create_submission')]
    public function createSubmission(
        string $testId,
        #[Schema(items: ['type' => 'string'], minItems: 1)] array $studentIds,
        ?string $content = null,
        ?string $notes = null,
        SubmissionStatus $status = SubmissionStatus::ToGrade,
    ): array {
        $em = $this->em();
        $test = $this->find($em, Test::class, $testId);
        $submission = (new Submission())
            ->setStatus($status)
            ->setContent(self::clearable($content, null))
            ->setNotes(self::clearable($notes, null));
        foreach ($this->findAll($em, Student::class, $studentIds) as $student) {
            $submission->addStudent($student);
        }
        $test->addSubmission($submission);
        $em->persist($submission);
        $this->save($em, $submission);

        return $this->submissionSummary($submission);
    }

    /**
     * Updates a submission. Omitted fields keep their value; an empty text clears it.
     * studentIds, when given, replaces the whole group (at least one student). Use grade_submission for the points.
     *
     * @param string                $id         Submission id
     * @param SubmissionStatus|null $status     New status
     * @param string|null           $content    New answer text, or "" to clear it
     * @param string|null           $notes      New notes of the teacher, or "" to clear them
     * @param list<string>|null     $studentIds Ids of all the students who handed it in
     *
     * @return array<string, mixed>
     */
    #[McpTool(name: 'update_submission', annotations: new ToolAnnotations(idempotentHint: true))]
    public function updateSubmission(
        string $id,
        ?SubmissionStatus $status = null,
        ?string $content = null,
        ?string $notes = null,
        #[Schema(items: ['type' => 'string'])] ?array $studentIds = null,
    ): array {
        $em = $this->em();
        $submission = $this->find($em, Submission::class, $id);
        if (null !== $status) {
            $submission->setStatus($status);
        }
        $submission->setContent(self::clearable($content, $submission->getContent()));
        $submission->setNotes(self::clearable($notes, $submission->getNotes()));
        if (null !== $studentIds) {
            $students = $this->findAll($em, Student::class, $studentIds);
            foreach ($submission->getStudents()->toArray() as $student) {
                if (!\in_array($student, $students, true)) {
                    $submission->removeStudent($student);
                }
            }
            foreach ($students as $student) {
                $submission->addStudent($student);
            }
        }
        $this->save($em, $submission);

        return $this->submissionSummary($submission);
    }

    /**
     * Gives a submission its points in sections of the test's grading scale (from 0 to the section's weight).
     * Sections not listed keep their points; points null removes them. Optionally sets the status too
     * (typically "graded" once every section is scored).
     *
     * @param string                                            $id     Submission id
     * @param list<array{sectionId: string, points: float|null}> $scores Points per grading section
     * @param SubmissionStatus|null                             $status New status
     *
     * @return array<string, mixed>
     */
    #[McpTool(name: 'grade_submission', annotations: new ToolAnnotations(idempotentHint: true))]
    public function gradeSubmission(
        string $id,
        #[Schema(items: [
            'type' => 'object',
            'properties' => [
                'sectionId' => ['type' => 'string', 'description' => 'Grading section id (see get_test)'],
                'points' => ['type' => ['number', 'null'], 'description' => 'Points obtained, from 0 to the section weight; null to remove them'],
            ],
            'required' => ['sectionId', 'points'],
        ])]
        array $scores,
        ?SubmissionStatus $status = null,
    ): array {
        $em = $this->em();
        $submission = $this->find($em, Submission::class, $id);
        foreach ($scores as $i => $item) {
            if (!\is_array($item) || !isset($item['sectionId']) || !\is_string($item['sectionId']) || !\array_key_exists('points', $item) || (null !== $item['points'] && !is_numeric($item['points']))) {
                throw new ToolCallException(\sprintf('scores[%d] needs a "sectionId" and "points" (a number, or null).', $i));
            }
            $section = $this->find($em, GradingSection::class, $item['sectionId']);
            if ($section->getTest() !== $submission->getTest()) {
                throw new ToolCallException(\sprintf('The grading section "%s" belongs to another test.', $section->getTitle()));
            }
            $submission->setPoints($section, null === $item['points'] ? null : (float) $item['points']);
        }
        if (null !== $status) {
            $submission->setStatus($status);
        }
        $this->save($em, $submission);

        return $this->submissionSummary($submission, true);
    }

    /**
     * Writes the assessment of a submission in two parts. Omitted fields keep their value; "" clears one.
     * The review is the teacher's own analysis, never shown to the student: what was there and good, there but
     * not good, missing, and extra (there but not asked for). The feedback is the text the student reads, in this
     * order: intro, good, bad, missing, extra, outro. Write the feedback to the student (or the group) directly,
     * in the language of the test.
     *
     * @param string      $id              Submission id
     * @param string|null $reviewGood      For the teacher: what was there and good
     * @param string|null $reviewBad       For the teacher: what was there but not good
     * @param string|null $reviewMissing   For the teacher: what was missing
     * @param string|null $reviewExtra     For the teacher: what was there but not asked for
     * @param string|null $feedbackIntro   For the student: opening words
     * @param string|null $feedbackGood    For the student: what was good
     * @param string|null $feedbackBad     For the student: what was not good, and how to improve it
     * @param string|null $feedbackMissing For the student: what was missing
     * @param string|null $feedbackExtra   For the student: what was there but not asked for
     * @param string|null $feedbackOutro   For the student: closing words
     *
     * @return array<string, mixed>
     */
    #[McpTool(name: 'write_submission_feedback', annotations: new ToolAnnotations(idempotentHint: true))]
    public function writeSubmissionFeedback(
        string $id,
        ?string $reviewGood = null,
        ?string $reviewBad = null,
        ?string $reviewMissing = null,
        ?string $reviewExtra = null,
        ?string $feedbackIntro = null,
        ?string $feedbackGood = null,
        ?string $feedbackBad = null,
        ?string $feedbackMissing = null,
        ?string $feedbackExtra = null,
        ?string $feedbackOutro = null,
    ): array {
        $em = $this->em();
        $s = $this->find($em, Submission::class, $id);
        $s->setReviewGood(self::clearable($reviewGood, $s->getReviewGood()))
            ->setReviewBad(self::clearable($reviewBad, $s->getReviewBad()))
            ->setReviewMissing(self::clearable($reviewMissing, $s->getReviewMissing()))
            ->setReviewExtra(self::clearable($reviewExtra, $s->getReviewExtra()))
            ->setFeedbackIntro(self::clearable($feedbackIntro, $s->getFeedbackIntro()))
            ->setFeedbackGood(self::clearable($feedbackGood, $s->getFeedbackGood()))
            ->setFeedbackBad(self::clearable($feedbackBad, $s->getFeedbackBad()))
            ->setFeedbackMissing(self::clearable($feedbackMissing, $s->getFeedbackMissing()))
            ->setFeedbackExtra(self::clearable($feedbackExtra, $s->getFeedbackExtra()))
            ->setFeedbackOutro(self::clearable($feedbackOutro, $s->getFeedbackOutro()));
        $this->save($em, $s);

        return $this->submissionSummary($s, true);
    }

    /**
     * Deletes a submission, with its points. Its files stay in the file store.
     *
     * @param string $id Submission id
     *
     * @return array<string, mixed>
     */
    #[McpTool(name: 'delete_submission', annotations: new ToolAnnotations(destructiveHint: true))]
    public function deleteSubmission(string $id): array
    {
        $em = $this->em();
        $submission = $this->find($em, Submission::class, $id);
        $summary = $this->submissionSummary($submission);
        $submission->getTest()?->removeSubmission($submission);
        $em->remove($submission);
        $em->flush();

        return ['deleted' => $id] + $summary;
    }

    /**
     * Attaches one or several files to a submission (PDF, image, source code…), 10 MB at most each. A test accepts
     * a limited number of files per submission (maxFiles, see get_test; 1 by default): the call is refused, and
     * nothing is stored, when the files would go over it. With replaceExisting, the current files are removed first.
     * Give each file's content either as "text" (for a text file: code, Markdown, CSV…) or as "base64" (any file).
     *
     * @param string                                                                                      $submissionId    Submission id
     * @param list<array{fileName: string, text?: string|null, base64?: string|null, mimeType?: string|null}> $files           Files to attach (at least one)
     * @param bool                                                                                        $replaceExisting Remove the submission's current files first
     *
     * @return array<string, mixed>
     */
    #[McpTool(name: 'add_submission_files')]
    public function addSubmissionFiles(
        string $submissionId,
        #[Schema(minItems: 1, items: [
            'type' => 'object',
            'properties' => [
                'fileName' => ['type' => 'string', 'description' => 'File name with its extension, e.g. "copie-dupre.pdf" or "index.php"'],
                'text' => ['type' => ['string', 'null'], 'description' => 'Content of a text file, as is'],
                'base64' => ['type' => ['string', 'null'], 'description' => 'Content of the file, base64-encoded (a "data:…;base64," prefix is accepted)'],
                'mimeType' => ['type' => ['string', 'null'], 'description' => 'MIME type; guessed from the content and the extension when omitted'],
            ],
            'required' => ['fileName'],
        ])]
        array $files,
        bool $replaceExisting = false,
    ): array {
        if ([] === $files) {
            throw new ToolCallException('Give at least one file.');
        }
        // Everything is decoded and checked before anything is stored: all the files, or none.
        $decoded = [];
        foreach ($files as $i => $item) {
            $text = \is_array($item) ? ($item['text'] ?? null) : null;
            $base64 = \is_array($item) ? ($item['base64'] ?? null) : null;
            if (!\is_array($item) || !isset($item['fileName']) || !\is_string($item['fileName']) || (null === $text) === (null === $base64)) {
                throw new ToolCallException(\sprintf('files[%d] needs a "fileName" and its content as "text" or as "base64", not both.', $i));
            }
            if (null !== $base64) {
                $content = base64_decode((string) preg_replace(['/^data:[^,]*;base64,/', '/\s+/'], '', trim((string) $base64)), true);
                if (false === $content) {
                    throw new ToolCallException(\sprintf('files[%d] ("%s"): "base64" is not valid base64.', $i, $item['fileName']));
                }
            } else {
                $content = (string) $text;
            }
            $decoded[] = [$content, $item['fileName'], self::clearable(\is_string($item['mimeType'] ?? null) ? $item['mimeType'] : null, null)];
        }

        $em = $this->em();
        $submission = $this->find($em, Submission::class, $submissionId);
        $removed = [];
        try {
            $this->submissionFiles->checkRoomFor($submission, \count($decoded), $replaceExisting ? $submission->getFiles()->count() : 0);
            if ($replaceExisting) {
                foreach ($submission->getFiles()->toArray() as $file) {
                    $removed[] = $file->getOriginalName();
                    $submission->removeFile($file);
                }
            }
            $added = [];
            foreach ($decoded as [$content, $fileName, $mimeType]) {
                $added[] = $this->submissionFiles->attachContent($submission, $content, $fileName, $mimeType);
            }
        } catch (\InvalidArgumentException $e) {
            throw new ToolCallException($e->getMessage());
        }
        $this->save($em, $submission);

        return [
            'submissionId' => $submissionId,
            'added' => array_map(self::fileSummary(...), $added),
            'removed' => $removed,
            'fileCount' => $submission->getFiles()->count(),
            'maxFiles' => $submission->getMaxFiles(),
        ];
    }

    /**
     * Reads a file of a submission: text files come back as text, images as images, other files (PDF…) as an
     * embedded resource.
     *
     * @param string $submissionId Submission id
     * @param string $fileId       File id (see get_submission)
     *
     * @return list<Content>
     */
    #[McpTool(name: 'get_submission_file', annotations: new ToolAnnotations(readOnlyHint: true))]
    public function getSubmissionFile(string $submissionId, string $fileId): array
    {
        $submission = $this->find($this->em(), Submission::class, $submissionId);
        $file = $submission->findFile($fileId) ?? throw new ToolCallException(\sprintf('The submission has no file with id %s.', $fileId));
        try {
            $data = $this->submissionFiles->read($file);
        } catch (FileContentMissingException $e) {
            throw new ToolCallException($e->getMessage());
        }

        return self::fileContents(self::fileSummary($file), $file, $data, \sprintf('corrector://submissions/%s/files/%s', $submissionId, $fileId));
    }

    /**
     * Removes a file from a submission. The content stays in the database (it may be used elsewhere).
     *
     * @param string $submissionId Submission id
     * @param string $fileId       File id (see get_submission)
     *
     * @return array<string, mixed>
     */
    #[McpTool(name: 'remove_submission_file', annotations: new ToolAnnotations(destructiveHint: true, idempotentHint: true))]
    public function removeSubmissionFile(string $submissionId, string $fileId): array
    {
        $em = $this->em();
        $submission = $this->find($em, Submission::class, $submissionId);
        $file = $submission->findFile($fileId) ?? throw new ToolCallException(\sprintf('The submission has no file with id %s.', $fileId));
        $submission->removeFile($file);
        $em->flush();

        return ['removed' => $fileId, 'name' => $file->getOriginalName(), 'fileCount' => $submission->getFiles()->count()];
    }
}
