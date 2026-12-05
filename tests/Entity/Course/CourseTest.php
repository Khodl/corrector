<?php

namespace App\Tests\Entity\Course;

use App\Entity\Course\Course;
use App\Entity\Course\Lesson;
use PHPUnit\Framework\TestCase;

class CourseTest extends TestCase
{
    public function testAddLessonSetsCourseAndNextPosition(): void
    {
        $course = (new Course())->setTitle('Littérature anglaise');
        $first = (new Lesson())->setTitle('Introduction');
        $second = (new Lesson())->setTitle('Shakespeare');

        $course->addLesson($first)->addLesson($second)->addLesson($first);

        self::assertCount(2, $course->getLessons());
        self::assertSame($course, $first->getCourse());
        self::assertSame(1, $first->getPosition());
        self::assertSame(2, $second->getPosition());
        self::assertSame(3, $course->getNextLessonPosition());
    }

    public function testExplicitPositionIsKept(): void
    {
        $course = new Course();
        $lesson = (new Lesson())->setTitle('Révisions')->setPosition(10);

        $course->addLesson($lesson);

        self::assertSame(10, $lesson->getPosition());
        self::assertSame(11, $course->getNextLessonPosition());
    }
}
