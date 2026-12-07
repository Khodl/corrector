<?php

namespace App\Tests\Entity\Assessment;

use App\Entity\Assessment\Submission;
use App\Entity\Assessment\Test;
use App\Entity\Course\Course;
use App\Entity\Course\Lesson;
use App\Entity\School\Student;
use App\Enum\Assessment\SubmissionStatus;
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
}
