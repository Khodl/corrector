<?php

namespace App\Tests\Entity\School;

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
