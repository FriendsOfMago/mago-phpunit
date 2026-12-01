<?php

declare(strict_types=1);

namespace MagoPHPUnit\Analyzer\Prophecy;

use Mago\Sdk\Analyzer\Metadata\FunctionLikeMetadata;
use Mago\Sdk\Analyzer\Metadata\MetadataFlags;
use Mago\Sdk\Analyzer\NodeAnalysisContext;
use Mago\Sdk\Reporting\Level;
use Mago\Sdk\Syntax\CallArgument;
use MagoPHPUnit\Analyzer\Support\Reporter;

use function ltrim;

/**
 * Reports a named argument of a prophecy call that isn't at the position of its parameter.
 *
 * PHP passes the arguments of `__call()` as an array with the names as
 * keys, in the order of the call. Prophecy drops the keys and matches each
 * value against the argument at the same position. So a named argument out
 * of order, or one after a skipped optional parameter, is matched against
 * another parameter. A name collected by a variadic parameter in a direct
 * call is matched by position too.
 *
 * @internal
 */
final class NamedArgumentCheck
{
    public const CODE = 'prophecy-named-argument';

    private function __construct() {}

    /**
     * Whether the named argument at the index is at the position of its parameter. Reports it when it isn't.
     *
     * An argument past the parameters, or at the position of the variadic
     * one, isn't checked. Neither is a name that isn't a parameter of a
     * method without a variadic parameter, since Mago reports it.
     */
    public static function inPosition(
        NodeAnalysisContext $context,
        CallArgument $argument,
        int $index,
        FunctionLikeMetadata $method,
    ): bool {
        $name = $argument->name ?? '';
        $matched = $method->parameters[$index] ?? null;
        if ($matched === null || $matched->flags->contains(MetadataFlags::VARIADIC)) {
            return false;
        }

        if (ltrim($matched->name, characters: '$') === $name) {
            return true;
        }

        if (!self::takesName($method, $name)) {
            return false;
        }

        $class = (string) $method->identifier->class;
        Reporter::report(
            $context,
            Level::Error,
            self::CODE,
            Reporter::issue(
                "Prophecy matches the arguments of `{$class}::{$method->originalName}()` by position, so "
                . "`{$name}:` is matched against `{$matched->name}`.",
                $argument->node->span,
                help: 'Pass the arguments in the order of the parameters, without skipping one.',
            ),
        );

        return false;
    }

    /**
     * Whether a direct call of the method accepts the name.
     *
     * It does when a parameter has the name, or when the method has a
     * variadic parameter, which collects any name.
     */
    private static function takesName(FunctionLikeMetadata $method, string $name): bool
    {
        foreach ($method->parameters as $parameter) {
            if (
                $parameter->flags->contains(MetadataFlags::VARIADIC)
                || ltrim($parameter->name, characters: '$') === $name
            ) {
                return true;
            }
        }

        return false;
    }
}
