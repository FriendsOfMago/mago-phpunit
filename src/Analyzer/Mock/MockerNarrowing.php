<?php

declare(strict_types=1);

namespace MagoPHPUnit\Analyzer\Mock;

use Mago\Sdk\Analyzer\Assertion\TypeAssertion;
use Mago\Sdk\Analyzer\Assertion\TypeAssertionKind;
use Mago\Sdk\Analyzer\AssertionProviderContext;
use Mago\Sdk\Analyzer\InvocationAssertions;
use Mago\Sdk\Analyzer\MethodAssertionProvider;

/**
 * Narrows a builder in a variable to the type with the method name after `method()`.
 *
 * In `$expectation->method('send');`, the call's value is typed by
 * MockerTypeProvider. The variable keeps its type without this assertion.
 *
 * @internal
 */
final class MockerNarrowing implements MethodAssertionProvider
{
    /**
     * Targets the builders' `method()`.
     */
    public function getTargets(): array
    {
        return ConfiguredMethod::targets('method');
    }

    /**
     * Asserts the builder type with the method name on the receiver.
     */
    public function getAssertions(AssertionProviderContext $context): ?InvocationAssertions
    {
        $builder = MockerTypeProvider::builder($context->invocation, $context->codebase);

        return (
            $builder === null
                ? null
                : new InvocationAssertions([
                    InvocationAssertions::RECEIVER => [new TypeAssertion(TypeAssertionKind::IsType, $builder)],
                ])
        );
    }
}
