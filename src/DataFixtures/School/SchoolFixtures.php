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
 * and the last class has no students.
 */
class SchoolFixtures extends Fixture implements DependentFixtureInterface
{
    /** Reference names: "school-class-0", "school-class-1"… in the order of CLASSES. */
    public const CLASS_PREFIX = 'school-class-';

    private const CLASSES = [
        ['BTS SIO 1re année', Language::FR],
        ['BTS SIO 2e année', Language::FR],
        ['Licence pro — groupe B', Language::FR],
        ['Bachelor Web — Group A', Language::EN],
        ['Exchange Students 2026', Language::EN],
        ['Option facultative', Language::FR],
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

        foreach (self::CLASSES as $index => [$name, $language]) {
            $schoolClass = (new SchoolClass())
                ->setName($name)
                ->setLanguage($language)
                ->setCourse($this->getReference(
                    CourseFixtures::courseReference($faker->numberBetween(0, CourseFixtures::courseCount() - 1)),
                    Course::class,
                ));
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
