<?php

declare(strict_types=1);

namespace MagoPHPUnit\Analyzer\Assertion;

use Mago\Sdk\Analyzer\Assertion\Assertion;
use Mago\Sdk\Analyzer\Assertion\IntegerAssertion;
use Mago\Sdk\Analyzer\Assertion\IntegerAssertionKind;
use Mago\Sdk\Analyzer\Assertion\SimpleAssertion;
use Mago\Sdk\Analyzer\Assertion\SimpleAssertionKind;
use Mago\Sdk\Analyzer\Assertion\TypeAssertion;
use Mago\Sdk\Analyzer\Assertion\TypeAssertionKind;
use Mago\Sdk\Analyzer\Invocation;
use Mago\Sdk\Analyzer\Type;
use Mago\Sdk\Analyzer\Type\AtomicType;
use Mago\Sdk\Analyzer\Type\GenericParameterType;
use Mago\Sdk\Analyzer\Type\MixedType;
use Mago\Sdk\Analyzer\Type\ResourceType;
use Mago\Sdk\Analyzer\Type\ScalarType;
use Mago\Sdk\Analyzer\Type\SimpleAtomicType;

/**
 * Narrows the values checked by `assertCount()` and `assertNotCount()`.
 *
 * @internal
 *
 * @mago-expect lint:cyclomatic-complexity
 */
final class CountAssertions
{
    private function __construct() {}

    /**
     * Returns the count assertion for a non-negative literal count, with the parts of the value accepted by PHPUnit.
     *
     * @return list<Assertion>|null
     */
    public static function count(Invocation $invocation, IntegerAssertionKind $kind): ?array
    {
        $expected = $invocation->getArgument(0, 'expectedCount')?->type?->getLiteralInt();
        if ($expected === null || $expected < 0) {
            return null;
        }

        // `EmptyCountable` follows PHP's `count()`, which takes `Countable|array`. It narrows
        // `mixed` to `Countable|array{}`, without the `Traversable` objects counted by
        // PHPUnit. A `mixed` value keeps its type here.
        $haystack = $invocation->getArgument(1, 'haystack')?->type;
        $empty = $expected === 0 && $kind === IntegerAssertionKind::HasExactCount;
        if ($empty && $haystack !== null && self::hasMixed($haystack)) {
            return null;
        }

        // Mago marks a list as non-empty for any `HasExactCount`. For `count($x) === 0`
        // Mago uses `EmptyCountable`, which narrows an array to empty and keeps a
        // `Countable` object.
        $count = $empty
            ? new SimpleAssertion(SimpleAssertionKind::EmptyCountable)
            : new IntegerAssertion($kind, $expected);

        return [$count, ...self::countedParts($haystack)];
    }

    /**
     * The type assertions for the parts of a value accepted by PHPUnit, or none when PHPUnit accepts every part.
     *
     * PHPUnit takes `Countable|iterable` and throws a TypeError for anything else, such as `null`.
     * Mago's count assertions keep some of those parts, such as `false`. Mago reads the type
     * assertions of one list as alternatives, and applies the count assertion too.
     *
     * @return list<Assertion>
     */
    private static function countedParts(?Type $type): array
    {
        $kept = [];
        $dropped = false;
        foreach ($type === null ? [] : $type->atomicTypes as $atomic) {
            if (self::rejected($atomic)) {
                $dropped = true;
                continue;
            }

            // A template that can stand for a rejected part holds that part too. Mago then
            // keeps the part, and reports the type assertion as redundant.
            if ($atomic instanceof GenericParameterType && self::holdsRejected($atomic->constraint)) {
                return [];
            }

            $kept[] = new TypeAssertion(TypeAssertionKind::IsType, Type::fromAtomic($atomic));
        }

        return $dropped ? $kept : [];
    }

    /**
     * Whether the type has a `mixed` part.
     */
    private static function hasMixed(Type $type): bool
    {
        foreach ($type->atomicTypes as $atomic) {
            if ($atomic instanceof MixedType) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether PHPUnit throws a TypeError for every value of the part.
     */
    private static function rejected(AtomicType $atomic): bool
    {
        return $atomic instanceof SimpleAtomicType || $atomic instanceof ScalarType || $atomic instanceof ResourceType;
    }

    /**
     * Whether a template's bound has a `mixed` part or a part rejected by PHPUnit.
     */
    private static function holdsRejected(Type $bound): bool
    {
        foreach ($bound->atomicTypes as $atomic) {
            $holds = $atomic instanceof GenericParameterType
                ? self::holdsRejected($atomic->constraint)
                : $atomic instanceof MixedType || self::rejected($atomic);
            if ($holds) {
                return true;
            }
        }

        return false;
    }
}
