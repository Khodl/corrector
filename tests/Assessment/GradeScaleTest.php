<?php

namespace App\Tests\Assessment;

use App\Assessment\GradeScale;
use App\Entity\Assessment\GradingSection;
use App\Entity\Assessment\Submission;
use App\Entity\Assessment\Test;
use App\Entity\School\Student;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class GradeScaleTest extends TestCase
{
    /**
     * @return iterable<string, array{float, float, float}>
     */
    public static function grades(): iterable
    {
        yield 'no points: minimum' => [0, 20, 1.0];
        yield 'all the points: maximum' => [20, 20, 6.0];
        yield 'half the points' => [10, 20, 3.5];
        yield '15/20 → 15/20×5+1' => [15, 20, 4.75];
        yield 'half points, decimal total' => [8.5, 10.5, 8.5 / 10.5 * 5 + 1];
        yield '13/20 → 4.25' => [13, 20, 4.25];
    }

    #[DataProvider('grades')]
    public function testGradeIsPointsOverTotalTimesFivePlusOne(float $points, float $total, float $expected): void
    {
        self::assertEqualsWithDelta($expected, (new GradeScale(1, 6))->grade($points, $total), 1e-9);
    }

    /**
     * @return iterable<string, array{float, float, float}>
     */
    public static function quarterGrades(): iterable
    {
        yield '15/20 = 4.75 stays' => [15, 20, 4.75];
        yield '8.5/10.5 = 5.048 → 5' => [8.5, 10.5, 5.0];
        yield '14/20 = 4.5 stays' => [14, 20, 4.5];
        yield '10.5/20 = 3.625 → 3.75 (half up)' => [10.5, 20, 3.75];
        yield '7/12 = 3.917 → 4' => [7, 12, 4.0];
        yield '1/30 = 1.167 → 1.25' => [1, 30, 1.25];
        yield '0.1/30 = 1.017 → 1' => [0.1, 30, 1.0];
        yield '29.9/30 = 5.983 → 6' => [29.9, 30, 6.0];
    }

    #[DataProvider('quarterGrades')]
    public function testGradeIsRoundedToTheNearestQuarter(float $points, float $total, float $expected): void
    {
        self::assertSame($expected, (new GradeScale(1, 6, 0.25))->grade($points, $total));
    }

    public function testRoundingMustFitTheScale(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new GradeScale(1, 6, -0.25);
    }

    public function testOtherScaleFromEnv(): void
    {
        $scale = new GradeScale(0, 20);

        self::assertSame(15.0, $scale->grade(3, 4));
        self::assertSame(['min' => 0.0, 'max' => 20.0, 'rounding' => 0.0], $scale->toArray());
    }

    public function testScaleMustGoUp(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new GradeScale(6, 1);
    }

    /**
     * @return iterable<string, array{float, float}>
     */
    public static function impossiblePoints(): iterable
    {
        yield 'no total' => [0, 0];
        yield 'negative points' => [-1, 20];
    }

    #[DataProvider('impossiblePoints')]
    public function testImpossiblePointsAreRefused(float $points, float $total): void
    {
        $this->expectException(\InvalidArgumentException::class);

        (new GradeScale(1, 6))->grade($points, $total);
    }

    public function testSubmissionIsGradedOnceEverySectionIsScored(): void
    {
        $syntax = (new GradingSection())->setTitle('Syntaxe')->setWeight(6);
        $logic = (new GradingSection())->setTitle('Logique')->setWeight(14);
        $test = (new Test())->setTitle('Contrôle — boucles')->addGradingSection($syntax)->addGradingSection($logic);
        $submission = (new Submission())->addStudent((new Student())->setLastName('Dupré')->setFirstName('Élodie'));
        $test->addSubmission($submission);
        $scale = new GradeScale(1, 6);

        self::assertNull($scale->gradeOf($submission), 'Nothing scored.');

        $submission->setPoints($syntax, 6);
        self::assertNull($scale->gradeOf($submission), 'Logique is not scored yet: no grade on partial points.');

        $submission->setPoints($logic, 9);
        self::assertSame(15 / 20 * 5 + 1, $scale->gradeOf($submission));
        self::assertSame(4.75, (new GradeScale(1, 6, 0.25))->gradeOf($submission));

        $submission->setPoints($logic, 8.5);
        self::assertSame(4.625, $scale->gradeOf($submission), 'Without rounding.');
        self::assertSame(4.75, (new GradeScale(1, 6, 0.25))->gradeOf($submission), '4.625 rounds half up.');

        $submission->setPoints($logic, 0)->setPoints($syntax, 0);
        self::assertSame(1.0, $scale->gradeOf($submission), 'Zero everywhere is the minimum grade, not "no grade".');
    }

    public function testExtraPointsMakeUpForLostPointsButNeverPassTheMaximum(): void
    {
        $scale = new GradeScale(1, 6, 0.25);

        self::assertSame(5.0, $scale->grade(16, 20), '14/20 + 2 extra points.');
        self::assertSame(6.0, $scale->grade(21, 20), 'Above the total: capped at 6.');
        self::assertSame(6.0, $scale->grade(22, 20));
    }

    public function testOptionalSectionsGiveExtraPointsAndMayStayEmpty(): void
    {
        $syntax = (new GradingSection())->setTitle('Syntaxe')->setWeight(6);
        $logic = (new GradingSection())->setTitle('Logique')->setWeight(14);
        $bonus = (new GradingSection())->setTitle('Bonus — clés non numériques')->setWeight(2)->setOptional(true);
        $test = (new Test())->setTitle('Contrôle — boucles')->addGradingSection($syntax)->addGradingSection($logic)->addGradingSection($bonus);
        $submission = (new Submission())->addStudent((new Student())->setLastName('Smith')->setFirstName('Anna'));
        $test->addSubmission($submission);
        $scale = new GradeScale(1, 6, 0.25);

        self::assertSame(20.0, $test->getTotalWeight(), 'The optional section is not in the total.');
        self::assertSame(2.0, $test->getBonusWeight());

        $submission->setPoints($syntax, 5)->setPoints($logic, 9);
        self::assertTrue($submission->isFullyScored(), 'The optional section may stay unscored.');
        self::assertSame(4.5, $scale->gradeOf($submission), '14/20 → 4.5.');

        $submission->setPoints($bonus, 2);
        self::assertSame(16.0, $submission->getTotalPoints());
        self::assertSame(5.0, $scale->gradeOf($submission), '(14 + 2)/20 → 5.');

        $submission->setPoints($syntax, 6)->setPoints($logic, 14);
        self::assertSame(6.0, $scale->gradeOf($submission), '22/20 is capped at 6.');
    }

    public function testNoGradeWhenOnlyOptionalSections(): void
    {
        $bonus = (new GradingSection())->setTitle('Bonus')->setWeight(2)->setOptional(true);
        $test = (new Test())->setTitle('Défi facultatif')->addGradingSection($bonus);
        $submission = (new Submission())->setPoints($bonus, 2);
        $test->addSubmission($submission);

        self::assertSame(0.0, $test->getTotalWeight());
        self::assertFalse($submission->isFullyScored());
        self::assertNull((new GradeScale(1, 6))->gradeOf($submission), 'Nothing to divide by: no grade.');
    }

    public function testNoGradeWithoutGradingScale(): void
    {
        $submission = new Submission();
        (new Test())->setTitle('Test surprise')->addSubmission($submission);

        self::assertNull((new GradeScale(1, 6))->gradeOf($submission));
    }
}
