<?php

declare(strict_types=1);

namespace MagoPHPUnit\Analyzer\TestClass\DataSets;

use Mago\Sdk\Analyzer\Metadata\MetadataFlags;
use Mago\Sdk\Analyzer\Metadata\MethodMetadataProjection;
use Mago\Sdk\Analyzer\Type\Visibility;
use MagoPHPUnit\Analyzer\TestClass\TestClass;
use MagoPHPUnit\Internal\PHPUnitFeatures;

use function array_map;
use function in_array;
use function strtolower;

/**
 * Tells which provider methods PHPUnit can call, so their data sets are used.
 *
 * @internal
 *
 * @mago-expect lint:cyclomatic-complexity
 */
final class CallableProviders
{
    private function __construct() {}

    /**
     * Whether PHPUnit can call the provider method and read its data sets.
     *
     * PHPUnit 11 and later stop a test whose provider method isn't public or
     * static, or takes arguments. PHPUnit 10 only deprecates these, and runs
     * the test. A provider named without a class in an abstract class is
     * looked up in the subclass, where it can be made public, so its
     * visibility doesn't matter unless it's private. A private provider
     * can't be made public in the subclass, so PHPUnit 11 and later stop a
     * test of a subclass that doesn't declare its own. This provider isn't
     * reported by the extension.
     * A first-class callable in `#[DataProviderClosure]` is created in the
     * test class. It can name a private method of the test class or a
     * protected method of a parent or a subclass, but the method must be
     * static and can't have a required parameter. These problems are reported by
     * DataProviderCheck, ClosureProviderCheck or Mago.
     *
     * @mago-expect lint:no-boolean-flag-parameter
     */
    public static function canBeCalled(
        TestClass $test,
        MethodMetadataProjection $provider,
        bool $callable,
        bool $late,
    ): bool {
        if ($callable) {
            return (
                $provider->static !== false
                && !self::hasRequiredParameter($provider)
                && self::isVisibleFrom($test, $provider)
            );
        }

        return (
            !PHPUnitFeatures::rejectsInvalidProviders($test->codebase)
            || (
                $late
                && $provider->visibility !== Visibility::Private
                || $provider->visibility === null
                || $provider->visibility === Visibility::Public
            )
            && $provider->static !== false
            && ($provider->parameters ?? []) === []
        );
    }

    /**
     * Whether the method can be named from the test class, by its visibility and the class it's found on.
     *
     * A private method found on the test class is its own or comes from one
     * of its traits, since a parent's private methods aren't inherited. A
     * protected method can be named on the test class, a parent or a
     * subclass. A protected method of another class can still be named when
     * it overrides one of a shared parent, which isn't followed here.
     */
    private static function isVisibleFrom(TestClass $test, MethodMetadataProjection $provider): bool
    {
        $found = strtolower($provider->method->class);
        $own = $found === strtolower($test->class->name);

        return match ($provider->visibility) {
            Visibility::Private => $own,
            Visibility::Protected => $own
                || in_array($found, array_map(strtolower(...), $test->class->parentClasses), strict: true)
                || self::isSubclass($test, $provider->method->class),
            default => true,
        };
    }

    /**
     * Whether the class extends the test class.
     */
    private static function isSubclass(TestClass $test, string $class): bool
    {
        $parents = $test->codebase->getClassLike($class)->parentClasses ?? [];

        return in_array(strtolower($test->class->name), array_map(strtolower(...), $parents), strict: true);
    }

    /**
     * Whether the method has a parameter without a default value that isn't variadic.
     */
    private static function hasRequiredParameter(MethodMetadataProjection $provider): bool
    {
        foreach ($provider->parameters ?? [] as $parameter) {
            if (
                !$parameter->flags->contains(MetadataFlags::HAS_DEFAULT)
                && !$parameter->flags->contains(MetadataFlags::VARIADIC)
            ) {
                return true;
            }
        }

        return false;
    }
}
