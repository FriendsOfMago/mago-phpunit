<?php

declare(strict_types=1);

namespace MagoPHPUnit\Analyzer\Prophecy;

use Mago\Sdk\Analyzer\Metadata\FunctionLikeMetadata;
use Mago\Sdk\Analyzer\NodeAnalysisContext;
use Mago\Sdk\Syntax\CallExpression;
use Mago\Sdk\Syntax\Node;
use Mago\Sdk\Syntax\NodeKind;
use MagoPHPUnit\Internal\Type\Bottom;
use MagoPHPUnit\Internal\Type\Types;

use function in_array;

/**
 * Finds the method set up by the call that a `MethodProphecy` comes from.
 *
 * @internal
 *
 * @mago-expect lint:cyclomatic-complexity
 */
final class SetUpCall
{
    /**
     * The kinds of property access, whose type may be out of date after a call.
     */
    private const PROPERTIES = [
        NodeKind::PropertyAccess,
        NodeKind::NullSafePropertyAccess,
        NodeKind::StaticPropertyAccess,
    ];

    /**
     * The nodes followed to the start of a call chain.
     */
    private const CHAIN = [
        NodeKind::Expression,
        NodeKind::Parenthesized,
        NodeKind::Call,
        NodeKind::MethodCall,
        NodeKind::NullSafeMethodCall,
    ];

    private function __construct() {}

    /**
     * The method set up for the `MethodProphecy` receiver and its class, when
     * a value set up for it is checked, or null.
     *
     * A call with a named or an unpacked argument isn't checked. A setup
     * that fails on its own is reported by ProphecySetUpHook, and a value
     * set up for a `void` or a `never` method by ProphecyReturnHook.
     *
     * @return array{FunctionLikeMetadata, string, list<non-empty-string>}|null
     */
    public static function returning(NodeAnalysisContext $context, CallExpression $call): ?array
    {
        foreach ($call->arguments as $argument) {
            if ($argument->name !== null || $argument->unpacked) {
                return null;
            }
        }

        $found = self::method($context, $call);
        if (
            $found === null
            || ProphecySetUpHook::fails($context->codebase, $found[0], $found[2])
            || Bottom::of($found[0]->declaredReturnType?->type) !== null
        ) {
            return null;
        }

        return $found;
    }

    /**
     * The prophesized method and the class shown for it, or null when the
     * call isn't on a method set up on a prophecy.
     *
     * The prophecy and the method name are read from the type of the
     * `MethodProphecy` receiver, set by MethodProphecyType. So `save()` is
     * found in `$prophecy->save()->shouldBeCalled()->willReturn(true)` and
     * in `$save = $prophecy->save(); $save->willReturn(true);`. The classes
     * of the prophecy come last.
     *
     * A `MethodProphecy` read from a property or an array element isn't
     * checked. Mago keeps the type of a property after some calls that can
     * set it again, such as `parent::reset()` or a closure. An element can
     * also be set through a reference, as in `$ref = &$list['send']`. The
     * type then has the method name of the old value. A local variable set
     * through a reference has the same problem, but it's still checked.
     *
     * @return array{FunctionLikeMetadata, string, list<non-empty-string>}|null
     */
    public static function method(NodeAnalysisContext $context, CallExpression $call): ?array
    {
        $receiver = $call->receiver;
        if ($receiver === null) {
            return null;
        }

        $setUp = MethodProphecyType::setUpBy($context->analysis->getExpressionType($receiver));
        if ($setUp === null || self::isStored($context, $receiver)) {
            return null;
        }

        [$prophecy, $name] = $setUp;
        $method = CheckedMethod::find($context->codebase, $prophecy, $name);
        $class = $method?->identifier->class;

        return $method === null || $class === null ? null : [$method, $class, ProphesizedMethod::classes($prophecy)];
    }

    /**
     * Whether the `MethodProphecy` is read from a property or an array element.
     *
     * The receiver is followed through parentheses and method calls to the
     * start of the chain, as in `$this->setUp->shouldBeCalled()`. When the
     * chain starts at a property or an element that holds a prophecy instead,
     * as in `$this->mailer->send()`, the `MethodProphecy` is made by the call.
     */
    private static function isStored(NodeAnalysisContext $context, Node $receiver): bool
    {
        $node = $receiver;
        $first = $context->source->getChildren($node)[0] ?? null;
        while ($first !== null && in_array($node->kind, self::CHAIN, strict: true)) {
            $node = $first;
            $first = $context->source->getChildren($node)[0] ?? null;
        }

        $stored =
            $node->kind === NodeKind::ArrayAccess
            || $node->kind === NodeKind::Access && in_array($first?->kind, self::PROPERTIES, strict: true);
        return (
            $stored
            && in_array(
                ProphesizedMethod::METHOD_PROPHECY,
                Types::names($context->analysis->getExpressionType($node)),
                strict: true,
            )
        );
    }
}
