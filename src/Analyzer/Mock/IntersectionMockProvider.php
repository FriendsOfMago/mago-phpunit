<?php

declare(strict_types=1);

namespace MagoPHPUnit\Analyzer\Mock;

use Mago\Sdk\Analyzer\MethodReturnTypeProvider;
use Mago\Sdk\Analyzer\MethodTarget;
use Mago\Sdk\Analyzer\ReturnTypeProviderContext;
use Mago\Sdk\Analyzer\Type;
use Mago\Sdk\Analyzer\Type\NamedObjectType;

use function strtolower;

/**
 * Types the doubles made by `createMockForIntersectionOfInterfaces()` and
 * `createStubForIntersectionOfInterfaces()` as intersections.
 *
 * @internal
 */
final class IntersectionMockProvider implements MethodReturnTypeProvider
{
    private const TEST_CASE = 'PHPUnit\Framework\TestCase';

    /**
     * The type of the double for each method, by lowercase name.
     */
    private const DOUBLES = [
        'createmockforintersectionofinterfaces' => 'PHPUnit\Framework\MockObject\MockObject',
        'createstubforintersectionofinterfaces' => 'PHPUnit\Framework\MockObject\Stub',
    ];

    /**
     * Targets the two intersection double methods of `TestCase`.
     */
    public function getTargets(): array
    {
        $targets = [];
        foreach (self::DOUBLES as $method => $_) {
            $targets[] = MethodTarget::exact(self::TEST_CASE, $method);
        }

        return $targets;
    }

    /**
     * Returns `MockObject&A&B` or `Stub&A&B` when the argument is a list of
     * `::class` constants or class name strings.
     *
     * PHPUnit declares these methods as returning a plain `MockObject` or
     * `Stub`, since a docblock type can't be built from a list of class names.
     * With that type, a method of one of the interfaces is missing on the
     * double. phpstan-phpunit types the result as `MockObject&A&B` too.
     */
    public function getReturnType(ReturnTypeProviderContext $context): ?Type
    {
        $double = self::DOUBLES[strtolower($context->invocation->name)] ?? null;
        $interfaces = InterfaceList::names($context->invocation->getArgument(0, 'interfaces')?->type);

        // A list rejected by PHPUnit is reported in IntersectionDoubleHook. The call keeps
        // PHPUnit's declared return type then.
        if (
            $double === null
            || $interfaces === null
            || InterfaceList::problem($context->codebase, $interfaces) !== null
        ) {
            return null;
        }

        $members = [];
        foreach ($interfaces as [$interface]) {
            $members[] = new NamedObjectType($interface, null, null, false, false, null, false);
        }

        return Type::fromAtomic(new NamedObjectType($double, null, null, false, false, $members, false));
    }
}
