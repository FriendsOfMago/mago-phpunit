<?php

declare(strict_types=1);

namespace MagoPHPUnit\Analyzer\Support;

use Mago\Sdk\Analyzer\Metadata\ClassLikeKind;
use Mago\Sdk\Analyzer\Metadata\ClassLikeMetadata;

use function array_map;
use function in_array;
use function strtolower;

/**
 * Checks whether a double of `Traversable` types gets `Iterator` methods
 * synthesized by PHPUnit or Prophecy.
 *
 * @internal
 */
final class TraversableDouble
{
    /**
     * The `Iterator` methods added when doubling a `Traversable` interface
     * without `IteratorAggregate`.
     */
    private const ITERATOR_METHODS = ['current', 'key', 'next', 'rewind', 'valid'];

    private function __construct() {}

    /**
     * Whether the name is one of the `Iterator` methods synthesized for a
     * `Traversable` double.
     */
    public static function isIteratorMethod(string $method): bool
    {
        return in_array(strtolower($method), self::ITERATOR_METHODS, strict: true);
    }

    /**
     * Whether a double of all the given classes together is `Traversable`
     * without implementing `IteratorAggregate`, so PHPUnit or Prophecy adds
     * the `Iterator` methods.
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
