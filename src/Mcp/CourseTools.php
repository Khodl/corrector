<?php

namespace App\Mcp;

use App\Entity\Course\Course;
use App\Entity\Course\Lesson;
use App\Entity\School\SchoolClass;
use Mcp\Capability\Attribute\McpTool;
use Mcp\Exception\ToolCallException;
use Mcp\Schema\ToolAnnotations;

/**
 * MCP tools for courses and their lessons.
 */
final class CourseTools extends AbstractAdminTools
{
    /**
     * Lists every course with its number of lessons and of classes.
     *
     * @return array<string, mixed>
     */
    #[McpTool(name: 'list_courses', annotations: new ToolAnnotations(readOnlyHint: true))]
    public function listCourses(): array
    {
        $courses = $this->em()->getRepository(Course::class)->findBy([], ['title' => 'ASC']);

        return ['courses' => array_map(self::courseSummary(...), $courses)];
    }

    /**
     * Gets a course: its description, its lessons in order (without their content) and the classes that follow it.
     *
     * @param string $id Course id
     *
     * @return array<string, mixed>
     */
    #[McpTool(name: 'get_course', annotations: new ToolAnnotations(readOnlyHint: true))]
    public function getCourse(string $id): array
    {
        $course = $this->find($this->em(), Course::class, $id);

        return self::courseSummary($course) + [
            'description' => $course->getDescription(),
            'lessons' => array_values($course->getLessons()->map(self::lessonSummary(...))->toArray()),
            'classes' => array_values($course->getSchoolClasses()->map(self::classSummary(...))->toArray()),
        ];
    }

    /**
     * Creates a course.
     *
     * @param string      $title       Title, 150 characters at most
     * @param string|null $description Optional description
     *
     * @return array<string, mixed>
     */
    #[McpTool(name: 'create_course')]
    public function createCourse(string $title, ?string $description = null): array
    {
        $em = $this->em();
        $course = (new Course())->setTitle($title)->setDescription(self::clearable($description, null));
        $em->persist($course);
        $this->save($em, $course);

        return self::courseSummary($course);
    }

    /**
     * Updates a course. Omitted fields keep their value; an empty description clears it.
     *
     * @param string      $id          Course id
     * @param string|null $title       New title
     * @param string|null $description New description, or "" to clear it
     *
     * @return array<string, mixed>
     */
    #[McpTool(name: 'update_course', annotations: new ToolAnnotations(idempotentHint: true))]
    public function updateCourse(string $id, ?string $title = null, ?string $description = null): array
    {
        $em = $this->em();
        $course = $this->find($em, Course::class, $id);
        if (null !== $title) {
            $course->setTitle($title);
        }
        $course->setDescription(self::clearable($description, $course->getDescription()));
        $this->save($em, $course);

        return self::courseSummary($course);
    }

    /**
     * Deletes a course and its lessons. Refused while classes follow the course: move them to another course first.
     *
     * @param string $id Course id
     *
     * @return array<string, mixed>
     */
    #[McpTool(name: 'delete_course', annotations: new ToolAnnotations(destructiveHint: true))]
    public function deleteCourse(string $id): array
    {
        $em = $this->em();
        $course = $this->find($em, Course::class, $id);
        if (!$course->getSchoolClasses()->isEmpty()) {
            $names = $course->getSchoolClasses()->map(fn (SchoolClass $c) => $c->getName())->toArray();
            throw new ToolCallException(\sprintf('The course "%s" is followed by classes (%s). Assign them to another course before deleting it.', $course->getTitle(), implode(', ', $names)));
        }

        $em->remove($course);
        $em->flush();

        return ['deleted' => $id, 'title' => $course->getTitle()];
    }

    /**
     * Gets a lesson with its full content and the tests that cover it.
     *
     * @param string $id Lesson id
     *
     * @return array<string, mixed>
     */
    #[McpTool(name: 'get_lesson', annotations: new ToolAnnotations(readOnlyHint: true))]
    public function getLesson(string $id): array
    {
        $lesson = $this->find($this->em(), Lesson::class, $id);

        return self::lessonSummary($lesson) + [
            'content' => $lesson->getContent(),
            'tests' => array_values($lesson->getTests()->map(self::testSummary(...))->toArray()),
        ];
    }

    /**
     * Adds a lesson to a course. Without a position, it goes after the last lesson.
     *
     * @param string      $courseId Course id
     * @param string      $title    Title, 200 characters at most
     * @param string|null $content  Optional content
     * @param int|null    $position Position in the course (1, 2, 3…)
     *
     * @return array<string, mixed>
     */
    #[McpTool(name: 'create_lesson')]
    public function createLesson(string $courseId, string $title, ?string $content = null, ?int $position = null): array
    {
        $em = $this->em();
        $course = $this->find($em, Course::class, $courseId);
        $lesson = (new Lesson())->setTitle($title)->setContent(self::clearable($content, null))->setPosition($position);
        $course->addLesson($lesson);
        $em->persist($lesson);
        $this->save($em, $lesson);

        return self::lessonSummary($lesson);
    }

    /**
     * Updates a lesson. Omitted fields keep their value; an empty content clears it.
     *
     * @param string      $id       Lesson id
     * @param string|null $title    New title
     * @param string|null $content  New content, or "" to clear it
     * @param int|null    $position New position in the course
     *
     * @return array<string, mixed>
     */
    #[McpTool(name: 'update_lesson', annotations: new ToolAnnotations(idempotentHint: true))]
    public function updateLesson(string $id, ?string $title = null, ?string $content = null, ?int $position = null): array
    {
        $em = $this->em();
        $lesson = $this->find($em, Lesson::class, $id);
        if (null !== $title) {
            $lesson->setTitle($title);
        }
        if (null !== $position) {
            $lesson->setPosition($position);
        }
        $lesson->setContent(self::clearable($content, $lesson->getContent()));
        $this->save($em, $lesson);

        return self::lessonSummary($lesson);
    }

    /**
     * Deletes a lesson. Tests that covered it stay, without this lesson.
     *
     * @param string $id Lesson id
     *
     * @return array<string, mixed>
     */
    #[McpTool(name: 'delete_lesson', annotations: new ToolAnnotations(destructiveHint: true))]
    public function deleteLesson(string $id): array
    {
        $em = $this->em();
        $lesson = $this->find($em, Lesson::class, $id);
        $em->remove($lesson);
        $em->flush();

        return ['deleted' => $id, 'title' => $lesson->getTitle()];
    }
}
