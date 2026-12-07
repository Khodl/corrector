<?php

namespace App\Mcp;

use App\Entity\Assessment\Submission;
use App\Entity\Assessment\Test;
use App\Entity\Course\Lesson;
use App\Entity\School\Student;
use App\Enum\Assessment\SubmissionStatus;
use Mcp\Capability\Attribute\McpTool;
use Mcp\Capability\Attribute\Schema;
use Mcp\Schema\ToolAnnotations;

/**
 * MCP tools for tests and the students' submissions.
 */
final class AssessmentTools extends AbstractAdminTools
{
    /**
     * Lists every test with its number of lessons, of submissions and of submissions still to grade.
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
     * Gets a test: its description, its lessons and its submissions (without their content).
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
        usort($submissions, fn (Submission $a, Submission $b) => [$a->getStudent()?->getLastName(), $a->getStudent()?->getFirstName()] <=> [$b->getStudent()?->getLastName(), $b->getStudent()?->getFirstName()]);

        return self::testSummary($test) + [
            'description' => $test->getDescription(),
            'lessons' => array_values($test->getLessons()->map(self::lessonSummary(...))->toArray()),
            'submissions' => array_map(self::submissionSummary(...), $submissions),
        ];
    }

    /**
     * Creates a test, linked to zero, one or several lessons (possibly from different courses).
     *
     * @param string       $title       Title, 200 characters at most
     * @param string|null  $description Optional description (instructions, duration…)
     * @param list<string> $lessonIds   Ids of the lessons the test covers
     *
     * @return array<string, mixed>
     */
    #[McpTool(name: 'create_test')]
    public function createTest(string $title, ?string $description = null, #[Schema(items: ['type' => 'string'])] array $lessonIds = []): array
    {
        $em = $this->em();
        $test = (new Test())->setTitle($title)->setDescription(self::clearable($description, null));
        foreach ($this->findAll($em, Lesson::class, $lessonIds) as $lesson) {
            $test->addLesson($lesson);
        }
        $em->persist($test);
        $this->save($em, $test);

        return self::testSummary($test);
    }

    /**
     * Updates a test. Omitted fields keep their value; an empty description clears it.
     * lessonIds, when given, replaces the whole list of lessons ([] unlinks them all).
     *
     * @param string            $id          Test id
     * @param string|null       $title       New title
     * @param string|null       $description New description, or "" to clear it
     * @param list<string>|null $lessonIds   Ids of all the lessons the test covers
     *
     * @return array<string, mixed>
     */
    #[McpTool(name: 'update_test', annotations: new ToolAnnotations(idempotentHint: true))]
    public function updateTest(string $id, ?string $title = null, ?string $description = null, #[Schema(items: ['type' => 'string'])] ?array $lessonIds = null): array
    {
        $em = $this->em();
        $test = $this->find($em, Test::class, $id);
        if (null !== $title) {
            $test->setTitle($title);
        }
        $test->setDescription(self::clearable($description, $test->getDescription()));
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
     * Deletes a test and all its submissions.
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
     * Gets a submission with the student's full answer.
     *
     * @param string $id Submission id
     *
     * @return array<string, mixed>
     */
    #[McpTool(name: 'get_submission', annotations: new ToolAnnotations(readOnlyHint: true))]
    public function getSubmission(string $id): array
    {
        return self::submissionSummary($this->find($this->em(), Submission::class, $id), true);
    }

    /**
     * Records a student's submission for a test. A student has at most one submission per test.
     *
     * @param string           $testId    Test id
     * @param string           $studentId Student id
     * @param string|null      $content   The answer as text; leave empty for a paper copy
     * @param SubmissionStatus $status    Whether it is graded yet
     *
     * @return array<string, mixed>
     */
    #[McpTool(name: 'create_submission')]
    public function createSubmission(string $testId, string $studentId, ?string $content = null, SubmissionStatus $status = SubmissionStatus::ToGrade): array
    {
        $em = $this->em();
        $test = $this->find($em, Test::class, $testId);
        $submission = (new Submission())
            ->setStudent($this->find($em, Student::class, $studentId))
            ->setStatus($status)
            ->setContent(self::clearable($content, null));
        $test->addSubmission($submission);
        $em->persist($submission);
        $this->save($em, $submission);

        return self::submissionSummary($submission);
    }

    /**
     * Updates a submission, typically to mark it graded. Omitted fields keep their value; an empty content clears it.
     *
     * @param string                $id      Submission id
     * @param SubmissionStatus|null $status  New status
     * @param string|null           $content New answer text, or "" to clear it
     *
     * @return array<string, mixed>
     */
    #[McpTool(name: 'update_submission', annotations: new ToolAnnotations(idempotentHint: true))]
    public function updateSubmission(string $id, ?SubmissionStatus $status = null, ?string $content = null): array
    {
        $em = $this->em();
        $submission = $this->find($em, Submission::class, $id);
        if (null !== $status) {
            $submission->setStatus($status);
        }
        $submission->setContent(self::clearable($content, $submission->getContent()));
        $this->save($em, $submission);

        return self::submissionSummary($submission);
    }

    /**
     * Deletes a submission.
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
        $summary = self::submissionSummary($submission);
        $submission->getTest()?->removeSubmission($submission);
        $em->remove($submission);
        $em->flush();

        return ['deleted' => $id] + $summary;
    }
}
