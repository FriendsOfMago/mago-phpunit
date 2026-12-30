<?php

declare(strict_types=1);

namespace MagoPHPUnit\Analyzer\Prophecy;

use Mago\Sdk\Analyzer\Metadata\FunctionLikeMetadata;
use Mago\Sdk\Analyzer\NodeAnalysisContext;
use Mago\Sdk\Analyzer\Type;
use Mago\Sdk\Analyzer\Type\AtomicType;
use Mago\Sdk\Analyzer\Type\NamedObjectType;
use Mago\Sdk\Analyzer\Type\ScalarType;
use Mago\Sdk\Analyzer\TypeComparison;
use Mago\Sdk\Reporting\Level;
use MagoPHPUnit\Internal\Type\Comparisons;
use MagoPHPUnit\Internal\Type\SettledType;

use function array_filter;
use function array_map;
use function array_values;
use function in_array;

/**
 * Compares a value returned by a double with the prophesized method's
 * return type.
 *
 * @internal
 *
 * @mago-expect lint:cyclomatic-complexity
 */
final class ReturnCheck
{
    private function __construct() {}

    /**
     * The types that a returned value is compared with, or null when the
     * return type isn't known or isn't checked.
     *
     * @param string $class The class that declares the method.
     *
     * @return array{Type, Type, ?Type}|null The return type widened with
     *   prophecies, the return type, and the native return type widened with
     *   prophecies and the scalars PHP converts to it.
     */
    public static function types(FunctionLikeMetadata $method, string $class): ?array
    {
        $native = $method->declaredReturnType?->type;
        // A docblock type that depends on a template isn't known in the
        // call, so the native type is used in its place.
        $returned = SettledType::orNative($method->returnType->type ?? $native, $native);
        $accepted = RevealedType::returning($returned, $class);
        if ($returned === null || $accepted === null) {
            return null;
        }

        return [$accepted, $returned, RevealedType::converted($native, $class)];
    }

    /**
     * The level of the issue for the value, or null when the method can return it.
     *
     * The issue is an error when the value fails with a `TypeError`. It's a
     * warning when the value only breaks the docblock type, when PHP converts
     * it to the native type, when some part of it fits, or when it's wider
     * than the return type, such as `object` for a `Foo`. A class that isn't
     * known, or whose parents aren't all known, may fit the return type.
     *
     * @param array{Type, Type, ?Type} $types The return type widened with
     *   prophecies, the return type, and the native return type widened with
     *   prophecies and the scalars PHP converts to it.
     */
    public static function level(NodeAnalysisContext $context, Type $value, array $types): ?Level
    {
        // A `mixed` value and a bare prophecy, such as one documented as
        // `@var ObjectProphecy`, aren't checked, also inside an array. Their
        // real type isn't known.
        if (UncheckedValue::in($value)) {
            return null;
        }

        [$accepted, $returned, $converted] = $types;
        $comparisons = new Comparisons($context->types, $context->codebase);
        $fits = $comparisons->multiple([
            TypeComparison::containedBy($value, $accepted),
            TypeComparison::containedBy($returned, $value),
            ...array_map(static fn(AtomicType $atomic): TypeComparison => TypeComparison::containedBy(
                Type::fromAtomic($atomic),
                $accepted,
            ), $value->atomicTypes),
            ...($converted === null ? [] : [TypeComparison::containedBy($value, $converted)]),
        ]);
        if ($fits[0]) {
            return null;
        }

        $opened = self::opened($comparisons, $value, $accepted);
        if ($opened !== $value) {
            return self::level($context, $opened, $types);
        }

        // Without a native return type, PHP doesn't check the value.
        return $converted === null || in_array(true, $fits, strict: true) ? Level::Warning : Level::Error;
    }

    /**
     * The value with a placeholder for each unknown class that may fit the accepted type, or the same object.
     *
     * An object never fits a type such as `int`, and a class string never
     * fits an object type, whatever the class is.
     */
    private static function opened(Comparisons $comparisons, Type $value, Type $accepted): Type
    {
        $atomics = [];
        foreach ($value->atomicTypes as $atomic) {
            $kept =
                $comparisons->isUnknown($atomic)
                && !$comparisons->canBeIdentical(
                    $atomic instanceof ScalarType ? Type::string() : Type::object(),
                    $accepted,
                );
            $atomics[] = $kept ? $atomic : $comparisons->opened(Type::fromAtomic($atomic))->atomicTypes[0];
        }

        return $atomics === $value->atomicTypes ? $value : Type::fromAtomics(...$atomics)->withFlags($value->flags);
    }

    /**
     * Whether the parameter type and the native return type, with the
     * scalars PHP converts to it, can hold the same value.
     *
     * For example, a `\Countable` parameter and a `\Traversable` return type
     * can both hold an `\ArrayObject`. The prophecies in the converted type
     * are left out. `ObjectProphecy` isn't final, so any interface parameter
     * could hold one, though the double never returns it.
     */
    public static function overlaps(NodeAnalysisContext $context, Type $parameter, ?Type $converted): bool
    {
        $plain = array_values(array_filter(
            $converted->atomicTypes ?? [],
            static fn(AtomicType $atomic): bool => (
                !$atomic instanceof NamedObjectType
                || !in_array(
                    $atomic->name,
                    [ProphesizedMethod::OBJECT_PROPHECY, ProphesizedMethod::PROPHECY_INTERFACE],
                    strict: true,
                )
            ),
        ));

        return (
            $plain !== []
            && (new Comparisons($context->types, $context->codebase))->canBeIdentical(
                $parameter,
                Type::fromAtomics(...$plain),
            )
        );
    }
}
