<?php

declare(strict_types=1);

namespace MagoPHPUnit\Analyzer\Mock;

use Mago\Sdk\Analyzer\FileAnalysisRequirement;
use Mago\Sdk\Analyzer\MethodCallAnalysisHook;
use Mago\Sdk\Analyzer\NodeAnalysisContext;
use Mago\Sdk\Analyzer\Type;
use Mago\Sdk\Reporting\Level;
use Mago\Sdk\Syntax\CallExpression;
use Mago\Sdk\Syntax\NodeKind;
use MagoPHPUnit\Analyzer\Support\Reporter;
use MagoPHPUnit\Internal\Type\Types;

use function array_key_exists;
use function in_array;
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
 * Only a chain that starts at `expects()` on a double is checked. PHPUnit's
 * builder is one object, so the method name of a builder kept in a variable
 * or a property, or returned by a helper, can be set through another
 * reference to it.
 *
 * @internal
 *
 * @mago-expect lint:cyclomatic-complexity
 */
final class MockCallOrder implements MethodCallAnalysisHook
{
    public const CODE = 'mock-call-order';

    /**
     * PHPUnit's mock interface.
     */
    private const MOCK_OBJECT = 'PHPUnit\Framework\MockObject\MockObject';

    /**
     * PHPUnit's stub interface.
     */
    private const STUB = 'PHPUnit\Framework\MockObject\Stub';

    /**
     * The nodes that only hold the expression below them.
     */
    private const WRAPPERS = [NodeKind::Expression, NodeKind::Parenthesized];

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
     * Targets the calls that need the method name, on PHPUnit's invocation builders.
     */
    public function getTargets(): array
    {
        $targets = [];
        foreach (self::NEEDS_METHOD as $name) {
            $targets = [...$targets, ...ConfiguredMethod::targets($name)];
        }

        return $targets;
    }

    /**
     * Asks for the call's subtree and the file's text.
     *
     * The types are asked for only when the chain starts at `expects()`
     * and doesn't have `method()` before the call.
     */
    public function getRequirements(): array
    {
        return [FileAnalysisRequirement::TargetSubtree, FileAnalysisRequirement::SourceText];
    }

    /**
     * Reports the call when its chain starts at `expects()` on a double and doesn't have `method()` before it.
     *
     * PHPUnit stops at the first such call, so a call made after another
     * one in the same chain isn't reported.
     */
    public function analyze(NodeAnalysisContext $context): void
    {
        $source = $context->source;
        $call = CallExpression::fromNode($source, $context->node);
        $name = self::NEEDS_METHOD[strtolower($call->getName($source) ?? '')] ?? null;
        $expects = $name === null ? null : self::expects($context, $call);
        if ($expects?->receiver === null || $call->receiver === null) {
            return;
        }

        [$builder, $double] = $context->analysis->getMultipleExpressionTypes([$call->receiver, $expects->receiver]);
        $tagged = MockerTypeProvider::tagged($builder);
        if ($tagged === null || $tagged[1] !== null || $double === null || !self::isDouble($context, $double)) {
            return;
        }

        $selector = $call->member === null ? null : $source->getChildren($call->member)[0] ?? null;
        $where = $selector?->kind === NodeKind::LocalIdentifier ? $selector->span : $context->node->span;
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
     * The `expects()` call that starts the chain of the call, or null.
     *
     * The result is null when `method()` or another call that needs the
     * method name comes before the call. It's also null when the chain
     * starts at anything other than a method call named `expects()`, such as
     * a variable, a property or a helper call.
     */
    private static function expects(NodeAnalysisContext $context, CallExpression $call): ?CallExpression
    {
        $source = $context->source;
        $expression = $call->receiver;
        while ($expression !== null) {
            // A parenthesized call, as in `($double->expects($this->once()))->with(1)`, is part of the chain.
            $first = $source->getChildren($expression)[0] ?? null;
            while ($first !== null && in_array($expression->kind, self::WRAPPERS, strict: true)) {
                $expression = $first;
                $first = $source->getChildren($expression)[0] ?? null;
            }

            $inner = CallExpression::fromExpression($source, $expression);
            if ($inner === null || !$inner->isMethod()) {
                return null;
            }

            $name = strtolower($inner->getName($source) ?? '');
            if ($name === 'expects') {
                return $inner;
            }

            if ($name === 'method' || array_key_exists($name, self::NEEDS_METHOD)) {
                return null;
            }

            $expression = $inner->receiver;
        }

        return null;
    }

    /**
     * Whether the type names PHPUnit's `MockObject` or `Stub`, or a class or interface that extends one of them.
     *
     * `expects()` on a value typed `Foo` alone also gets a builder from
     * MockUnionProvider. That call is reported by PlainMockCallHook, so it's
     * skipped here. The names are checked first, so an intersection such as
     * `MockObject&Foo` and a legacy union such as `Foo|MockObject` don't
     * need a query.
     */
    private static function isDouble(NodeAnalysisContext $context, Type $type): bool
    {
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
}
