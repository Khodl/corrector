<?php

namespace App\Tests\Entity\Assessment;

use App\Entity\Assessment\GradingSection;
use App\Entity\Assessment\Submission;
use App\Entity\Assessment\Test;
use App\Entity\School\Student;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Validator\Validation;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/**
 * Grading scale ("barème") of a test and points of its submissions.
 */
class GradingTest extends TestCase
{
    private ValidatorInterface $validator;
    private Test $test;
    private GradingSection $syntax;
    private GradingSection $logic;

    protected function setUp(): void
    {
        $this->validator = Validation::createValidatorBuilder()->enableAttributeMapping()->getValidator();

        $this->test = (new Test())->setTitle('Contrôle — boucles');
        $this->syntax = (new GradingSection())->setTitle('Syntaxe')->setWeight(6);
        $this->logic = (new GradingSection())->setTitle('Logique')->setWeight(10.5);
        $this->test->addGradingSection($this->syntax)->addGradingSection($this->logic)->addGradingSection($this->syntax);
    }

    public function testSectionsAreNumberedInOrderAndAddUpToTheTotal(): void
    {
        self::assertCount(2, $this->test->getGradingSections());
        self::assertSame([1, 2], [$this->syntax->getPosition(), $this->logic->getPosition()]);
        self::assertSame($this->test, $this->logic->getTest());
        self::assertSame(16.5, $this->test->getTotalWeight());

        $this->test->removeGradingSection($this->syntax);

        self::assertSame(10.5, $this->test->getTotalWeight());
        self::assertSame(0.0, (new Test())->getTotalWeight(), 'A test without grading scale is worth 0.');
    }

    public function testPointsPerSection(): void
    {
        $submission = $this->submission('Dupré', 'Élodie');

        self::assertNull($submission->getTotalPoints(), 'Nothing scored yet.');
        self::assertFalse($submission->isFullyScored());

        $submission->setPoints($this->syntax, 4.5);
        self::assertSame(4.5, $submission->getPoints($this->syntax));
        self::assertNull($submission->getPoints($this->logic));
        self::assertFalse($submission->isFullyScored());

        $submission->setPoints($this->logic, 8)->setPoints($this->syntax, 5);
        self::assertCount(2, $submission->getScores(), 'A section is scored once.');
        self::assertSame(13.0, $submission->getTotalPoints());
        self::assertTrue($submission->isFullyScored());

        $submission->setPoints($this->logic, null);
        self::assertSame(5.0, $submission->getTotalPoints());
        self::assertCount(1, $submission->getScores());
    }

    public function testPointsStayBetweenZeroAndTheWeight(): void
    {
        $submission = $this->submission('Smith', 'Anna')->setPoints($this->syntax, 6)->setPoints($this->logic, 0);
        self::assertCount(0, $this->validator->validate($submission));

        $submission->setPoints($this->syntax, 6.5);
        $violations = $this->validator->validate($submission);
        self::assertCount(1, $violations);
        self::assertSame('section_score.above_weight', $violations[0]->getMessageTemplate());

        $submission->setPoints($this->syntax, -1);
        self::assertGreaterThan(0, \count($this->validator->validate($submission)));
    }

    public function testPointsOnlyForTheSectionsOfTheSubmissionTest(): void
    {
        $otherSection = (new GradingSection())->setTitle('HTML structure')->setWeight(5);
        (new Test())->setTitle('Quiz — HTML')->addGradingSection($otherSection);

        $submission = $this->submission('Benali', 'Amel')->setPoints($otherSection, 2);
        $violations = $this->validator->validate($submission);

        self::assertCount(1, $violations);
        self::assertSame('section_score.other_test', $violations[0]->getMessageTemplate());
    }

    public function testWeightCannotGoBelowPointsAlreadyGiven(): void
    {
        $this->submission('Lefèvre', 'Zoé')->setPoints($this->logic, 9);

        $this->logic->setWeight(9);
        self::assertCount(0, $this->validator->validate($this->test));

        $this->logic->setWeight(8);
        $violations = $this->validator->validate($this->test);
        self::assertCount(1, $violations);
        self::assertSame('grading_section.below_scores', $violations[0]->getMessageTemplate());
        self::assertSame('gradingSections[1].weight', $violations[0]->getPropertyPath());
    }

    public function testSectionNeedsTitleAndPositiveWeight(): void
    {
        $section = (new GradingSection())->setTitle('')->setWeight(0)->setPosition(1)->setTest($this->test);

        self::assertCount(2, $this->validator->validate($section));
    }

    private function submission(string $lastName, string $firstName): Submission
    {
        $submission = (new Submission())->addStudent((new Student())->setLastName($lastName)->setFirstName($firstName));
        $this->test->addSubmission($submission);

        return $submission;
    }
}
