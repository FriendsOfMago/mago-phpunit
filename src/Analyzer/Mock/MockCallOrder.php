<?php

declare(strict_types=1);

namespace MagoPHPUnit\Analyzer\Mock;

use Mago\Sdk\Analyzer\NodeAnalysisContext;
use Mago\Sdk\Analyzer\Type;
use Mago\Sdk\Reporting\Level;
use Mago\Sdk\Syntax\CallExpression;
use Mago\Sdk\Syntax\NodeKind;
use Mago\Sdk\Syntax\SourceFile;
use MagoPHPUnit\Analyzer\Support\Reporter;
use MagoPHPUnit\Internal\Type\Types;
use WeakMap;

use function array_key_exists;
use function strtolower;

/**
 * Reports a call on `expects()` that needs the method name before `method()` is called.
 *
 * `$double->expects($this->once())->willReturn(1)->method('total')` fails
 * on every PHPUnit version. PHPUnit needs the method name to set up the
 * arguments and to check the returned values. PHPUnit 13 throws a
 * `MethodNameNotConfiguredException`. PHPUnit 10 to 12 throw it for the
 * `with*()` calls and a `TypeError` for the `willReturn*()` ones. The other
 * calls, such as `will()`, `willReturnCallback()` or `id()`, work before
 * `method()`.
 *
 * The check runs from MockMethodHook on `method()`, and from MockReturnHook
 * on `will()` and the `willReturn*()` calls other than
 * `willReturnReference()`. So a failing call is only found when one of
 * these comes after it in the chain. Neither hook gets
 * `$double->expects(...)->with(1)` or
 * `$double->expects(...)->willReturnCallback($callback)->with(1)`.
 *
 * @internal
 *
 * @mago-expect lint:cyclomatic-complexity
 */
final class MockCallOrder
{
    public const CODE = 'mock-call-order';

    /**
     * The calls that fail before `method()`, lowercased, with the name written in messages.
     *
     * The `withParameterSets*()` methods and `willReturnStrictMap()` only exist on PHPUnit 13.
     */
    private const NEEDS_METHOD = [
        'with' => 'with',
        'withanyparameters' => 'withAnyParameters',
        'withparametersetsinorder' => 'withParameterSetsInOrder',
        'withparametersetsinanyorder' => 'withParameterSetsInAnyOrder',
        'withparametersetsinpartialorder' => 'withParameterSetsInPartialOrder',
        'willreturn' => 'willReturn',
        'willreturnmap' => 'willReturnMap',
        'willreturnstrictmap' => 'willReturnStrictMap',
    ];

    /**
     * PHPUnit's mock interface.
     */
    private const MOCK_OBJECT = 'PHPUnit\Framework\MockObject\MockObject';

    /**
     * PHPUnit's stub interface.
     */
    private const STUB = 'PHPUnit\Framework\MockObject\Stub';

    /**
     * The spans reported in each file.
     *
     * A chain such as `expects(...)->willReturn(1)->method('total')` is seen
     * by both hooks. The two hooks run in the same worker for a file.
     *
     * @var WeakMap<SourceFile, array<string, true>>|null
     */
    private static ?WeakMap $reported = null;

    private function __construct() {}

    /**
     * Reports the first call in the chain that needs the method name, when the chain starts at `expects()` and `method()` doesn't come before it.
     *
     * The chain is followed back from the given call, which can be that
     * call itself. PHPUnit stops at the first such call, so only that one is
     * reported.
     */
    public static function check(NodeAnalysisContext $context, CallExpression $call): void
    {
        $source = $context->source;
        $first = self::first($source, $call);
        if ($first === null) {
            return;
        }

        // A helper of another class can be named `expects()` and return a mocker that already has the method name.
        [$failing, $name, $expects] = $first;
        $double = $expects->receiver === null ? null : $context->analysis->getExpressionType($expects->receiver);
        if (!self::isDouble($context, $double)) {
            return;
        }

        $selector = $failing->member === null ? null : $source->getChildren($failing->member)[0] ?? null;
        $where = $selector?->kind === NodeKind::LocalIdentifier ? $selector->span : $failing->node->span;
        $map = self::$reported ?? new WeakMap();
        self::$reported = $map;

        /** @var array<string, true> $reported */
        $reported = $map[$source] ?? [];
        $key = "{$where->start}:{$where->end}";
        if (array_key_exists($key, $reported)) {
            return;
        }

        $reported[$key] = true;
        $map[$source] = $reported;
        Reporter::report(
            $context,
            Level::Error,
            self::CODE,
            Reporter::issue(
                "`{$name}()` is called before `method()`, so PHPUnit fails the test.",
                $where,
                "PHPUnit needs the method name before `{$name}()`. Call `method()` right after `expects()`.",
            ),
        );
    }

    /**
     * Whether the type names PHPUnit's `MockObject` or `Stub`, or a class or interface that extends one of them.
     *
     * The names are checked first. They cover an intersection such as
     * `MockObject&Foo` and a legacy union such as `Foo|MockObject` without
     * a query.
     */
    private static function isDouble(NodeAnalysisContext $context, ?Type $type): bool
    {
        if ($type === null) {
            return false;
        }

        foreach (Types::names($type) as $class) {
            if (Doubles::isDoubleName($class)) {
                return true;
            }
        }

        return $context->types->isContainedBy($type, Type::union(
            Type::namedObject(self::MOCK_OBJECT),
            Type::namedObject(self::STUB),
        ));
    }

    /**
     * The call closest to `expects()` that needs the method name, with its name as written in messages and the `expects()` call, or null.
     *
     * Null when the chain doesn't start at `expects()`, when `method()`
     * comes first, or when none of the calls needs the method name.
     *
     * @return array{CallExpression, string, CallExpression}|null
     */
    private static function first(SourceFile $source, CallExpression $call): ?array
    {
        $name = self::NEEDS_METHOD[strtolower($call->getName($source) ?? '')] ?? null;
        $first = $name === null ? null : [$call, $name];
        $expression = $call->receiver;
        while ($expression !== null) {
            $inner = CallExpression::fromExpression($source, $expression);
            if ($inner === null || !$inner->isMethod() || $inner->receiver === null) {
                return null;
            }

            $innerName = strtolower($inner->getName($source) ?? '');
            if ($innerName === 'expects') {
                return $first === null ? null : [$first[0], $first[1], $inner];
            }

            if ($innerName === 'method') {
                return null;
            }

            $needs = self::NEEDS_METHOD[$innerName] ?? null;
            $first = $needs === null ? $first : [$inner, $needs];
            $expression = $inner->receiver;
        }

        return null;
    }
}
