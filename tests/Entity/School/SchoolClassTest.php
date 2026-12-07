<?php

namespace App\Tests\Entity\School;

use App\Entity\Course\Course;
use App\Entity\School\SchoolClass;
use App\Entity\School\Student;
use App\Enum\School\Language;
use PHPUnit\Framework\TestCase;

class SchoolClassTest extends TestCase
{
    public function testAddingStudentToClassUpdatesOwningSide(): void
    {
        $class = (new SchoolClass())->setName('Terminale B')->setLanguage(Language::FR);
        $student = (new Student())->setLastName('Dupré')->setFirstName('Élodie');

        $class->addStudent($student);
        $class->addStudent($student);

        self::assertCount(1, $class->getStudents());
        self::assertTrue($student->getSchoolClasses()->contains($class));

        $class->removeStudent($student);

        self::assertCount(0, $class->getStudents());
        self::assertFalse($student->getSchoolClasses()->contains($class));
    }

    public function testClassFollowsZeroOneOrSeveralCourses(): void
    {
        $class = (new SchoolClass())->setName('Bachelor Web — Group A')->setLanguage(Language::EN);
        self::assertCount(0, $class->getCourses());

        $php = (new Course())->setTitle('PHP avancé');
        $english = (new Course())->setTitle('Technical English');

        $class->addCourse($php)->addCourse($english)->addCourse($php);

        self::assertCount(2, $class->getCourses());
        self::assertTrue($php->getSchoolClasses()->contains($class));

        $english->removeSchoolClass($class);

        self::assertCount(1, $class->getCourses());
        self::assertFalse($class->getCourses()->contains($english));
        self::assertCount(0, $english->getSchoolClasses());
    }

    public function testStudentCanBelongToSeveralClasses(): void
    {
        $student = (new Student())->setLastName('Smith')->setFirstName('Anna');
        $fr = (new SchoolClass())->setName('Groupe A')->setLanguage(Language::FR);
        $en = (new SchoolClass())->setName('Group B')->setLanguage(Language::EN);

        $student->addSchoolClass($fr)->addSchoolClass($en);

        self::assertCount(2, $student->getSchoolClasses());
        self::assertSame('Anna Smith', $student->getFullName());
    }
}
