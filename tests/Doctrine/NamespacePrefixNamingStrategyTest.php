<?php

namespace App\Tests\Doctrine;

use App\Doctrine\NamespacePrefixNamingStrategy;
use App\Entity\Course\Course;
use App\Entity\Course\Lesson;
use App\Entity\School\SchoolClass;
use App\Entity\School\Student;
use PHPUnit\Framework\TestCase;

class NamespacePrefixNamingStrategyTest extends TestCase
{
    public function testTablesArePrefixedWithEntitySubNamespace(): void
    {
        $strategy = new NamespacePrefixNamingStrategy();

        self::assertSame('course_course', $strategy->classToTableName(Course::class));
        self::assertSame('course_lesson', $strategy->classToTableName(Lesson::class));
        self::assertSame('school_school_class', $strategy->classToTableName(SchoolClass::class));
        self::assertSame('school_student_school_class', $strategy->joinTableName(Student::class, SchoolClass::class, 'schoolClasses'));
    }

    public function testClassesOutsideASubNamespaceAreNotPrefixed(): void
    {
        $strategy = new NamespacePrefixNamingStrategy();

        self::assertSame('foo_bar', $strategy->classToTableName('App\\Entity\\FooBar'));
        self::assertSame('school_class_id', $strategy->joinColumnName('schoolClass', SchoolClass::class));
    }
}
