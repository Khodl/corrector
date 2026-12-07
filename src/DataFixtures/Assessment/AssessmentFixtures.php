<?php

namespace App\DataFixtures\Assessment;

use App\DataFixtures\Course\CourseFixtures;
use App\DataFixtures\School\SchoolFixtures;
use App\DataFixtures\SeededFaker;
use App\Entity\Assessment\Submission;
use App\Entity\Assessment\Test;
use App\Entity\Course\Course;
use App\Entity\Course\Lesson;
use App\Entity\School\SchoolClass;
use App\Entity\School\Student;
use App\Enum\Assessment\SubmissionStatus;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Common\DataFixtures\DependentFixtureInterface;
use Doctrine\Persistence\ObjectManager;
use Faker\Generator;

/**
 * Tests and the students' submissions (Faker, seeded). Edge cases covered:
 * a test on two lessons of different courses, a test with no lessons, no description
 * and no submissions, submissions without content, students who handed nothing in,
 * students with submissions for several tests, and group submissions (pairs, a group of three,
 * a student alone in one test and in a group in another).
 */
class AssessmentFixtures extends Fixture implements DependentFixtureInterface
{
    public function load(ObjectManager $manager): void
    {
        $fr = SeededFaker::create('fr_FR', 4000);
        $en = SeededFaker::create('en_GB', 4100);

        $php = $this->lessonsOf(0);          // Programmation PHP
        $databases = $this->lessonsOf(1);    // Bases de données relationnelles
        $web = $this->lessonsOf(3);          // Web Development Fundamentals
        $frStudents = $this->studentsOf(0);  // BTS SIO 1re année
        $enStudents = $this->studentsOf(3);  // Bachelor Web — Group A

        // French test on the first two PHP lessons: most students handed something in, some are graded.
        $loops = (new Test())
            ->setTitle('Contrôle — boucles et tableaux')
            ->setDescription("Durée : 1 h. Documents autorisés : aucun.\nÉcrire une fonction qui inverse un tableau sans utiliser array_reverse().")
            ->addLesson($php[0])
            ->addLesson($php[1]);
        foreach (\array_slice($frStudents, 0, -3) as $i => $student) {
            $this->submit($loops, [$student], $fr, 0 === $i % 3 ? SubmissionStatus::ToGrade : SubmissionStatus::Graded);
        }
        // Mixed French/English answer, as students sometimes write.
        $this->submit($loops, [$frStudents[\count($frStudents) - 3]], $fr, SubmissionStatus::ToGrade)
            ->setContent("Réponse : j'utilise une boucle for qui part de la fin. Complexité O(n), I think it's optimal… pas sûr pour les clés non numériques.");

        // Test covering lessons of two courses, without description; nothing graded yet.
        // Project done in pairs, plus one group of three: the same students handed in alone for $loops.
        $final = (new Test())
            ->setTitle('Évaluation finale — PHP & bases de données')
            ->addLesson($php[\count($php) - 1])
            ->addLesson($databases[0]);
        $this->submit($final, \array_slice($frStudents, 0, 2), $fr, SubmissionStatus::ToGrade);
        $this->submit($final, \array_slice($frStudents, 2, 2), $fr, SubmissionStatus::ToGrade);
        $this->submit($final, \array_slice($frStudents, 4, 3), $fr, SubmissionStatus::ToGrade)
            ->setContent("Projet de groupe — schéma de la base, requêtes préparées avec PDO.\nWe split the work: one did the SQL, the others the PHP.");

        // English test, everything graded.
        $quiz = (new Test())
            ->setTitle('Quiz — HTML & CSS basics')
            ->setDescription($en->realText(200))
            ->addLesson($web[0]);
        // The first two answered together, the others alone.
        $this->submit($quiz, \array_slice($enStudents, 0, 2), $en, SubmissionStatus::Graded);
        foreach (\array_slice($enStudents, 2) as $student) {
            $this->submit($quiz, [$student], $en, SubmissionStatus::Graded);
        }

        // Test not linked to any lesson, no description, no submissions.
        $surprise = (new Test())->setTitle('Test surprise — à préparer');

        foreach ([$loops, $final, $quiz, $surprise] as $test) {
            $manager->persist($test);
        }
        $manager->flush();
    }

    public function getDependencies(): array
    {
        return [CourseFixtures::class, SchoolFixtures::class];
    }

    /**
     * @return list<Lesson>
     */
    private function lessonsOf(int $courseIndex): array
    {
        return array_values($this->getReference(CourseFixtures::courseReference($courseIndex), Course::class)->getLessons()->toArray());
    }

    /**
     * @return list<Student>
     */
    private function studentsOf(int $classIndex): array
    {
        $students = $this->getReference(SchoolFixtures::classReference($classIndex), SchoolClass::class)->getStudents()->toArray();
        usort($students, fn (Student $a, Student $b) => [$a->getLastName(), $a->getFirstName()] <=> [$b->getLastName(), $b->getFirstName()]);

        return $students;
    }

    /**
     * One student, or the members of a group. One submission in four has no text (handed in on paper).
     *
     * @param list<Student> $students
     */
    private function submit(Test $test, array $students, Generator $faker, SubmissionStatus $status): Submission
    {
        $submission = (new Submission())
            ->setStatus($status)
            ->setContent($faker->optional(0.75)->realText(600));
        foreach ($students as $student) {
            $submission->addStudent($student);
        }
        $test->addSubmission($submission);

        return $submission;
    }
}
