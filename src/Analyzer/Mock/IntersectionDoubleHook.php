<?php

declare(strict_types=1);

namespace MagoPHPUnit\Analyzer\Mock;

use Mago\Sdk\Analyzer\FileAnalysisRequirement;
use Mago\Sdk\Analyzer\MethodCallAnalysisHook;
use Mago\Sdk\Analyzer\MethodTarget;
use Mago\Sdk\Analyzer\NodeAnalysisContext;
use Mago\Sdk\Reporting\Issue;
use Mago\Sdk\Reporting\Level;
use Mago\Sdk\Syntax\CallExpression;
use MagoPHPUnit\Analyzer\Support\Reporter;

use function is_array;

/**
 * Reports an interface list rejected by PHPUnit, given to `createMockForIntersectionOfInterfaces()` or
 * `createStubForIntersectionOfInterfaces()`.
 *
 * @internal
 */
final class IntersectionDoubleHook implements MethodCallAnalysisHook
{
    public const CODE = 'mock-invalid-intersection';

    private const TEST_CASE = 'PHPUnit\Framework\TestCase';

    /**
     * Targets the two intersection double methods of `TestCase`.
     */
    public function getTargets(): array
    {
        return [
            MethodTarget::exact(self::TEST_CASE, method: 'createMockForIntersectionOfInterfaces'),
            MethodTarget::exact(self::TEST_CASE, method: 'createStubForIntersectionOfInterfaces'),
        ];
    }

    /**
     * Asks for the argument types and the call's subtree.
     */
    public function getRequirements(): array
    {
        return [FileAnalysisRequirement::ArgumentTypes, FileAnalysisRequirement::TargetSubtree];
    }

    /**
     * Reports the list when PHPUnit rejects it.
     */
    public function analyze(NodeAnalysisContext $context): void
    {
        $call = CallExpression::fromNode($context->source, $context->node);
        $argument = $call->arguments[0] ?? null;
        $names = InterfaceList::names($context->argumentTypes[0] ?? null);
        if ($argument === null || $argument->unpacked || $names === null) {
            return;
        }

        $problem = InterfaceList::problem($context->codebase, $names);
        if (!is_array($problem)) {
            return;
        }

        Reporter::report(
            $context,
            Level::Error,
            self::CODE,
            Issue::new($problem[0], $argument->node->span)->withHelp($problem[1]),
        );
    }
}
