<?php

declare(strict_types=1);

namespace MagoPHPUnit\Analyzer\Mock;

use Mago\Sdk\Analyzer\Codebase;
use Mago\Sdk\Analyzer\Metadata\MemberIdentifier;
use Mago\Sdk\Analyzer\Metadata\PropertyMetadata;
use Mago\Sdk\Analyzer\Type\Visibility;

use function array_filter;
use function strtolower;

/**
 * Finds the properties of the classes of a double. Names match without case, as in PHPUnit.
 *
 * @internal
 * @mago-expect lint:kan-defect
 */
final class DoubledProperties
{
    private function __construct() {}

    /**
     * The property declared for each class, found without case when no class has the exact name.
     *
     * PHPUnit lowercases the configured name and the names of the generated hooks.
     *
     * @param non-empty-list<string> $classes
     *
     * @return list<PropertyMetadata|null>
     */
    public static function declaring(Codebase $codebase, array $classes, string $property): array
    {
        $found = $codebase->getMultipleDeclaringProperties(self::identifiers($classes, $property));
        if (array_filter($found) !== []) {
            return $found;
        }

        $declared = self::declaredName($codebase, $classes, $property);

        return $declared === null
            ? $found
            : $codebase->getMultipleDeclaringProperties(self::identifiers($classes, $declared));
    }

    /**
     * The property in each parent class and interface, without the private ones.
     *
     * PHP keeps the parent's concrete hooks and backing value when a child declares the property again.
     *
     * @return list<PropertyMetadata>
     */
    public static function inParents(Codebase $codebase, string $class, string $property): array
    {
        $metadata = $codebase->getClassLike($class);
        $parents = $metadata === null ? [] : [...$metadata->parentClasses, ...$metadata->parentInterfaces];
        if ($parents === []) {
            return [];
        }

        $found = [];
        foreach ($codebase->getMultipleDeclaringProperties(self::identifiers($parents, $property)) as $parent) {
            if ($parent === null || $parent->readVisibility === Visibility::Private) {
                continue;
            }

            $found[] = $parent;
        }

        return $found;
    }

    /**
     * The declared name of a property that matches the name without case, or null.
     *
     * @param non-empty-list<string> $classes
     */
    private static function declaredName(Codebase $codebase, array $classes, string $property): ?string
    {
        $names = [];
        foreach ($codebase->getMultipleClassLikes($classes) as $class) {
            if ($class === null) {
                continue;
            }

            $names = [
                ...$names,
                $class->name,
                ...$class->parentClasses,
                ...$class->usedTraits,
                ...$class->parentInterfaces,
            ];
        }

        $lowercase = strtolower($property);
        foreach ($codebase->getMultipleClassLikes($names) as $class) {
            foreach ($class === null ? [] : $class->properties as $name) {
                if (strtolower($name) === $lowercase) {
                    return $name;
                }
            }
        }

        return null;
    }

    /**
     * One property identifier per class.
     *
     * @param list<string> $classes
     *
     * @return list<MemberIdentifier>
     */
    private static function identifiers(array $classes, string $property): array
    {
        $identifiers = [];
        foreach ($classes as $class) {
            $identifiers[] = new MemberIdentifier($class, $property);
        }

        return $identifiers;
    }
}
