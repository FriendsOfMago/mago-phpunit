<?php

declare(strict_types=1);

namespace MagoPHPUnit\Analyzer\Support;

use Mago\Sdk\Analyzer\Metadata\ClassLikeKind;
use Mago\Sdk\Analyzer\Metadata\ClassLikeMetadata;

use function array_map;
use function in_array;
use function strtolower;

/**
 * Checks whether PHPUnit and Prophecy add the `Iterator` methods to a double.
 *
 * @internal
 */
final class TraversableDouble
{
    /**
     * The `Iterator` methods, by lowercased name.
     */
    private const ITERATOR_METHODS = ['current', 'key', 'next', 'rewind', 'valid'];

    private function __construct() {}

    /**
     * Whether the name is one of the `Iterator` methods.
     */
    public static function isIteratorMethod(string $method): bool
    {
        return in_array(strtolower($method), self::ITERATOR_METHODS, strict: true);
    }

    /**
     * Whether PHPUnit and Prophecy add the `Iterator` methods to a double of all the classes together.
     *
     * They do when one of the classes is a `Traversable` interface and none of them is an `IteratorAggregate`.
     *
     * @param list<ClassLikeMetadata|null> $classes
     */
    public static function addsIterator(array $classes): bool
    {
        $traversable = false;
        foreach ($classes as $class) {
            if ($class === null) {
                continue;
            }

            $lineage = array_map(strtolower(...), [$class->name, ...$class->parentInterfaces]);
            if (in_array('iteratoraggregate', $lineage, strict: true)) {
                return false;
            }

            if ($class->kind === ClassLikeKind::Interface && in_array('traversable', $lineage, strict: true)) {
                $traversable = true;
            }
        }

        return $traversable;
    }
}
