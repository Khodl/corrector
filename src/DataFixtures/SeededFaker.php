<?php

namespace App\DataFixtures;

use Faker\Factory;
use Faker\Generator;

/**
 * Faker generators shared by every fixture class: one per locale.
 *
 * realText() builds a large word index (several MB for French) and keeps it per generator,
 * so creating a new generator in each fixture, or for each entity, exhausts the memory limit.
 * The seed is global (mt_srand), so a shared generator gives the same data as a new one.
 */
final class SeededFaker
{
    /** @var array<string, Generator> */
    private static array $generators = [];

    public static function create(string $locale, int $seed): Generator
    {
        $faker = self::$generators[$locale] ??= Factory::create($locale);
        $faker->seed($seed);

        return $faker;
    }
}
