<?php

namespace App\Tests\Entity\Assessment;

use App\Entity\Assessment\GradingSection;
use App\Entity\Assessment\Submission;
use App\Entity\Assessment\Test;
use App\Entity\Course\Course;
use App\Entity\Course\Lesson;
use App\Entity\School\SchoolClass;
use App\Entity\School\Student;
use App\Enum\Assessment\SubmissionStatus;
use App\Enum\School\Language;
use PHPUnit\Framework\TestCase;

class TestTest extends TestCase
{
    public function testLessonsFromSeveralCoursesAreLinkedOnBothSides(): void
    {
        $php = (new Course())->setTitle('Programmation PHP');
        $web = (new Course())->setTitle('Web Development Fundamentals');
        $loops = (new Lesson())->setTitle('Les boucles');
        $html = (new Lesson())->setTitle('HTML basics');
        $php->addLesson($loops);
        $web->addLesson($html);

        $test = (new Test())->setTitle('Évaluation croisée');
        $test->addLesson($loops)->addLesson($html)->addLesson($loops);

        self::assertCount(2, $test->getLessons());
        self::assertTrue($loops->getTests()->contains($test));

        $loops->removeTest($test);

        self::assertFalse($test->getLessons()->contains($loops));
        self::assertCount(0, $loops->getTests());
    }

    public function testNewTestHasNoLessonsAndNoSubmissions(): void
    {
        $test = (new Test())->setTitle('Test surprise');

        self::assertCount(0, $test->getLessons());
        self::assertSame(0, $test->countSubmissions());
        self::assertSame(0, $test->countSubmissions(SubmissionStatus::ToGrade));
    }

    public function testSubmissionsAreCountedByStatus(): void
    {
        $test = (new Test())->setTitle('Contrôle — tableaux');
        $graded = (new Submission())->addStudent((new Student())->setLastName('Lefèvre')->setFirstName('Zoé'))->setStatus(SubmissionStatus::Graded);
        $toGrade = (new Submission())->addStudent((new Student())->setLastName('Smith')->setFirstName('Jack'));

        $test->addSubmission($graded)->addSubmission($toGrade);

        self::assertSame($test, $toGrade->getTest());
        self::assertSame(SubmissionStatus::ToGrade, $toGrade->getStatus(), 'A new submission is to be graded.');
        self::assertFalse($toGrade->isGraded());
        self::assertTrue($graded->isGraded());
        self::assertSame(2, $test->countSubmissions());
        self::assertSame(1, $test->countSubmissions(SubmissionStatus::Graded));

        $test->removeSubmission($graded);

        self::assertSame(0, $test->countSubmissions(SubmissionStatus::Graded));
    }

    public function testChangingTheCorrectionPutsGradedSubmissionsToReview(): void
    {
        $test = (new Test())->setTitle('Contrôle — boucles')->setGradingInstructions("Accepter for comme while.");
        $section = (new GradingSection())->setTitle('Logique')->setWeight(10);
        $test->addGradingSection($section);
        $graded = (new Submission())->setStatus(SubmissionStatus::Graded);
        $toGrade = new Submission();
        $test->addSubmission($graded)->addSubmission($toGrade);
        self::assertNotNull($graded->getGradedAt());

        // Same values again (as a form saves them, with \r\n line endings): nothing changes.
        $test->setGradingInstructions("Accepter for comme while.\r\n")->setInstructions(null);
        $section->setTitle('Logique')->setWeight(10.0)->setOptional(false);
        self::assertSame(SubmissionStatus::Graded, $graded->getStatus());

        // The grading instructions change: the graded submission is to review, the one to grade stays to grade.
        $test->setGradingInstructions("Accepter for comme while.\nTableau vide : 1 point.");
        self::assertSame(SubmissionStatus::ToReview, $graded->getStatus());
        self::assertSame(SubmissionStatus::ToGrade, $toGrade->getStatus());
        self::assertNotNull($test->getCorrectionChangedAt());

        // Graded again, then each change of the grading scale sends it back to review.
        foreach ([
            fn () => $section->setWeight(8),
            fn () => $section->setTitle('Logique & algorithme'),
            fn () => $section->setOptional(true),
            fn () => $test->addGradingSection((new GradingSection())->setTitle('Bonus')->setWeight(2)),
            fn () => $test->removeGradingSection($section),
            fn () => $test->setInstructions('Durée : 1 h.'),
        ] as $change) {
            $graded->setStatus(SubmissionStatus::Graded);
            $change();
            self::assertTrue($graded->isToReview());
        }
    }

    public function testGradedAtIsSetWhenTheSubmissionBecomesGraded(): void
    {
        $submission = new Submission();
        self::assertNull($submission->getGradedAt());

        $submission->setStatus(SubmissionStatus::Graded);
        $first = $submission->getGradedAt();
        self::assertNotNull($first);

        // Saving it again as graded (a form does) keeps the date.
        $submission->setStatus(SubmissionStatus::Graded);
        self::assertSame($first, $submission->getGradedAt());
    }

    public function testSubmittedGradeKeepsItsDatesAndGoesToReviewWhenTheCorrectionChanges(): void
    {
        $test = (new Test())->setTitle('Quiz — HTML & CSS')->setGradingInstructions('One point per answer.');
        $submission = (new Submission())->setStatus(SubmissionStatus::Graded);
        $test->addSubmission($submission);
        $gradedAt = $submission->getGradedAt();

        // Graded → submitted: the grading date stays, the sending date is set.
        $submission->setStatus(SubmissionStatus::Submitted);
        self::assertSame($gradedAt, $submission->getGradedAt());
        $submittedAt = $submission->getSubmittedAt();
        self::assertNotNull($submittedAt);
        self::assertTrue($submission->isCorrected());

        // Saved again as submitted: same date.
        $submission->setStatus(SubmissionStatus::Submitted);
        self::assertSame($submittedAt, $submission->getSubmittedAt());

        // The correction changes: to review, and it remembers the grade was already sent.
        $test->setGradingInstructions("One point per answer.\nHalf a point for a right selector.");
        self::assertTrue($submission->isToReview());
        self::assertSame($submittedAt, $submission->getSubmittedAt());

        // Reviewed and sent again straight away: both dates are new.
        $submission->setStatus(SubmissionStatus::Submitted);
        self::assertNotSame($gradedAt, $submission->getGradedAt());
        self::assertNotSame($submittedAt, $submission->getSubmittedAt());
    }

    public function testSubmissionsToSendAreTheGradedOnesByStudentName(): void
    {
        $test = (new Test())->setTitle('Quiz — HTML & CSS');
        $make = function (string $lastName, SubmissionStatus $status) use ($test): Submission {
            $submission = (new Submission())->addStudent((new Student())->setLastName($lastName)->setFirstName('Anna'))->setStatus($status);
            $test->addSubmission($submission);

            return $submission;
        };
        $smith = $make('Smith', SubmissionStatus::Graded);
        $make('Benali', SubmissionStatus::ToGrade);
        $dupre = $make('Dupré', SubmissionStatus::Graded);
        $make('Adams', SubmissionStatus::Submitted);
        $make('Lefèvre', SubmissionStatus::ToReview);

        // Neither to grade, nor already sent, nor to review: only graded, in student order.
        self::assertSame([$dupre, $smith], $test->getSubmissionsToSend());
    }

    public function testFeedbackTextIsItsPartsInReadingOrder(): void
    {
        $submission = (new Submission())
            ->setFeedbackOutro('Bon courage pour la suite !')
            ->setFeedbackGood("La boucle est correcte.\r\nGood naming.")
            ->setFeedbackIntro('Bonjour Élodie,')
            ->setFeedbackMissing('   ');

        self::assertSame("Bonjour Élodie,\n\nLa boucle est correcte.\nGood naming.\n\nBon courage pour la suite !", $submission->getFeedbackText());
        self::assertSame('', (new Submission())->getFeedbackText());
    }

    public function testFeedbackTextHasTheTitlesOfItsParts(): void
    {
        $submission = (new Submission())
            ->setFeedbackIntro('Bonjour Élodie,')
            ->setFeedbackGood('La boucle est correcte.')
            ->setFeedbackBad('   ')
            ->setFeedbackMissing('Pas de tests.')
            ->setFeedbackOutro('Bon courage !');

        $titles = ['good' => 'Points forts', 'bad' => 'À améliorer', 'missing' => 'Ce qui manque', 'extra' => 'Pour aller plus loin'];

        // Empty parts and their titles are left out; parts without a title (intro, outro) stay as they are.
        self::assertSame("Bonjour Élodie,\n\nPoints forts\nLa boucle est correcte.\n\nCe qui manque\nPas de tests.\n\nBon courage !", $submission->getFeedbackText($titles));
    }

    public function testClassLanguageIsTheLanguageOfTheClassFollowingTheTest(): void
    {
        $web = (new Course())->setTitle('Web Development Fundamentals');
        $html = (new Lesson())->setTitle('HTML basics');
        $web->addLesson($html);
        $test = (new Test())->setTitle('Quiz — HTML')->addLesson($html);

        $bachelor = (new SchoolClass())->setName('Bachelor Web — Group A')->setLanguage(Language::EN)->addCourse($web);
        $bts = (new SchoolClass())->setName('BTS SIO 1re année')->setLanguage(Language::FR);
        $student = (new Student())->setLastName('Dupré')->setFirstName('Élodie')->addSchoolClass($bachelor)->addSchoolClass($bts);
        $submission = (new Submission())->addStudent($student);
        $test->addSubmission($submission);

        // The student is in two classes, but only the English one follows the test's course.
        self::assertSame(Language::EN, $submission->getClassLanguage());

        // Without a class following the test, all the student's classes count: they disagree, so none.
        $test->removeLesson($html);
        self::assertNull($submission->getClassLanguage());

        $student->removeSchoolClass($bachelor);
        self::assertSame(Language::FR, $submission->getClassLanguage());

        self::assertNull((new Submission())->getClassLanguage());
    }

    public function testSubmissionsToSendAreSortedByClassThenStudentName(): void
    {
        $test = (new Test())->setTitle('Quiz — HTML & CSS');
        $bts = (new SchoolClass())->setName('BTS SIO 1re année')->setLanguage(Language::FR);
        $bachelor = (new SchoolClass())->setName('Bachelor Web — Group A')->setLanguage(Language::EN);
        $make = function (string $lastName, ?SchoolClass $class) use ($test): Submission {
            $student = (new Student())->setLastName($lastName)->setFirstName('Anna');
            if ($class) {
                $student->addSchoolClass($class);
            }
            $submission = (new Submission())->addStudent($student)->setStatus(SubmissionStatus::Graded);
            $test->addSubmission($submission);

            return $submission;
        };
        $adams = $make('Adams', null);
        $smith = $make('Smith', $bts);
        $benali = $make('Benali', $bts);
        $dupre = $make('Dupré', $bachelor);

        // Class by class, then by name; students without a class last.
        self::assertSame([$dupre, $benali, $smith, $adams], $test->getSubmissionsToSend());
        self::assertSame('BTS SIO 1re année', $smith->getSchoolClassNames());
    }
}
