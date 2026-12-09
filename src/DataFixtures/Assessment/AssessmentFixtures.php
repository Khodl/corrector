<?php

namespace App\DataFixtures\Assessment;

use App\DataFixtures\Course\CourseFixtures;
use App\DataFixtures\School\SchoolFixtures;
use App\Assessment\SubmissionFiles;
use App\DataFixtures\SeededFaker;
use App\Entity\Assessment\GradingSection;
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
 * Tests, their grading scales and the students' submissions (Faker, seeded). Edge cases covered:
 * a test on two lessons of different courses, a test with no lessons, no instructions, no grading scale
 * and no submissions, a test with instructions but no grading instructions, submissions without content,
 * students who handed nothing in, students with submissions for several tests, group submissions (pairs,
 * a group of three, a student alone in one test and in a group in another), graded submissions with every
 * section scored, a submission partly scored, submissions with notes and with files (PDF, PHP, image),
 * tests accepting one file (the default) or three, a submission using two of its three, an optional section
 * (extra points) scored for some students only, graded submissions with a review and feedback (some parts
 * left empty), a submission with a partial assessment, submissions to grade with none, a test whose grading
 * instructions changed after grading (submissions to review, some of them with a grade already sent out, two
 * graded again), grades sent out (submitted) and graded ones not sent yet.
 */
class AssessmentFixtures extends Fixture implements DependentFixtureInterface
{
    public function __construct(private readonly SubmissionFiles $submissionFiles)
    {
    }

    public function load(ObjectManager $manager): void
    {
        $fr = SeededFaker::create('fr_FR', 4000);
        $en = SeededFaker::create('en_GB', 4100);

        $php = $this->lessonsOf(0);          // Programmation PHP
        $databases = $this->lessonsOf(1);    // Bases de données relationnelles
        $web = $this->lessonsOf(3);          // Web Development Fundamentals
        $frStudents = $this->studentsOf(0);  // BTS SIO 1re année
        $enStudents = $this->studentsOf(3);  // Bachelor Web — Group A

        // French test on the first two PHP lessons: most students handed something in, the graded ones are fully scored.
        $loops = (new Test())
            ->setTitle('Contrôle — boucles et tableaux')
            ->setInstructions("Durée : 1 h. Documents autorisés : aucun.\nÉcrire une fonction qui inverse un tableau sans utiliser array_reverse().")
            ->setGradingInstructions("Accepter for comme while. Pénaliser l'usage de array_reverse() (0 en logique).\nLes clés non numériques ne sont pas exigées : bonus oral seulement.")
            ->addLesson($php[0])
            ->addLesson($php[1]);
        $this->scale($loops, ['Syntaxe' => 6, 'Logique' => 10, 'Présentation & commentaires' => 4]);
        // Optional section: extra points, scored for some students only.
        $loops->addGradingSection((new GradingSection())->setTitle('Bonus — clés non numériques / string keys')->setWeight(2)->setOptional(true));
        foreach (\array_slice($frStudents, 0, -3) as $i => $student) {
            $this->submit($loops, [$student], $fr, 0 === $i % 3 ? SubmissionStatus::ToGrade : SubmissionStatus::Graded);
        }
        // Mixed French/English answer, as students sometimes write; partly scored, with notes and its source file.
        $mixed = $this->submit($loops, [$frStudents[\count($frStudents) - 3]], $fr, SubmissionStatus::ToGrade)
            ->setContent("Réponse : j'utilise une boucle for qui part de la fin. Complexité O(n), I think it's optimal… pas sûr pour les clés non numériques.")
            ->setNotes('Rendu 10 min en retard (problème de réseau). Handed in from home — à vérifier en classe.')
            ->setPoints($loops->getGradingSections()[0], 5.5)
            // Assessment started: review partly written, feedback with only its intro.
            ->setReviewGood('Boucle for depuis la fin, correcte. Complexity O(n) well identified.')
            ->setReviewMissing('Cas du tableau vide non traité ; clés non numériques ignorées.')
            ->setFeedbackIntro("Merci pour ton rendu, malgré le souci de réseau.");
        $this->submissionFiles->attachContent($mixed, "<?php\n\n// Inverse un tableau — reverse an array without array_reverse()\nfunction inverser(array \$t): array\n{\n    \$r = [];\n    for (\$i = count(\$t) - 1; \$i >= 0; --\$i) {\n        \$r[] = \$t[\$i];\n    }\n\n    return \$r;\n}\n", 'inverser.php');

        // Test covering lessons of two courses, with instructions but no grading instructions; nothing graded yet.
        // Project done in pairs, plus one group of three: the same students handed in alone for $loops.
        $final = (new Test())
            ->setTitle('Évaluation finale — PHP & bases de données')
            ->setInstructions("Projet en binôme : une mini-application de gestion de bibliothèque.\nRendre le schéma SQL (PDF) et le code PHP.")
            ->setMaxFiles(3)
            ->addLesson($php[\count($php) - 1])
            ->addLesson($databases[0]);
        $this->scale($final, ['Modèle de données' => 8, 'Requêtes SQL' => 5, 'Code PHP' => 5, 'Soutenance orale' => 2]);
        $this->submit($final, \array_slice($frStudents, 0, 2), $fr, SubmissionStatus::ToGrade);
        $pair = $this->submit($final, \array_slice($frStudents, 2, 2), $fr, SubmissionStatus::ToGrade)
            ->setNotes('Binôme formé tardivement : un seul a fait la soutenance.');
        $this->submissionFiles->attachContent($pair, self::minimalPdf('Schema de la base - bibliotheque'), 'schema-bibliotheque.pdf');
        $group = $this->submit($final, \array_slice($frStudents, 4, 3), $fr, SubmissionStatus::ToGrade)
            ->setContent("Projet de groupe — schéma de la base, requêtes préparées avec PDO.\nWe split the work: one did the SQL, the others the PHP.");
        $this->submissionFiles->attachContent($group, self::minimalPdf('Projet de groupe - modele relationnel'), 'modèle-relationnel.pdf');
        $this->submissionFiles->attachContent($group, "CREATE TABLE livre (\n    id SERIAL PRIMARY KEY,\n    titre VARCHAR(200) NOT NULL -- « Les Misérables »…\n);\n", 'schema.sql', 'application/sql');

        // English test, everything graded with half points.
        $quiz = (new Test())
            ->setTitle('Quiz — HTML & CSS basics')
            ->setInstructions($en->realText(200))
            ->setGradingInstructions("One point per correct answer, half a point when the selector is right but the property is wrong.\nAccept American and British spellings (color / colour in comments).")
            ->addLesson($web[0]);
        $this->scale($quiz, ['HTML structure' => 5, 'CSS selectors' => 3.5, 'Accessibility' => 1.5]);
        // The first two answered together (with a screenshot), the others alone.
        $screenshot = $this->submit($quiz, \array_slice($enStudents, 0, 2), $en, SubmissionStatus::Graded);
        $this->submissionFiles->attachContent($screenshot, self::tinyPng(), 'screenshot.png');
        foreach (\array_slice($enStudents, 2) as $student) {
            $this->submit($quiz, [$student], $en, SubmissionStatus::Graded);
        }

        // Test not linked to any lesson, no instructions, no grading scale, no submissions.
        $surprise = (new Test())->setTitle('Test surprise — à préparer');

        // Every graded submission has points in each section, drawn between a third of the weight and the weight.
        foreach ([$loops, $final, $quiz] as $test) {
            foreach ($test->getSubmissions() as $submission) {
                if ($submission->isGraded()) {
                    foreach ($test->getGradingSections() as $section) {
                        if ($section->isOptional() && $fr->boolean()) {
                            continue; // No extra points for this one: the optional section stays unscored.
                        }
                        $weight = (float) $section->getWeight();
                        $submission->setPoints($section, round($fr->randomFloat(2, $weight / 3, $weight) * 2) / 2);
                    }
                    $this->assess($submission, $test === $quiz ? $en : $fr);
                }
            }
        }

        // Grades sent out: three of $loops (sent before the change below, so to review and to send again), half of $quiz.
        $sent = 0;
        foreach ($loops->getSubmissions() as $submission) {
            if ($submission->isGraded() && $sent++ < 3) {
                $submission->setStatus(SubmissionStatus::Submitted);
            }
        }
        foreach (array_values($quiz->getSubmissions()->toArray()) as $i => $submission) {
            if (0 === $i % 2) {
                $submission->setStatus(SubmissionStatus::Submitted);
            }
        }

        // The grading instructions of $loops changed after the correction: its graded submissions go to "to review",
        // and the first two have already been corrected again.
        $loops->setGradingInstructions($loops->getGradingInstructions()."\nAjout : tableau vide → retourner [] (1 point en logique). Empty array must be handled.");
        $reviewed = 0;
        foreach ($loops->getSubmissions() as $submission) {
            if ($submission->isToReview() && $reviewed++ < 2) {
                $submission->setStatus(SubmissionStatus::Graded);
            }
        }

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
     * @param array<string, float|int> $sections Title => weight, in order
     */
    private function scale(Test $test, array $sections): void
    {
        foreach ($sections as $title => $weight) {
            $test->addGradingSection((new GradingSection())->setTitle($title)->setWeight((float) $weight));
        }
    }

    /** A valid one-page PDF showing a line of (ASCII) text. */
    private static function minimalPdf(string $text): string
    {
        $stream = 'BT /F1 18 Tf 72 720 Td ('.addcslashes($text, '()\\').') Tj ET';
        $objects = [
            '<< /Type /Catalog /Pages 2 0 R >>',
            '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Contents 4 0 R /Resources << /Font << /F1 5 0 R >> >> >>',
            '<< /Length '.\strlen($stream)." >>\nstream\n".$stream."\nendstream",
            '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
        ];
        $pdf = "%PDF-1.4\n";
        $offsets = [];
        foreach ($objects as $i => $object) {
            $offsets[] = \strlen($pdf);
            $pdf .= ($i + 1)." 0 obj\n".$object."\nendobj\n";
        }
        $xref = \strlen($pdf);
        $pdf .= "xref\n0 ".(\count($objects) + 1)."\n0000000000 65535 f \n";
        foreach ($offsets as $offset) {
            $pdf .= \sprintf("%010d 00000 n \n", $offset);
        }

        return $pdf."trailer\n<< /Size ".(\count($objects) + 1)." /Root 1 0 R >>\nstartxref\n".$xref."\n%%EOF\n";
    }

    /** A 1×1 PNG. */
    private static function tinyPng(): string
    {
        return (string) base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');
    }

    /**
     * Review and feedback of a graded submission; "extra" parts are often left empty (nothing beyond what was asked).
     */
    private function assess(Submission $submission, Generator $faker): void
    {
        $submission
            ->setReviewGood($faker->realText(120))
            ->setReviewBad($faker->realText(120))
            ->setReviewMissing($faker->optional(0.7)->realText(100))
            ->setReviewExtra($faker->optional(0.3)->realText(80))
            ->setFeedbackIntro($faker->realText(80))
            ->setFeedbackGood($faker->realText(150))
            ->setFeedbackBad($faker->realText(150))
            ->setFeedbackMissing($faker->optional(0.7)->realText(120))
            ->setFeedbackExtra($faker->optional(0.3)->realText(80))
            ->setFeedbackOutro($faker->optional(0.8)->realText(80));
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
