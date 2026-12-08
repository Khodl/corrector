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
 *
 * Even shared, those indexes (one per locale) take most of the default 128 MB of the PHP CLI: loading fixtures
 * raises the limit, for this process only.
 */
final class SeededFaker
{
    /** @var array<string, Generator> */
    private static array $generators = [];

    private const MEMORY_LIMIT = '512M';

    public static function create(string $locale, int $seed): Generator
    {
        self::raiseMemoryLimit();
        $faker = self::$generators[$locale] ??= Factory::create($locale);
        $faker->seed($seed);

        return $faker;
    }

    private static function raiseMemoryLimit(): void
    {
        $current = ini_get('memory_limit');
        if ('-1' !== $current && ini_parse_quantity((string) $current) < ini_parse_quantity(self::MEMORY_LIMIT)) {
            ini_set('memory_limit', self::MEMORY_LIMIT);
        }
    }
}
