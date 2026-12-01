<?php

declare(strict_types=1);

namespace MagoPHPUnit\Analyzer\Mock;

use Mago\Sdk\Analyzer\Codebase;
use Mago\Sdk\Analyzer\Invocation;
use Mago\Sdk\Analyzer\MethodReturnTypeProvider;
use Mago\Sdk\Analyzer\MethodTarget;
use Mago\Sdk\Analyzer\ReturnTypeProviderContext;
use Mago\Sdk\Analyzer\Type;
use Mago\Sdk\Analyzer\Type\NamedObjectType;
use Mago\Sdk\Analyzer\Type\SimpleAtomicType;
use Mago\Sdk\Analyzer\Type\SimpleAtomicTypeKind;
use MagoPHPUnit\Internal\Type\Types;

use function count;
use function strtolower;

/**
 * Types the builder returned by `expects()` and `method()` with the double and the configured method.
 *
 * The builder is typed `InvocationMocker<D>` after `expects()`, and
 * `InvocationMocker<D, 'name'>` or `InvocationStubber<D, 'name'>` after
 * `method('name')`. Most builder methods return `$this`, so the parameters
 * stay on the type along a chain and in a variable. The `will*()` methods
 * of the `Builder\` classes of PHPUnit 10, 11 and 12.0 return `self`, so
 * they're typed here too. MockerNarrowing narrows a builder variable after
 * a `method()` call on it.
 *
 * @internal
 *
 * @mago-expect lint:cyclomatic-complexity
 */
final class MockerTypeProvider implements MethodReturnTypeProvider
{
    /**
     * The builder methods that return the builder as `self` on PHPUnit 10, 11 and 12.0.
     */
    private const RETURNS_SELF = [
        'willReturn',
        'willReturnReference',
        'willReturnMap',
        'willReturnArgument',
        'willReturnCallback',
        'willReturnSelf',
        'willReturnOnConsecutiveCalls',
        'willThrowException',
    ];

    /**
     * The builder classes of PHPUnit 10, 11 and 12.0, whose `will*()` methods return `self`.
     */
    private const SELF_BUILDERS = [
        'PHPUnit\Framework\MockObject\Builder\InvocationStubber',
        'PHPUnit\Framework\MockObject\Builder\InvocationMocker',
    ];

    private const MOCK_OBJECT = 'PHPUnit\Framework\MockObject\MockObject';

    private const STUB = 'PHPUnit\Framework\MockObject\Stub';

    /**
     * Targets `MockObject::expects()`, `method()` on doubles and builders, and the `will*()` methods that return `self`.
     *
     * The `will*()` methods of the other builders return `$this`. Mago keeps
     * the builder type for them without a request.
     */
    public function getTargets(): array
    {
        $targets = [
            MethodTarget::exact(self::MOCK_OBJECT, 'expects'),
            MethodTarget::exact(self::STUB, 'method'),
            MethodTarget::exact(self::MOCK_OBJECT, 'method'),
            ...ConfiguredMethod::targets('method'),
        ];
        foreach (self::RETURNS_SELF as $method) {
            foreach (self::SELF_BUILDERS as $class) {
                $targets[] = MethodTarget::exact($class, $method);
            }
        }

        return $targets;
    }

    /**
     * Returns the builder type with the double and the method name.
     */
    public function getReturnType(ReturnTypeProviderContext $context): ?Type
    {
        return self::builder($context->invocation, $context->codebase);
    }

    /**
     * The double and the method name from a builder type, or null.
     *
     * The name is a literal string, a plain string when it isn't known, or
     * null when `method()` isn't called yet. For a union of builders, such
     * as one from two branches, the doubles are returned as a union. The
     * result is null when `method()` is called on some members only. A
     * `null` member is skipped, as in the type of `$double?->expects(...)`.
     *
     * @return array{Type, ?Type}|null
     */
    public static function tagged(?Type $type): ?array
    {
        $doubles = [];
        $methods = [];
        $configured = 0;
        $builders = 0;
        foreach ($type->atomicTypes ?? [] as $atomic) {
            if ($atomic instanceof SimpleAtomicType && $atomic->kind === SimpleAtomicTypeKind::Null) {
                continue;
            }

            $builders++;
            $parameters = $atomic instanceof NamedObjectType && ConfiguredMethod::isBuilder($atomic->name)
                ? $atomic->parameters ?? []
                : [];
            if ($parameters === []) {
                return null;
            }

            $doubles = [...$doubles, ...$parameters[0]->atomicTypes];
            $method = $parameters[1] ?? null;
            $configured += $method === null ? 0 : 1;
            $methods = $method === null ? $methods : [...$methods, ...$method->atomicTypes];
        }

        if ($doubles === [] || $configured !== 0 && $configured !== $builders) {
            return null;
        }

        return [Type::fromAtomics(...$doubles), $methods === [] ? null : Type::fromAtomics(...$methods)];
    }

    /**
     * The builder type returned by the invocation, or null.
     */
    public static function builder(Invocation $invocation, Codebase $codebase): ?Type
    {
        $receiver = $invocation->receiverType;
        $name = strtolower($invocation->name);
        if ($receiver === null) {
            return null;
        }

        if ($name !== 'method' && $name !== 'expects') {
            return self::tagged($receiver) === null ? null : $receiver;
        }

        $argument = $invocation->getArgument(0, 'constraint')?->type;
        $literal = $argument?->getLiteralString();
        $method = $literal === null ? Type::string() : Type::literalString($literal);
        if (ConfiguredMethod::isBuilder($invocation->declaringClass ?? '')) {
            // A `null` member is left out, as in the type of `$double?->expects(...)`.
            $tagged = self::tagged($receiver);
            $builders = Types::names($receiver);

            return $name !== 'method' || $tagged === null || count($builders) !== 1
                ? null
                : Type::namedObject($builders[0], $tagged[0], $method);
        }

        // On PHPUnit 10 and 11, `method()` is a `@method` tag of `MockObject` and of `Stub`, with other return types.
        $declared = $codebase->getDeclaringMethod($invocation->declaringClass ?? self::STUB, $name)?->returnType?->type;
        $class = Types::names($declared)[0] ?? null;
        if ($class === null) {
            return null;
        }

        // A bare `Stub` or `MockObject` gets the same placeholder as the `Foo` half of a legacy `Foo|Stub`
        // union gets from MockUnionProvider. Mago merges the two builders when they're of the same class,
        // and then analyzes the rest of the chain once.
        $double = Doubles::classes($receiver) === [] ? Type::namedObject(self::MOCK_OBJECT) : $receiver;

        return $name === 'expects' ? Type::namedObject($class, $double) : Type::namedObject($class, $double, $method);
    }
}
