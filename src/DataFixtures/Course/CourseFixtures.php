<?php

namespace App\DataFixtures\Course;

use App\Entity\Course\Course;
use App\Entity\Course\Lesson;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Persistence\ObjectManager;
use Faker\Factory;

/**
 * Courses and their lessons, in French and English (Faker, seeded so every load gives the same data).
 */
class CourseFixtures extends Fixture
{
    /** Reference names: "course-0", "course-1"… */
    public const COURSE_PREFIX = 'course-';

    /** Title => Faker locale of the generated text. */
    private const COURSES = [
        'Programmation PHP' => 'fr_FR',
        'Bases de données relationnelles' => 'fr_FR',
        'Algorithmique — brouillon' => 'fr_FR',
        'Web Development Fundamentals' => 'en_US',
        'Object-Oriented Design' => 'en_US',
        'Réseaux & sécurité' => 'fr_FR',
    ];

    public static function courseReference(int $index): string
    {
        return self::COURSE_PREFIX.$index;
    }

    public static function courseCount(): int
    {
        return \count(self::COURSES);
    }

    public function load(ObjectManager $manager): void
    {
        $index = 0;
        foreach (self::COURSES as $title => $locale) {
            $faker = Factory::create($locale);
            $faker->seed(1000 + $index);

            $course = (new Course())
                ->setTitle($title)
                ->setDescription($faker->optional(0.8)->realText(300));

            // The "brouillon" course stays empty: no lessons.
            $lessonCount = str_contains($title, 'brouillon') ? 0 : $faker->numberBetween(3, 10);
            for ($i = 0; $i < $lessonCount; ++$i) {
                $course->addLesson(
                    (new Lesson())
                        ->setTitle(rtrim($faker->realText(60, 1), ' .,;:!?'))
                        ->setContent($faker->optional(0.75)->realText(1200))
                );
            }

            $manager->persist($course);
            $this->addReference(self::courseReference($index), $course);
            ++$index;
        }

        $manager->flush();
    }
}
