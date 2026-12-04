<?php

declare(strict_types=1);

namespace MagoPHPUnit\Analyzer\Mock;

use Mago\Sdk\Analyzer\Codebase;
use Mago\Sdk\Analyzer\Metadata\ClassLikeKind;
use Mago\Sdk\Analyzer\Metadata\ClassLikeMetadata;
use Mago\Sdk\Analyzer\Metadata\MemberIdentifier;
use Mago\Sdk\Analyzer\Metadata\MetadataFlags;
use Mago\Sdk\Analyzer\Type;
use Mago\Sdk\Analyzer\Type\AtomicType;
use Mago\Sdk\Analyzer\Type\KeyedArrayType;
use Mago\Sdk\Analyzer\Type\ListType;
use MagoPHPUnit\Internal\Type\Types;

use function array_key_exists;
use function array_values;
use function count;
use function ltrim;
use function strtolower;

/**
 * Reads the interface list given to `createMockForIntersectionOfInterfaces()` and
 * `createStubForIntersectionOfInterfaces()`, and finds what's wrong with a list rejected by PHPUnit.
 *
 * @internal
 *
 * @mago-expect lint:cyclomatic-complexity
 * @mago-expect lint:kan-defect
 */
final class InterfaceList
{
    /**
     * The class names of a list written out in full, each with whether it's a `::class` constant, or null.
     *
     * Null stands for a list with an element that isn't a class name string, or with an optional entry,
     * or with fewer than two known names and more items of an unknown number.
     *
     * @return list<array{string, bool}>|null
     */
    public static function names(?Type $type): ?array
    {
        if ($type === null || count($type->atomicTypes) !== 1) {
            return null;
        }

        $elements = self::elements($type->atomicTypes[0]);
        if ($elements === null) {
            return null;
        }

        $names = [];
        foreach ($elements as $element) {
            $name = ltrim(Types::literalName($element), characters: '\\');
            if ($name === '') {
                return null;
            }

            $names[] = [$name, $element->getLiteralClassString() !== null];
        }

        // More names can follow the known ones, as in `[A::class, ...$more]`. One known name
        // isn't a short list then.
        $atomic = $type->atomicTypes[0];
        if (count($names) < 2 && $atomic instanceof ListType && !Types::never($atomic->elementType)) {
            return null;
        }

        return $names;
    }

    /**
     * The message and help for a list rejected by PHPUnit, false for a problem reported by Mago, or null.
     *
     * PHPUnit checks the number of names first, then that each one is an interface, then that no
     * method is declared twice. A method inherited from a shared parent interface counts twice.
     * Mago reports a `::class` constant of an unknown class. False is returned for that name.
     *
     * @param list<array{string, bool}> $entries
     *
     * @return array{string, string}|false|null
     */
    public static function problem(Codebase $codebase, array $entries): array|false|null
    {
        $names = [];
        foreach ($entries as [$name]) {
            $names[] = $name;
        }

        if (count($names) < 2) {
            return [
                'PHPUnit needs at least two interfaces here, and throws for fewer.',
                'Use `createMock()` or `createStub()` for one interface.',
            ];
        }

        $interfaces = [];
        foreach ($codebase->getMultipleClassLikes($names) as $position => $interface) {
            if ($interface === null) {
                return (
                    $entries[$position][1]
                        ? false
                        : [
                            "`{$names[$position]}` isn't a known interface. PHPUnit throws for it.",
                            'List only existing interfaces.',
                        ]
                );
            }

            if ($interface->kind !== ClassLikeKind::Interface) {
                return [
                    "`{$interface->originalName}` isn't an interface. PHPUnit throws for it.",
                    'List only interfaces. Use `createMock()` or `createStub()` for a class.',
                ];
            }

            $interfaces[] = $interface;
        }

        $seen = [];
        foreach ($interfaces as $interface) {
            $key = strtolower($interface->name);
            if (array_key_exists($key, $seen)) {
                return [
                    "`{$interface->originalName}` is listed twice, so PHPUnit can't build the double.",
                    'List each interface once.',
                ];
            }

            $seen[$key] = true;
        }

        return self::sharedMethod($codebase, $interfaces);
    }

    /**
     * The message and help for a method declared by two of the interfaces, or null.
     *
     * @param list<ClassLikeMetadata> $interfaces
     *
     * @return array{string, string}|null
     */
    private static function sharedMethod(Codebase $codebase, array $interfaces): ?array
    {
        $owners = [];
        foreach ($interfaces as $interface) {
            foreach (self::methods($codebase, $interface) as $method) {
                $owner = $owners[$method] ?? null;
                if ($owner !== null) {
                    return [
                        "`{$owner}` and `{$interface->originalName}` both have the method `{$method}()`. "
                            . 'PHPUnit throws "Interfaces must not declare the same method".',
                        'Double each interface on its own, or use an interface that extends both.',
                    ];
                }

                $owners[$method] = $interface->originalName;
            }
        }

        return null;
    }

    /**
     * The names of the methods declared in code by an interface or its parent interfaces, each once.
     *
     * PHPUnit reads the methods with reflection and compares their names as written. A method
     * of an `@method` tag isn't found by reflection, so it's left out.
     *
     * @return list<string>
     */
    private static function methods(Codebase $codebase, ClassLikeMetadata $interface): array
    {
        $lookups = [];
        foreach ([$interface, ...$codebase->getMultipleClassLikes($interface->parentInterfaces)] as $owner) {
            if ($owner === null) {
                continue;
            }

            foreach ($owner->methods as $method) {
                $lookups[] = new MemberIdentifier($owner->name, $method);
            }
        }

        $names = [];
        foreach ($lookups === [] ? [] : $codebase->getMultipleMethods($lookups) as $method) {
            if ($method === null || $method->flags->contains(MetadataFlags::MAGIC_METHOD)) {
                continue;
            }

            // A method declared again in another case replaces the parent's one. The interface
            // comes first here, so its spelling is kept.
            $names[strtolower($method->originalName)] ??= $method->originalName;
        }

        return array_values($names);
    }

    /**
     * The element types of a list or array written out in full, or null when an entry is optional.
     *
     * @return list<Type>|null
     */
    private static function elements(AtomicType $atomic): ?array
    {
        $entries = match (true) {
            $atomic instanceof ListType => $atomic->knownElements,
            // A shape without known items and without a key type is `array{}`.
            $atomic instanceof KeyedArrayType && $atomic->keyType === null => $atomic->knownItems ?? [],
            default => null,
        };
        if ($entries === null) {
            return null;
        }

        $elements = [];
        foreach ($entries as $entry) {
            if ($entry->optional) {
                return null;
            }

            $elements[] = $entry->type;
        }

        return $elements;
    }
}
