<?php

declare(strict_types=1);

namespace MagoPHPUnit\Analyzer\Assertion;

use Mago\Sdk\Analyzer\Assertion\ArrayKeyAssertion;
use Mago\Sdk\Analyzer\Assertion\ArrayKeyAssertionKind;
use Mago\Sdk\Analyzer\Assertion\Assertion;
use Mago\Sdk\Analyzer\Assertion\IntegerAssertion;
use Mago\Sdk\Analyzer\Assertion\IntegerAssertionKind;
use Mago\Sdk\Analyzer\Assertion\SimpleAssertion;
use Mago\Sdk\Analyzer\Assertion\SimpleAssertionKind;
use Mago\Sdk\Analyzer\Assertion\TypeAssertion;
use Mago\Sdk\Analyzer\Assertion\TypeAssertionKind;
use Mago\Sdk\Analyzer\AssertionProviderContext;
use Mago\Sdk\Analyzer\Codebase;
use Mago\Sdk\Analyzer\FunctionTarget;
use Mago\Sdk\Analyzer\Invocation;
use Mago\Sdk\Analyzer\InvocationAssertions;
use Mago\Sdk\Analyzer\Metadata\ClassLikeKind;
use Mago\Sdk\Analyzer\Metadata\MetadataFlags;
use Mago\Sdk\Analyzer\MethodAssertionProvider;
use Mago\Sdk\Analyzer\MethodTarget;
use Mago\Sdk\Analyzer\Type;
use Mago\Sdk\Analyzer\Type\AnyObjectType;
use Mago\Sdk\Analyzer\Type\ArrayKey;
use Mago\Sdk\Analyzer\Type\ArrayKeyKind;
use Mago\Sdk\Analyzer\Type\GenericParameterType;
use Mago\Sdk\Analyzer\Type\IterableType;
use Mago\Sdk\Analyzer\Type\KeyedArrayType;
use Mago\Sdk\Analyzer\Type\ListType;
use Mago\Sdk\Analyzer\Type\MixedType;
use Mago\Sdk\Analyzer\Type\NamedObjectType;
use Mago\Sdk\Analyzer\Type\ObjectWithPropertyType;
use Mago\Sdk\Analyzer\Type\ResourceType;
use Mago\Sdk\Analyzer\Type\ScalarType;
use Mago\Sdk\Analyzer\Type\ScalarTypeKind;
use Mago\Sdk\Analyzer\Type\SimpleAtomicType;

use function array_key_exists;
use function array_keys;
use function count;
use function in_array;
use function ltrim;
use function strrpos;
use function strtolower;
use function substr;

/**
 * Narrows the values passed to the PHPUnit assertions without a `@phpstan-assert` tag.
 *
 * @internal
 * @mago-expect lint:cyclomatic-complexity
 * @mago-expect lint:kan-defect
 */
final class AssertionProvider implements MethodAssertionProvider
{
    private const ASSERT = 'PHPUnit\Framework\Assert';

    private const FUNCTIONS = 'PHPUnit\Framework\\';

    /**
     * The assertions by lowercase name, with the name and position of the parameter they narrow.
     *
     * The host reports names in lowercase.
     */
    private const METHODS = [
        'assertnotempty' => ['actual', 0],
        'assertempty' => ['actual', 0],
        'assertarrayhaskey' => ['array', 1],
        'assertarraynothaskey' => ['array', 1],
        'assertobjecthasproperty' => ['object', 1],
        'assertcount' => ['haystack', 1],
        'assertnotcount' => ['haystack', 1],
        'assertcontainsonly' => ['haystack', 1],
        'assertnotsame' => ['actual', 1],
        'assertgreaterthan' => ['actual', 1],
        'assertgreaterthanorequal' => ['actual', 1],
        'assertlessthan' => ['actual', 1],
        'assertlessthanorequal' => ['actual', 1],
        'assertcontains' => ['needle', 0],
        'assertnotcontains' => ['needle', 0],
        'assertcontainsonlyinstancesof' => ['haystack', 1],
        'assertislist' => ['array', 0],
        'assertstringcontainsstring' => ['haystack', 1],
        'assertstringcontainsstringignoringcase' => ['haystack', 1],
        'assertstringstartswith' => ['string', 1],
        'assertstringendswith' => ['string', 1],
        'assertjson' => ['actual', 0],
    ];

    /**
     * Targets the static methods of `Assert`, called through `$this->`,
     * `self::` or `Assert::`.
     */
    public function getTargets(): array
    {
        $targets = [];
        foreach (array_keys(self::METHODS) as $method) {
            $targets[] = MethodTarget::exact(self::ASSERT, $method);
        }

        return $targets;
    }

    /**
     * Returns the global assertion functions with the same names, for
     * AssertionFunctionProvider.
     *
     * @return non-empty-list<FunctionTarget>
     */
    public static function functionTargets(): array
    {
        $targets = [];
        foreach (array_keys(self::METHODS) as $method) {
            $targets[] = FunctionTarget::exact(self::FUNCTIONS . $method);
        }

        return $targets;
    }

    /**
     * Returns the narrowing for one assertion call.
     *
     * PHPUnit tags `assertNotNull()`, `assertInstanceOf()` and the
     * `assertIs*()` family with `@phpstan-assert`, and Mago uses those tags.
     * The assertions handled here aren't tagged, because their effect depends
     * on the value of an argument. Without this provider, a value checked by
     * one of them keeps its type, and every later use of it is reported.
     * phpstan-phpunit narrows all of them.
     *
     * A class constant isn't narrowed. Mago turns a class constant narrowed
     * by a provider into `mixed`.
     */
    public function getAssertions(AssertionProviderContext $context): ?InvocationAssertions
    {
        $invocation = $context->invocation;
        $name = strtolower($invocation->name);
        // Function names are fully qualified.
        $separator = strrpos($name, needle: '\\');
        if ($separator !== false) {
            $name = substr($name, offset: $separator + 1);
        }

        if (!array_key_exists($name, self::METHODS)) {
            return null;
        }

        [$parameter, $position] = self::METHODS[$name];
        $expression = $invocation->getArgument($position, $parameter)?->expression;
        if ($expression !== null && ClassConstants::endsWithOne($expression)) {
            return null;
        }

        $assertion = match ($name) {
            'assertnotempty' => new SimpleAssertion(SimpleAssertionKind::Truthy),
            'assertempty' => self::empty($context->codebase, $invocation),
            'assertarrayhaskey' => self::key($invocation, ArrayKeyAssertionKind::HasKey),
            'assertarraynothaskey' => self::key($invocation, ArrayKeyAssertionKind::DoesNotHaveKey),
            'assertobjecthasproperty' => self::property($invocation),
            'assertcount' => self::count($invocation, IntegerAssertionKind::HasExactCount),
            'assertnotcount' => self::count($invocation, IntegerAssertionKind::DoesNotHaveExactCount),
            'assertcontainsonly' => self::containsOnly($invocation),
            'assertnotsame' => ComparisonAssertions::notSame($invocation),
            'assertgreaterthan' => ComparisonAssertions::bound(
                $invocation,
                kind: IntegerAssertionKind::IsGreaterThan,
                name: 'minimum',
            ),
            'assertgreaterthanorequal' => ComparisonAssertions::bound(
                $invocation,
                kind: IntegerAssertionKind::IsGreaterThanOrEqual,
                name: 'minimum',
            ),
            'assertlessthan' => ComparisonAssertions::bound(
                $invocation,
                kind: IntegerAssertionKind::IsLessThan,
                name: 'maximum',
            ),
            'assertlessthanorequal' => ComparisonAssertions::bound(
                $invocation,
                kind: IntegerAssertionKind::IsLessThanOrEqual,
                name: 'maximum',
            ),
            'assertcontains' => ComparisonAssertions::contains($invocation),
            'assertnotcontains' => ComparisonAssertions::notContains($invocation),
            'assertcontainsonlyinstancesof' => UntaggedAssertions::onlyInstancesOf($context->codebase, $invocation),
            'assertislist' => UntaggedAssertions::isList($context->codebase),
            'assertstringcontainsstring',
            'assertstringcontainsstringignoringcase',
                => StringAssertions::nonEmptyHaystack($invocation, ['needle', 'haystack']),
            'assertstringstartswith' => StringAssertions::nonEmptyHaystack($invocation, ['prefix', 'string']),
            'assertstringendswith' => StringAssertions::nonEmptyHaystack($invocation, ['suffix', 'string']),
            'assertjson' => StringAssertions::nonEmpty($invocation->getArgument(0, 'actual')),
        };

        if ($assertion === null || $assertion === []) {
            return null;
        }

        return new InvocationAssertions([
            '$' . $parameter => $assertion instanceof Assertion ? [$assertion] : $assertion,
        ]);
    }

    /**
     * Returns the falsy assertion for `assertEmpty()`, unless the value may be counted.
     */
    private static function empty(Codebase $codebase, Invocation $invocation): ?Assertion
    {
        $actual = $invocation->getArgument(0, 'actual')?->type;

        // PHPUnit counts a Countable. An empty Countable passes `assertEmpty()`. An `EmptyIterator`
        // passes too. PHPUnit passes other objects to PHP's `empty()`. For a `GMP` or
        // `BcMath\Number` of zero, the result is true.
        return self::mayCount($codebase, $actual) ? null : new SimpleAssertion(SimpleAssertionKind::Falsy);
    }

    /**
     * Returns the key assertion for a key written as an integer or string literal.
     */
    private static function key(Invocation $invocation, ArrayKeyAssertionKind $kind): ?Assertion
    {
        $type = $invocation->getArgument(0, 'key')?->type;
        if ($type === null || count($type->atomicTypes) !== 1) {
            return null;
        }

        // Mago drops each `iterable`, `object`, scalar or closure part, and
        // each template bounded by one, from a value with a key assertion.
        // When the value may not be an array, `mixed` or a named object,
        // nothing is left, and the value becomes `never`.
        [$kept, $lost] = self::keyParts($invocation->getArgument(1, 'array')->type ?? Type::mixed());
        if ($lost && !$kept) {
            return null;
        }

        $integer = $type->getLiteralInt();
        if ($integer !== null) {
            return new ArrayKeyAssertion($kind, new ArrayKey(ArrayKeyKind::Integer, $integer));
        }

        $string = $type->getLiteralString();

        return $string === null ? null : new ArrayKeyAssertion($kind, new ArrayKey(ArrayKeyKind::String, $string));
    }

    /**
     * Whether the type has a part kept by a key assertion, and whether it has an `iterable` or `object` part.
     *
     * A template counts as its bound.
     *
     * @return array{bool, bool}
     */
    private static function keyParts(Type $type): array
    {
        $kept = false;
        $lost = false;
        foreach ($type->atomicTypes as $atomic) {
            if ($atomic instanceof GenericParameterType) {
                [$keptBound, $lostBound] = self::keyParts($atomic->constraint);
                $kept = $kept || $keptBound;
                $lost = $lost || $lostBound;
                continue;
            }

            $kept =
                $kept
                || $atomic instanceof ListType
                || $atomic instanceof KeyedArrayType
                || $atomic instanceof MixedType
                || $atomic instanceof NamedObjectType;
            $lost = $lost || $atomic instanceof IterableType || $atomic instanceof AnyObjectType;
        }

        return [$kept, $lost];
    }

    /**
     * Returns the property assertion for a value typed `object` or not typed.
     *
     * Mago treats a class type combined with a property type as impossible,
     * so a value with a class type isn't narrowed.
     */
    private static function property(Invocation $invocation): ?Assertion
    {
        $name = $invocation->getArgument(0, 'propertyName')?->type?->getLiteralString();
        $object = $invocation->getArgument(1, 'object')?->type;
        if ($name === null || $name === '' || $object === null) {
            return null;
        }

        foreach ($object->atomicTypes as $atomic) {
            if (!$atomic instanceof AnyObjectType && !$atomic instanceof MixedType) {
                return null;
            }
        }

        return new TypeAssertion(TypeAssertionKind::IsType, Type::fromAtomic(new ObjectWithPropertyType($name, null)));
    }

    /**
     * Returns the count assertion for a non-negative literal count.
     */
    private static function count(Invocation $invocation, IntegerAssertionKind $kind): ?Assertion
    {
        $expected = $invocation->getArgument(0, 'expectedCount')?->type?->getLiteralInt();
        if ($expected === null || $expected < 0) {
            return null;
        }

        // Mago marks a list as non-empty for any `HasExactCount`. For `count($x) === 0`
        // Mago uses `EmptyCountable`, which narrows an array to empty and keeps a
        // `Countable` object.
        if ($expected === 0 && $kind === IntegerAssertionKind::HasExactCount) {
            return new SimpleAssertion(SimpleAssertionKind::EmptyCountable);
        }

        return new IntegerAssertion($kind, $expected);
    }

    /**
     * Returns `iterable<T>` for `assertContainsOnly()` with a literal type name.
     *
     * PHPUnit 10 to 12 have this method. A name from PHPUnit's list of native
     * types means that type, unless `$isNativeType` is false. Any other name
     * means a class or interface. PHPUnit 12 adds `double`, `real`, `callable`
     * and `resource (closed)` to the list. Earlier versions throw for those
     * names, so treating them as native types is safe there. `iterable`,
     * `callable` and `resource (closed)` aren't narrowed.
     */
    private static function containsOnly(Invocation $invocation): ?Assertion
    {
        $name = $invocation->getArgument(0, 'type')?->type?->getLiteralString();
        if ($name === null || $name === '') {
            return null;
        }

        $native = $invocation->getArgument(2, 'isNativeType')?->type?->getLiteralBool();
        $element = match ($native === false ? '' : $name) {
            'numeric' => Type::fromAtomic(new ScalarType(ScalarTypeKind::Numeric)),
            'scalar' => Type::fromAtomic(new ScalarType(ScalarTypeKind::Scalar)),
            'int', 'integer' => Type::int(),
            'float', 'double', 'real' => Type::float(),
            'string' => Type::string(),
            'bool', 'boolean' => Type::bool(),
            'null' => Type::null(),
            'array' => Type::array(Type::fromAtomic(new ScalarType(ScalarTypeKind::ArrayKey)), Type::mixed()),
            'object' => Type::object(),
            'resource' => Type::fromAtomic(new ResourceType(null)),
            'iterable', 'callable', 'resource (closed)' => null,
            default => $native === true ? null : Type::namedObject(ltrim($name, characters: '\\')),
        };
        if ($element === null) {
            return null;
        }

        return new TypeAssertion(
            TypeAssertionKind::IsType,
            Type::fromAtomic(new IterableType(Type::mixed(), $element, null)),
        );
    }

    /**
     * Whether the value may be counted by PHPUnit or may be an object empty to PHP.
     */
    private static function mayCount(Codebase $codebase, ?Type $type): bool
    {
        // Scalars, null and arrays aren't objects counted by PHPUnit. Only final classes without
        // Countable or an `EmptyIterator` parent are sure not to be counted. A subclass, an
        // implementation, a template or an enum may be counted. A `GMP` or `BcMath\Number` of zero
        // is empty to PHP.
        $classes = [];
        foreach ($type === null ? [] : $type->atomicTypes as $atomic) {
            if ($atomic instanceof NamedObjectType) {
                $classes[] = $atomic->name;
                continue;
            }

            if (
                !$atomic instanceof ScalarType
                && !$atomic instanceof SimpleAtomicType
                && !$atomic instanceof ListType
                && !$atomic instanceof KeyedArrayType
                && !$atomic instanceof ResourceType
            ) {
                return true;
            }
        }

        foreach ($classes === [] ? [] : $codebase->getMultipleClassLikes($classes) as $class) {
            if (
                $class === null
                || $class->kind !== ClassLikeKind::Class_
                || !$class->flags->contains(MetadataFlags::FINAL)
                || in_array('countable', [$class->name, ...$class->parentInterfaces], strict: true)
                || in_array('emptyiterator', $class->parentClasses, strict: true)
                || in_array($class->name, ['gmp', 'bcmath\\number'], strict: true)
            ) {
                return true;
            }
        }

        return false;
    }
}
