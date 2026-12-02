<?php

declare(strict_types=1);

namespace MagoPHPUnit\Analyzer\Prophecy;

use Mago\Sdk\Analyzer\Codebase;
use Mago\Sdk\Analyzer\Metadata\FunctionLikeMetadata;
use Mago\Sdk\Analyzer\Type;
use Mago\Sdk\Analyzer\Type\NamedObjectType;
use MagoPHPUnit\Analyzer\Support\TraversableDouble;
use MagoPHPUnit\Internal\Type\Types;

use function array_filter;
use function array_values;
use function strtolower;

/**
 * Finds the method of the prophesized class that a prophecy call sets up.
 *
 * @internal
 */
final class ProphesizedMethod
{
    public const OBJECT_PROPHECY = 'Prophecy\Prophecy\ObjectProphecy';

    public const METHOD_PROPHECY = 'Prophecy\Prophecy\MethodProphecy';

    public const PROPHECY_INTERFACE = 'Prophecy\Prophecy\ProphecyInterface';

    private function __construct() {}

    /**
     * The classes in the type parameters of the receiver's `ObjectProphecy` members.
     *
     * @return list<non-empty-string>
     */
    public static function classes(?Type $receiver): array
    {
        $classes = [];
        foreach ($receiver->atomicTypes ?? [] as $atomic) {
            if (!$atomic instanceof NamedObjectType || $atomic->name !== self::OBJECT_PROPHECY) {
                continue;
            }

            foreach ($atomic->parameters ?? [] as $parameter) {
                $classes = [...$classes, ...Types::names($parameter)];
            }
        }

        return $classes;
    }

    /**
     * The method of one of the classes, or null when none of them has it.
     *
     * @param list<non-empty-string> $classes
     * @param string $name The method name, in any case.
     */
    public static function find(Codebase $codebase, array $classes, string $name): ?FunctionLikeMetadata
    {
        // The double extends the class and implements the interfaces. The
        // class's method is the one called, so it's looked up first, such as
        // after `willExtend()` on a prophecy of an interface.
        $classes = [
            ...array_filter($classes, static fn(string $class): bool => !$codebase->interfaceExists($class)),
            ...array_filter($classes, $codebase->interfaceExists(...)),
        ];
        foreach ($classes as $class) {
            if (strtolower($class) === 'object') {
                continue;
            }

            $method = $codebase->getDeclaringMethod($class, $name);
            if ($method !== null) {
                return $method;
            }
        }

        // A double of an interface that is `Traversable` but neither an
        // `Iterator` nor an `IteratorAggregate` also has the `Iterator`
        // methods. They're added by Prophecy's `TraversablePatch`.
        if (TraversableDouble::isIteratorMethod($name)) {
            $names = array_values(array_filter(
                $classes,
                static fn(string $class): bool => strtolower($class) !== 'object',
            ));
            if ($names !== [] && TraversableDouble::addsIterator($codebase->getMultipleClassLikes($names))) {
                return $codebase->getDeclaringMethod('Iterator', $name);
            }
        }

        return null;
    }
}
