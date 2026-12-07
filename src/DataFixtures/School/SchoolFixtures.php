<?php

namespace App\DataFixtures\School;

use App\DataFixtures\Course\CourseFixtures;
use App\DataFixtures\SeededFaker;
use App\Entity\Course\Course;
use App\Entity\School\SchoolClass;
use App\Entity\School\Student;
use App\Enum\School\Language;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Common\DataFixtures\DependentFixtureInterface;
use Doctrine\Persistence\ObjectManager;
use Faker\Factory;

/**
 * School classes in both languages and their students (Faker, seeded).
 * Student names follow the class language; some students are in two classes,
 * and the last class has no students. Classes follow zero, one or several courses.
 */
class SchoolFixtures extends Fixture implements DependentFixtureInterface
{
    /** Reference names: "school-class-0", "school-class-1"… in the order of CLASSES. */
    public const CLASS_PREFIX = 'school-class-';

    /** Name, language and number of courses followed (0 = edge case: a class without course). */
    private const CLASSES = [
        ['BTS SIO 1re année', Language::FR, 1],
        ['BTS SIO 2e année', Language::FR, 2],
        ['Licence pro — groupe B', Language::FR, 1],
        ['Bachelor Web — Group A', Language::EN, 3],
        ['Exchange Students 2026', Language::EN, 0],
        ['Option facultative', Language::FR, 1],
    ];

    public static function classReference(int $index): string
    {
        return self::CLASS_PREFIX.$index;
    }

    public function load(ObjectManager $manager): void
    {
        $faker = SeededFaker::create(Factory::DEFAULT_LOCALE, 2000);

        /** @var list<Student> $allStudents */
        $allStudents = [];
        $lastIndex = \count(self::CLASSES) - 1;

        $courseIndexes = range(0, CourseFixtures::courseCount() - 1);

        foreach (self::CLASSES as $index => [$name, $language, $courseCount]) {
            $schoolClass = (new SchoolClass())
                ->setName($name)
                ->setLanguage($language);
            foreach ($faker->randomElements($courseIndexes, min($courseCount, \count($courseIndexes))) as $courseIndex) {
                $schoolClass->addCourse($this->getReference(CourseFixtures::courseReference($courseIndex), Course::class));
            }
            $manager->persist($schoolClass);
            $this->addReference(self::classReference($index), $schoolClass);

            if ($index === $lastIndex) {
                continue; // Edge case: a class without students.
            }

            $localFaker = SeededFaker::create(Language::FR === $language ? 'fr_FR' : 'en_GB', 2100 + $index);

            for ($i = $faker->numberBetween(12, 25); $i > 0; --$i) {
                $student = (new Student())
                    ->setLastName($localFaker->lastName())
                    ->setFirstName($localFaker->firstName());
                $schoolClass->addStudent($student);
                $manager->persist($student);
                $allStudents[] = $student;
            }

            // A few students from earlier classes also attend this one.
            if (\count($allStudents) > 0 && $index > 0) {
                foreach ($faker->randomElements($allStudents, 3) as $student) {
                    $schoolClass->addStudent($student);
                }
            }
        }

        $manager->flush();
    }

    public function getDependencies(): array
    {
        return [CourseFixtures::class];
    }
}
