<?php

namespace App\Tests\Entity\Assessment;

use App\Entity\Assessment\Submission;
use App\Entity\Assessment\Test;
use App\Entity\School\Student;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Validator\Validation;
use Symfony\Component\Validator\Validator\ValidatorInterface;

class SubmissionTest extends TestCase
{
    private ValidatorInterface $validator;

    protected function setUp(): void
    {
        $this->validator = Validation::createValidatorBuilder()->enableAttributeMapping()->getValidator();
    }

    public function testGroupSubmissionHasSeveralStudents(): void
    {
        $zoe = (new Student())->setLastName('Lefèvre')->setFirstName('Zoé');
        $jack = (new Student())->setLastName('Smith')->setFirstName('Jack');

        $alone = (new Submission())->addStudent($zoe);
        $group = (new Submission())->addStudent($jack)->addStudent($zoe)->addStudent($jack);

        self::assertFalse($alone->isGroup());
        self::assertTrue($group->isGroup());
        self::assertCount(2, $group->getStudents());
        self::assertSame('Lefèvre Zoé, Smith Jack', $group->getStudentNames());

        $group->removeStudent($jack);

        self::assertFalse($group->isGroup());
    }

    public function testSubmissionNeedsAtLeastOneStudent(): void
    {
        $submission = (new Submission())->setTest((new Test())->setTitle('Quiz — CSS'));

        $violations = $this->validator->validate($submission);

        self::assertCount(1, $violations);
        self::assertSame('students', $violations[0]->getPropertyPath());
        self::assertSame('submission.students_required', $violations[0]->getMessageTemplate());
    }

    public function testStudentHandsInAtMostOneSubmissionPerTestAloneOrInGroup(): void
    {
        $zoe = (new Student())->setLastName('Lefèvre')->setFirstName('Zoé');
        $jack = (new Student())->setLastName('Smith')->setFirstName('Jack');
        $amel = (new Student())->setLastName('Benali')->setFirstName('Amel');

        $test = (new Test())->setTitle('Évaluation finale — PHP');
        $pair = (new Submission())->addStudent($zoe)->addStudent($jack);
        $test->addSubmission($pair);

        // Amel alone: fine. The pair itself is valid too (it is not compared with itself).
        $amelAlone = (new Submission())->setTest($test)->addStudent($amel);
        self::assertCount(0, $this->validator->validate($amelAlone));
        self::assertCount(0, $this->validator->validate($pair));

        // A group with Jack, who is already in the pair: refused.
        $other = (new Submission())->setTest($test)->addStudent($amel)->addStudent($jack);
        $violations = $this->validator->validate($other);

        self::assertCount(1, $violations);
        self::assertSame('submission.already_exists', $violations[0]->getMessageTemplate());
        self::assertSame(['{{ students }}' => 'Smith Jack'], $violations[0]->getParameters());

        // The same students for another test: fine.
        $elsewhere = (new Submission())->setTest((new Test())->setTitle('Quiz'))->addStudent($jack);
        self::assertCount(0, $this->validator->validate($elsewhere));
    }

    public function testReviewAndFeedbackAreSeparate(): void
    {
        $submission = new Submission();
        self::assertFalse($submission->hasReview());
        self::assertFalse($submission->hasFeedback());

        // A private review only: no feedback for the student yet.
        $submission->setReviewExtra('Une page de CSS non demandée — not asked for.');
        self::assertTrue($submission->hasReview());
        self::assertFalse($submission->hasFeedback());

        $submission->setFeedbackOutro('Bon travail, continue ainsi !');
        self::assertTrue($submission->hasFeedback());
    }
}
