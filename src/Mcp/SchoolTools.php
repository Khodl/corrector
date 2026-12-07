<?php

namespace App\Mcp;

use App\Entity\Assessment\Submission;
use App\Entity\Course\Course;
use App\Entity\School\SchoolClass;
use App\Entity\School\Student;
use App\Enum\School\Language;
use App\Repository\Assessment\SubmissionRepository;
use App\School\StudentRemover;
use Doctrine\Persistence\ManagerRegistry;
use Mcp\Capability\Attribute\McpTool;
use Mcp\Capability\Attribute\Schema;
use Mcp\Schema\ToolAnnotations;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/**
 * MCP tools for classes and students.
 */
final class SchoolTools extends AbstractAdminTools
{
    public function __construct(
        ManagerRegistry $registry,
        ValidatorInterface $validator,
        private readonly StudentRemover $studentRemover,
    ) {
        parent::__construct($registry, $validator);
    }

    /**
     * Lists every class with its language, its courses and its number of students.
     *
     * @return array<string, mixed>
     */
    #[McpTool(name: 'list_classes', annotations: new ToolAnnotations(readOnlyHint: true))]
    public function listClasses(): array
    {
        $classes = $this->em()->getRepository(SchoolClass::class)->findBy([], ['name' => 'ASC']);

        return ['classes' => array_map(self::classSummary(...), $classes)];
    }

    /**
     * Gets a class and its students.
     *
     * @param string $id Class id
     *
     * @return array<string, mixed>
     */
    #[McpTool(name: 'get_class', annotations: new ToolAnnotations(readOnlyHint: true))]
    public function getClass(string $id): array
    {
        $class = $this->find($this->em(), SchoolClass::class, $id);

        return self::classSummary($class) + [
            'students' => array_values($class->getStudents()->map(fn (Student $s) => [
                'id' => (string) $s->getId(),
                'lastName' => $s->getLastName(),
                'firstName' => $s->getFirstName(),
            ])->toArray()),
        ];
    }

    /**
     * Creates a class, optionally following one or several courses.
     *
     * @param string       $name      Name, 150 characters at most
     * @param Language     $language  Teaching language of the class
     * @param list<string> $courseIds Ids of the courses the class follows
     *
     * @return array<string, mixed>
     */
    #[McpTool(name: 'create_class')]
    public function createClass(string $name, Language $language, #[Schema(items: ['type' => 'string'])] array $courseIds = []): array
    {
        $em = $this->em();
        $class = (new SchoolClass())->setName($name)->setLanguage($language);
        foreach ($this->findAll($em, Course::class, $courseIds) as $course) {
            $class->addCourse($course);
        }
        $em->persist($class);
        $this->save($em, $class);

        return self::classSummary($class);
    }

    /**
     * Updates a class. Omitted fields keep their value. Use update_class_courses to change its courses.
     *
     * @param string        $id       Class id
     * @param string|null   $name     New name
     * @param Language|null $language New teaching language
     *
     * @return array<string, mixed>
     */
    #[McpTool(name: 'update_class', annotations: new ToolAnnotations(idempotentHint: true))]
    public function updateClass(string $id, ?string $name = null, ?Language $language = null): array
    {
        $em = $this->em();
        $class = $this->find($em, SchoolClass::class, $id);
        if (null !== $name) {
            $class->setName($name);
        }
        if (null !== $language) {
            $class->setLanguage($language);
        }
        $this->save($em, $class);

        return self::classSummary($class);
    }

    /**
     * Deletes a class. Its students are kept, without this class.
     *
     * @param string $id Class id
     *
     * @return array<string, mixed>
     */
    #[McpTool(name: 'delete_class', annotations: new ToolAnnotations(destructiveHint: true))]
    public function deleteClass(string $id): array
    {
        $em = $this->em();
        $class = $this->find($em, SchoolClass::class, $id);
        $em->remove($class);
        $em->flush();

        return ['deleted' => $id, 'name' => $class->getName()];
    }

    /**
     * Adds courses to a class and/or removes courses from it. A class follows zero, one or several courses.
     *
     * @param string       $classId Class id
     * @param list<string> $add     Ids of the courses to add
     * @param list<string> $remove  Ids of the courses to remove
     *
     * @return array<string, mixed>
     */
    #[McpTool(name: 'update_class_courses', annotations: new ToolAnnotations(idempotentHint: true))]
    public function updateClassCourses(
        string $classId,
        #[Schema(items: ['type' => 'string'])] array $add = [],
        #[Schema(items: ['type' => 'string'])] array $remove = [],
    ): array {
        $em = $this->em();
        $class = $this->find($em, SchoolClass::class, $classId);
        foreach ($this->findAll($em, Course::class, $add) as $course) {
            $class->addCourse($course);
        }
        foreach ($this->findAll($em, Course::class, $remove) as $course) {
            $class->removeCourse($course);
        }
        $em->flush();

        return self::classSummary($class);
    }

    /**
     * Adds students to a class and/or removes students from it. A student can be in several classes.
     *
     * @param string       $classId Class id
     * @param list<string> $add     Ids of the students to add
     * @param list<string> $remove  Ids of the students to remove
     *
     * @return array<string, mixed>
     */
    #[McpTool(name: 'update_class_students', annotations: new ToolAnnotations(idempotentHint: true))]
    public function updateClassStudents(
        string $classId,
        #[Schema(items: ['type' => 'string'])] array $add = [],
        #[Schema(items: ['type' => 'string'])] array $remove = [],
    ): array {
        $em = $this->em();
        $class = $this->find($em, SchoolClass::class, $classId);
        foreach ($this->findAll($em, Student::class, $add) as $student) {
            $class->addStudent($student);
        }
        foreach ($this->findAll($em, Student::class, $remove) as $student) {
            $class->removeStudent($student);
        }
        $em->flush();

        return self::classSummary($class);
    }

    /**
     * Lists students by last name, optionally only those of one class or whose name contains a text.
     *
     * @param string|null $classId Only the students of this class
     * @param string|null $search  Text searched in the last and first names (case-insensitive; accents must match)
     *
     * @return array<string, mixed>
     */
    #[McpTool(name: 'list_students', annotations: new ToolAnnotations(readOnlyHint: true))]
    public function listStudents(?string $classId = null, ?string $search = null): array
    {
        $em = $this->em();
        $qb = $em->getRepository(Student::class)->createQueryBuilder('s')
            ->leftJoin('s.schoolClasses', 'c')->addSelect('c')
            ->orderBy('s.lastName', 'ASC')->addOrderBy('s.firstName', 'ASC');
        if (null !== $classId) {
            $class = $this->find($em, SchoolClass::class, $classId);
            // The UUID type is explicit: an entity parameter is not converted on every platform (SQLite stores UUIDs as binary).
            $qb->innerJoin('s.schoolClasses', 'filter', 'WITH', 'filter.id = :class')
                ->setParameter('class', $class->getId(), UuidType::NAME);
        }
        if (null !== $search && '' !== trim($search)) {
            $qb->andWhere('LOWER(s.lastName) LIKE :search OR LOWER(s.firstName) LIKE :search')
                ->setParameter('search', '%'.mb_strtolower(trim($search)).'%');
        }

        return ['students' => array_map(self::studentSummary(...), $qb->getQuery()->getResult())];
    }

    /**
     * Gets a student, their classes and their submissions, alone or in a group (without content).
     *
     * @param string $id Student id
     *
     * @return array<string, mixed>
     */
    #[McpTool(name: 'get_student', annotations: new ToolAnnotations(readOnlyHint: true))]
    public function getStudent(string $id): array
    {
        $em = $this->em();
        $student = $this->find($em, Student::class, $id);
        /** @var SubmissionRepository $repository */
        $repository = $em->getRepository(Submission::class);
        $submissions = $repository->findByStudent($student);

        return self::studentSummary($student) + [
            'submissions' => array_map($this->submissionSummary(...), $submissions),
        ];
    }

    /**
     * Creates a student, optionally in one or several classes.
     *
     * @param string       $lastName  Last name
     * @param string       $firstName First name
     * @param list<string> $classIds  Ids of the student's classes
     *
     * @return array<string, mixed>
     */
    #[McpTool(name: 'create_student')]
    public function createStudent(string $lastName, string $firstName, #[Schema(items: ['type' => 'string'])] array $classIds = []): array
    {
        $em = $this->em();
        $student = (new Student())->setLastName($lastName)->setFirstName($firstName);
        foreach ($this->findAll($em, SchoolClass::class, $classIds) as $class) {
            $class->addStudent($student);
        }
        $em->persist($student);
        $this->save($em, $student);

        return self::studentSummary($student);
    }

    /**
     * Renames a student. Omitted fields keep their value. Use update_class_students to change their classes.
     *
     * @param string      $id        Student id
     * @param string|null $lastName  New last name
     * @param string|null $firstName New first name
     *
     * @return array<string, mixed>
     */
    #[McpTool(name: 'update_student', annotations: new ToolAnnotations(idempotentHint: true))]
    public function updateStudent(string $id, ?string $lastName = null, ?string $firstName = null): array
    {
        $em = $this->em();
        $student = $this->find($em, Student::class, $id);
        if (null !== $lastName) {
            $student->setLastName($lastName);
        }
        if (null !== $firstName) {
            $student->setFirstName($firstName);
        }
        $this->save($em, $student);

        return self::studentSummary($student);
    }

    /**
     * Deletes a student with the submissions they handed in alone. Their group submissions are kept for the other members.
     *
     * @param string $id Student id
     *
     * @return array<string, mixed>
     */
    #[McpTool(name: 'delete_student', annotations: new ToolAnnotations(destructiveHint: true))]
    public function deleteStudent(string $id): array
    {
        $student = $this->find($this->em(), Student::class, $id);
        $submissionCount = $this->studentRemover->remove($student);

        return ['deleted' => $id, 'name' => $student->getFullName(), 'deletedSubmissions' => $submissionCount];
    }
}
