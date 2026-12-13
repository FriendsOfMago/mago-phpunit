<?php

declare(strict_types=1);

namespace MagoPHPUnit\Analyzer\Assertion;

use Mago\Sdk\Analyzer\NodeAnalysisContext;
use Mago\Sdk\Syntax\CallArgument;
use Mago\Sdk\Syntax\CallExpression;
use Mago\Sdk\Syntax\NodeKind;
use Throwable;

use function in_array;

/**
 * Parses a call and finds the argument that fills a parameter.
 *
 * @internal
 */
final class Arguments
{
    /**
     * The node kinds for calls to a named function or method.
     */
    private const CALL_KINDS = [
        NodeKind::FunctionCall,
        NodeKind::MethodCall,
        NodeKind::NullSafeMethodCall,
        NodeKind::StaticMethodCall,
    ];

    private function __construct() {}

    /**
     * The call at the context's node, or null when the node isn't a call to a named function or method.
     */
    public static function call(NodeAnalysisContext $context): ?CallExpression
    {
        // A first-class callable, such as `$this->assertTrue(...)`, has a partial application node kind.
        if (!in_array($context->node->kind, self::CALL_KINDS, strict: true)) {
            return null;
        }

        try {
            return CallExpression::fromNode($context->source, $context->node);
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * The argument filling a parameter, with its node, or null when the call
     * doesn't pass it.
     *
     * Returns null when the argument at `$position` is unpacked from an
     * array, since the positions it fills are unknown. When the unpacked
     * argument is at another position, a named argument is still found by
     * its name.
     *
     * @param int $position The parameter's position, counting from zero.
     * @param string $name The parameter's name, without the dollar sign.
     */
    public static function argument(CallExpression $call, int $position, string $name): ?CallArgument
    {
        $argument = $call->getArgument($position, $name);

        return $argument?->unpacked === true ? null : $argument;
    }
}
