<?php

namespace App\Doctrine;

use Doctrine\ORM\Mapping\NamingStrategy;
use Doctrine\ORM\Mapping\UnderscoreNamingStrategy;

/**
 * Underscore naming, with table names prefixed by the entity's sub-namespace:
 * App\Entity\Course\Lesson -> course_lesson, App\Entity\School\SchoolClass -> school_school_class.
 * Join tables take the prefix of their owning entity.
 */
final class NamespacePrefixNamingStrategy implements NamingStrategy
{
    private const ENTITY_NAMESPACE = 'App\\Entity\\';

    private readonly UnderscoreNamingStrategy $inner;

    public function __construct()
    {
        $this->inner = new UnderscoreNamingStrategy(CASE_LOWER, true);
    }

    public function classToTableName(string $className): string
    {
        return $this->prefix($className).$this->inner->classToTableName($className);
    }

    public function propertyToColumnName(string $propertyName, string $className): string
    {
        return $this->inner->propertyToColumnName($propertyName, $className);
    }

    public function embeddedFieldToColumnName(string $propertyName, string $embeddedColumnName, string $className, string $embeddedClassName): string
    {
        return $this->inner->embeddedFieldToColumnName($propertyName, $embeddedColumnName, $className, $embeddedClassName);
    }

    public function referenceColumnName(): string
    {
        return $this->inner->referenceColumnName();
    }

    public function joinColumnName(string $propertyName, string $className): string
    {
        return $this->inner->joinColumnName($propertyName, $className);
    }

    public function joinTableName(string $sourceEntity, string $targetEntity, string $propertyName): string
    {
        return $this->classToTableName($sourceEntity).'_'.$this->inner->classToTableName($targetEntity);
    }

    public function joinKeyColumnName(string $entityName, ?string $referencedColumnName): string
    {
        return $this->inner->joinKeyColumnName($entityName, $referencedColumnName);
    }

    private function prefix(string $className): string
    {
        if (!str_starts_with($className, self::ENTITY_NAMESPACE)) {
            return '';
        }

        $relative = substr($className, \strlen(self::ENTITY_NAMESPACE));
        $pos = strrpos($relative, '\\');
        if (false === $pos) {
            return '';
        }

        $namespace = str_replace('\\', '_', substr($relative, 0, $pos));

        return strtolower((string) preg_replace('/(?<=[a-z0-9])([A-Z])/', '_$1', $namespace)).'_';
    }
}
