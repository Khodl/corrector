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
 * and students with submissions for several tests.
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
            $this->submit($loops, $student, $fr, 0 === $i % 3 ? SubmissionStatus::ToGrade : SubmissionStatus::Graded);
        }
        // Mixed French/English answer, as students sometimes write.
        $this->submit($loops, $frStudents[\count($frStudents) - 3], $fr, SubmissionStatus::ToGrade)
            ->setContent("Réponse : j'utilise une boucle for qui part de la fin. Complexité O(n), I think it's optimal… pas sûr pour les clés non numériques.");

        // Test covering lessons of two courses, without description; nothing graded yet.
        $final = (new Test())
            ->setTitle('Évaluation finale — PHP & bases de données')
            ->addLesson($php[\count($php) - 1])
            ->addLesson($databases[0]);
        foreach (\array_slice($frStudents, 0, 5) as $student) {
            $this->submit($final, $student, $fr, SubmissionStatus::ToGrade);
        }

        // English test, everything graded.
        $quiz = (new Test())
            ->setTitle('Quiz — HTML & CSS basics')
            ->setDescription($en->realText(200))
            ->addLesson($web[0]);
        foreach ($enStudents as $student) {
            $this->submit($quiz, $student, $en, SubmissionStatus::Graded);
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

    /** One submission in four has no text (handed in on paper). */
    private function submit(Test $test, Student $student, Generator $faker, SubmissionStatus $status): Submission
    {
        $submission = (new Submission())
            ->setStudent($student)
            ->setStatus($status)
            ->setContent($faker->optional(0.75)->realText(600));
        $test->addSubmission($submission);

        return $submission;
    }
}
