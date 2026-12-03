<?php

declare(strict_types=1);

namespace MagoPHPUnit\Analyzer\Mock;

use Generator;
use Mago\Sdk\Analyzer\Codebase;
use Mago\Sdk\Analyzer\Metadata\MemberIdentifier;
use Mago\Sdk\Analyzer\Metadata\PropertyMetadata;
use Mago\Sdk\Analyzer\Type\Visibility;

use function array_values;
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
     * The property declared for each class, for the exact name first, then for each other name that matches without case.
     *
     * PHPUnit lowercases the configured name and the names of the generated hooks. So with two
     * properties whose names differ only in case, a hook name can be meant for either of them.
     * The other names are only looked up when the caller asks for them.
     *
     * @param non-empty-list<string> $classes
     *
     * @return Generator<int, list<PropertyMetadata|null>>
     */
    public static function declaring(Codebase $codebase, array $classes, string $property): Generator
    {
        yield $codebase->getMultipleDeclaringProperties(self::identifiers($classes, $property));

        foreach (self::otherNames($codebase, $classes, $property) as $name) {
            yield $codebase->getMultipleDeclaringProperties(self::identifiers($classes, $name));
        }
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
     * The declared property names that match the name without case, other than the name itself.
     *
     * @param non-empty-list<string> $classes
     *
     * @return list<string>
     */
    private static function otherNames(Codebase $codebase, array $classes, string $property): array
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
        $found = [];
        foreach ($codebase->getMultipleClassLikes($names) as $class) {
            foreach ($class === null ? [] : $class->properties as $name) {
                if ($name === $property || strtolower($name) !== $lowercase) {
                    continue;
                }

                $found[$name] = $name;
            }
        }

        return array_values($found);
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
