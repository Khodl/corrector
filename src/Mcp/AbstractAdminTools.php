<?php

namespace App\Mcp;

use App\Assessment\GradeScale;
use App\Entity\File\InboxFile;
use App\Entity\File\StoredFile;
use App\Entity\Assessment\GradingSection;
use App\Entity\Assessment\Submission;
use App\Entity\Assessment\Test;
use App\Entity\Course\Course;
use App\Entity\Course\Lesson;
use App\Entity\School\SchoolClass;
use App\Entity\School\Student;
use App\Enum\Assessment\SubmissionStatus;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ManagerRegistry;
use Mcp\Exception\ToolCallException;
use Mcp\Schema\Content\BlobResourceContents;
use Mcp\Schema\Content\Content;
use Mcp\Schema\Content\EmbeddedResource;
use Mcp\Schema\Content\ImageContent;
use Mcp\Schema\Content\TextContent;
use Symfony\Component\Uid\Uuid;
use Symfony\Contracts\Service\Attribute\Required;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/**
 * Shared plumbing of the MCP admin tools: entity loading, validation and the arrays sent back to the client.
 *
 * The STDIO server is one long-running process, so every tool starts from a cleared entity manager:
 * changes made meanwhile in the web UI are seen, and a failed flush does not break the next calls.
 * Errors meant for the client are thrown as ToolCallException; anything else becomes an opaque internal error.
 */
abstract class AbstractAdminTools
{
    private const LABELS = [
        Course::class => 'course',
        Lesson::class => 'lesson',
        SchoolClass::class => 'class',
        Student::class => 'student',
        Test::class => 'test',
        GradingSection::class => 'grading section',
        Submission::class => 'submission',
        InboxFile::class => 'inbox file',
    ];

    private const IMAGE_TYPES = ['image/png', 'image/jpeg', 'image/gif', 'image/webp'];
    private const TEXT_TYPES = ['application/json', 'application/xml', 'application/javascript', 'application/x-php', 'application/x-httpd-php', 'application/sql', 'application/x-sh', 'application/x-yaml'];

    private GradeScale $gradeScale;

    public function __construct(
        private readonly ManagerRegistry $registry,
        private readonly ValidatorInterface $validator,
    ) {
    }

    /** Setter injection: the subclasses keep their own constructors. */
    #[Required]
    public function setGradeScale(GradeScale $gradeScale): void
    {
        $this->gradeScale = $gradeScale;
    }

    /** @return array{min: float, max: float, rounding: float} */
    protected function gradeScale(): array
    {
        return $this->gradeScale->toArray();
    }

    protected function em(): EntityManagerInterface
    {
        /** @var EntityManagerInterface $em */
        $em = $this->registry->getManager();
        if (!$em->isOpen()) {
            $this->registry->resetManager();
            /** @var EntityManagerInterface $em */
            $em = $this->registry->getManager();
        }
        $em->clear();

        return $em;
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return T
     */
    protected function find(EntityManagerInterface $em, string $class, string $id): object
    {
        $label = self::LABELS[$class] ?? 'item';
        if (!Uuid::isValid($id)) {
            throw new ToolCallException(\sprintf('"%s" is not a valid %s id (a UUID is expected).', $id, $label));
        }

        return $em->find($class, Uuid::fromString($id))
            ?? throw new ToolCallException(\sprintf('No %s with id %s.', $label, $id));
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $class
     * @param list<string>    $ids
     *
     * @return list<T>
     */
    protected function findAll(EntityManagerInterface $em, string $class, array $ids): array
    {
        return array_values(array_map(fn (string $id) => $this->find($em, $class, $id), array_unique($ids)));
    }

    /** Validates the entities, then saves every pending change. */
    protected function save(EntityManagerInterface $em, object ...$entities): void
    {
        $errors = [];
        foreach ($entities as $entity) {
            foreach ($this->validator->validate($entity) as $violation) {
                $path = $violation->getPropertyPath();
                $errors[] = ('' !== $path ? $path.': ' : '').$violation->getMessage();
            }
        }
        if ([] !== $errors) {
            throw new ToolCallException('Invalid data: '.implode(' ', $errors));
        }

        $em->flush();
    }

    /** Optional text: null keeps the current value, an empty string clears it. */
    protected static function clearable(?string $value, ?string $current): ?string
    {
        if (null === $value) {
            return $current;
        }

        return '' === trim($value) ? null : $value;
    }

    /** @return array<string, mixed> */
    protected static function courseSummary(Course $course): array
    {
        return [
            'id' => (string) $course->getId(),
            'title' => $course->getTitle(),
            'lessonCount' => $course->getLessons()->count(),
            'classCount' => $course->getSchoolClasses()->count(),
        ];
    }

    /** @return array<string, mixed> */
    protected static function lessonSummary(Lesson $lesson): array
    {
        return [
            'id' => (string) $lesson->getId(),
            'position' => $lesson->getPosition(),
            'title' => $lesson->getTitle(),
            'courseId' => (string) $lesson->getCourse()?->getId(),
            'courseTitle' => $lesson->getCourse()?->getTitle(),
        ];
    }

    /** @return array<string, mixed> */
    protected static function classSummary(SchoolClass $class): array
    {
        return [
            'id' => (string) $class->getId(),
            'name' => $class->getName(),
            'language' => $class->getLanguage()?->value,
            'courses' => array_values($class->getCourses()->map(fn (Course $c) => ['id' => (string) $c->getId(), 'title' => $c->getTitle()])->toArray()),
            'studentCount' => $class->getStudents()->count(),
        ];
    }

    /** @return array<string, mixed> */
    protected static function studentSummary(Student $student): array
    {
        return [
            'id' => (string) $student->getId(),
            'lastName' => $student->getLastName(),
            'firstName' => $student->getFirstName(),
            'classes' => array_values($student->getSchoolClasses()->map(fn (SchoolClass $c) => ['id' => (string) $c->getId(), 'name' => $c->getName()])->toArray()),
        ];
    }

    /** @return array<string, mixed> */
    protected static function testSummary(Test $test): array
    {
        return [
            'id' => (string) $test->getId(),
            'title' => $test->getTitle(),
            'lessonCount' => $test->getLessons()->count(),
            'submissionCount' => $test->countSubmissions(),
            'toGradeCount' => $test->countSubmissions(SubmissionStatus::ToGrade),
            'toReviewCount' => $test->countSubmissions(SubmissionStatus::ToReview),
            'gradedNotSubmittedCount' => $test->countSubmissions(SubmissionStatus::Graded),
            'submittedCount' => $test->countSubmissions(SubmissionStatus::Submitted),
            'correctionChangedAt' => $test->getCorrectionChangedAt()?->format(\DATE_ATOM),
            'maxFiles' => $test->getMaxFiles(),
            'gradingSectionCount' => $test->getGradingSections()->count(),
            'totalWeight' => $test->getTotalWeight(),
            'bonusWeight' => $test->getBonusWeight(),
        ];
    }

    /** @return array<string, mixed> */
    protected static function gradingSectionSummary(GradingSection $section): array
    {
        return [
            'id' => (string) $section->getId(),
            'position' => $section->getPosition(),
            'title' => $section->getTitle(),
            'weight' => $section->getWeight(),
            'optional' => $section->isOptional(),
        ];
    }

    /**
     * A file for the client: its description (JSON), then its content: text files as text, images as images,
     * other files (PDF…) as an embedded resource.
     *
     * @param array<string, mixed> $summary
     *
     * @return list<Content>
     */
    protected static function fileContents(array $summary, StoredFile $file, string $data, string $uri): array
    {
        $mimeType = (string) $file->getMimeType();
        $header = new TextContent(json_encode($summary, \JSON_PRETTY_PRINT | \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES | \JSON_THROW_ON_ERROR));
        if ((str_starts_with($mimeType, 'text/') || \in_array($mimeType, self::TEXT_TYPES, true)) && mb_check_encoding($data, 'UTF-8')) {
            return [$header, new TextContent($data)];
        }
        if (\in_array($mimeType, self::IMAGE_TYPES, true)) {
            return [$header, new ImageContent(base64_encode($data), $mimeType)];
        }

        return [$header, new EmbeddedResource(new BlobResourceContents($uri, $mimeType, base64_encode($data)))];
    }

    /** @return array<string, mixed> */
    protected static function fileSummary(StoredFile $file): array
    {
        return [
            'id' => (string) $file->getId(),
            'name' => $file->getOriginalName(),
            'mimeType' => $file->getMimeType(),
            'size' => $file->getSize(),
            'hasContent' => $file->hasContent(),
        ];
    }

    /** @return array<string, mixed> */
    protected function submissionSummary(Submission $submission, bool $withContent = false): array
    {
        $data = [
            'id' => (string) $submission->getId(),
            'testId' => (string) $submission->getTest()?->getId(),
            'testTitle' => $submission->getTest()?->getTitle(),
            'students' => array_values($submission->getStudents()->map(fn (Student $s) => ['id' => (string) $s->getId(), 'name' => $s->getLastName().' '.$s->getFirstName()])->toArray()),
            'isGroup' => $submission->isGroup(),
            'status' => $submission->getStatus()->value,
            'gradedAt' => $submission->getGradedAt()?->format(\DATE_ATOM),
            // Kept when it goes back to "to_review": the grade sent out then must be sent again once reviewed.
            'submittedAt' => $submission->getSubmittedAt()?->format(\DATE_ATOM),
            'hasContent' => null !== $submission->getContent(),
            'hasNotes' => null !== $submission->getNotes(),
            'hasReview' => $submission->hasReview(),
            'hasFeedback' => $submission->hasFeedback(),
            'fileCount' => $submission->getFiles()->count(),
            'maxFiles' => $submission->getMaxFiles(),
            'totalPoints' => $submission->getTotalPoints(),
            'totalWeight' => $submission->getTest()?->getTotalWeight(),
            // points / total × (max − min) + min, rounded (quarter points); null until every section is scored.
            'grade' => $this->gradeScale->gradeOf($submission),
        ];
        if ($withContent) {
            $data['content'] = $submission->getContent();
            $data['notes'] = $submission->getNotes();
            // The teacher's private review: never to be shown to the student.
            $data['review'] = [
                'good' => $submission->getReviewGood(),
                'bad' => $submission->getReviewBad(),
                'missing' => $submission->getReviewMissing(),
                'extra' => $submission->getReviewExtra(),
            ];
            // The feedback the student reads, in this order.
            $data['feedback'] = [
                'intro' => $submission->getFeedbackIntro(),
                'good' => $submission->getFeedbackGood(),
                'bad' => $submission->getFeedbackBad(),
                'missing' => $submission->getFeedbackMissing(),
                'extra' => $submission->getFeedbackExtra(),
                'outro' => $submission->getFeedbackOutro(),
            ];
            $data['files'] = array_values($submission->getFiles()->map(self::fileSummary(...))->toArray());
            // Every section of the grading scale, with null points while it is not scored.
            $data['scores'] = array_map(
                fn (GradingSection $section) => self::gradingSectionSummary($section) + ['points' => $submission->getPoints($section)],
                array_values($submission->getTest()?->getGradingSections()->toArray() ?? []),
            );
        }

        return $data;
    }
}
