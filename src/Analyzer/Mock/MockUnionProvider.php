<?php

declare(strict_types=1);

namespace MagoPHPUnit\Analyzer\Mock;

use Mago\Sdk\Analyzer\CallableSignatureProvider;
use Mago\Sdk\Analyzer\CallableSignatureProviderContext;
use Mago\Sdk\Analyzer\Codebase;
use Mago\Sdk\Analyzer\EffectiveCallableSignature;
use Mago\Sdk\Analyzer\Invocation;
use Mago\Sdk\Analyzer\InvocationKind;
use Mago\Sdk\Analyzer\MethodReturnTypeProvider;
use Mago\Sdk\Analyzer\MethodTarget;
use Mago\Sdk\Analyzer\ReturnTypeProviderContext;
use Mago\Sdk\Analyzer\Type;
use Mago\Sdk\Analyzer\Type\CallableParameter;
use Mago\Sdk\Analyzer\UndeclaredReturnTypeProvider;
use MagoPHPUnit\Internal\Type\Types;

use function count;
use function preg_match;
use function str_starts_with;
use function strtolower;
use function trim;

/**
 * Types `expects()` and `method()` on the mocked half of an `X|MockObject` union.
 *
 * @internal
 *
 * @mago-expect lint:cyclomatic-complexity
 */
final class MockUnionProvider implements
    MethodReturnTypeProvider,
    CallableSignatureProvider,
    UndeclaredReturnTypeProvider
{
    private const EXPECTS = 'expects';

    /**
     * The return type of `expects()` in PHPUnit 10, 11 and 12.0. PHPUnit 12.1
     * and later return other types, so mocker() looks the type up on
     * `MockObject` first.
     */
    private const INVOCATION_MOCKER = 'PHPUnit\Framework\MockObject\Builder\InvocationMocker';

    private const MOCK_OBJECT = 'PHPUnit\Framework\MockObject\MockObject';

    private const METHOD_NAME = '/^([\'"])([A-Za-z_][A-Za-z0-9_]*)\1$/';

    public const PHPUNIT = 'PHPUnit\\';

    /**
     * Targets `expects()` and `method()` on any class.
     */
    public function getTargets(): array
    {
        return [MethodTarget::anyClass(self::EXPECTS), MethodTarget::anyClass('method')];
    }

    /**
     * Gives a mock call one parameter without a type.
     *
     * The argument isn't checked here. On an `X|MockObject` union, Mago checks
     * it against `MockObject::expects()`. On a union with another type that
     * declares `expects()`, such as a Mockery mock, Mago checks it against that
     * method. On a value typed `X` alone, the call is reported by
     * PlainMockCallHook.
     */
    public function getCallableSignature(CallableSignatureProviderContext $context): ?EffectiveCallableSignature
    {
        $invocation = $context->invocation;
        if (!self::isMockCall($invocation, $context->codebase)) {
            return null;
        }

        return new EffectiveCallableSignature([
            new CallableParameter(strtolower($invocation->name) === self::EXPECTS ? '$invocationRule' : '$constraint'),
        ]);
    }

    /**
     * Returns the type of `MockObject::expects()` for a mock call.
     *
     * Older tests document mocks as `@var X|MockObject`, a union from before
     * PHP had intersection types. Mago checks each half of a union on its own.
     * On the `X` half, `expects()` doesn't exist, so the call is `mixed` and
     * the rest of the chain loses its type. phpstan-phpunit treats the union
     * as `X&MockObject`.
     */
    public function getReturnType(ReturnTypeProviderContext $context): ?Type
    {
        $invocation = $context->invocation;
        if (!self::isMockCall($invocation, $context->codebase)) {
            return null;
        }

        // The type gets the same parameters as the `MockObject` or `Stub` half
        // gets from MockerTypeProvider. When the two halves get the same
        // builder class, Mago merges them into one type and analyzes the rest
        // of the chain once. Otherwise a closure given to
        // `willReturnCallback()` is analyzed, and reported, twice.
        $class = Types::names(self::mocker($context->codebase))[0] ?? self::INVOCATION_MOCKER;
        $double = Type::namedObject(self::MOCK_OBJECT);
        if (strtolower($invocation->name) === self::EXPECTS) {
            return Type::namedObject($class, $double);
        }

        $literal = $invocation->getArgument(0)?->type?->getLiteralString();

        return Type::namedObject($class, $double, $literal === null ? Type::string() : Type::literalString($literal));
    }

    /**
     * The return type of `MockObject::expects()` in the installed PHPUnit.
     * `method()` is called on it in an expectation chain.
     */
    public static function mocker(Codebase $codebase): Type
    {
        return (
            $codebase->getMethod(self::MOCK_OBJECT, self::EXPECTS)?->returnType->type ?? Type::namedObject(
                self::INVOCATION_MOCKER,
            )
        );
    }

    /**
     * Whether the call looks like a mock call on a type that isn't PHPUnit's.
     *
     * Mago calls this provider only when the type doesn't declare the method.
     * Only that one type is passed, not the whole union, so the call is
     * checked by its shape. A static call such as `Thing::expects()` isn't a
     * mock call, since a double is an object, and is left to Mago. So is a
     * first-class callable such as `$thing->expects(...)`, or a partial
     * application with `?`. PlainMockCallHook isn't run for those, so Mago
     * reports the missing method. The argument's text is checked, because
     * its type isn't known yet when Mago asks for the signature. `expects()`
     * needs one positional argument that isn't a quoted method name.
     * PHPUnit's `expects()` takes an `InvocationOrder`. A quoted name is the
     * form used by Mockery, and that call is left to Mago. `method()` needs
     * the name of a method of the type. PHPUnit's own types are skipped, so
     * `expects()` on the `Stub` of an `X|Stub` union or on a `MockBuilder`
     * stays reported. Any other call stays a missing method. On a value typed
     * `X` alone, these calls are reported by PlainMockCallHook.
     */
    private static function isMockCall(Invocation $invocation, Codebase $codebase): bool
    {
        $argument = $invocation->getArgument(0);
        if (
            $argument === null
            || $argument->placeholder
            || count($invocation->arguments) !== 1
            || $invocation->kind === InvocationKind::StaticMethod
        ) {
            return false;
        }

        $matches = [];
        $isName = preg_match(self::METHOD_NAME, trim($argument->expression), $matches) === 1;
        $isExpects = strtolower($invocation->name) === self::EXPECTS;
        // `expects()` must not get a quoted method name. `method()` must get one.
        if ($isName === $isExpects) {
            return false;
        }

        $method = $isExpects ? null : $matches[2];

        foreach ($invocation->receiverType->atomicTypes ?? [] as $atomic) {
            // Skip a member that is one of PHPUnit's types or already a double,
            // such as `Stub&X`.
            $classes = Types::names(Type::fromAtomic($atomic));
            foreach ($classes as $class) {
                if (str_starts_with($class, self::PHPUNIT)) {
                    continue 2;
                }
            }

            foreach ($classes as $class) {
                if ($method === null || $codebase->getDeclaringMethod($class, $method) !== null) {
                    return true;
                }
            }
        }

        return false;
    }
}
