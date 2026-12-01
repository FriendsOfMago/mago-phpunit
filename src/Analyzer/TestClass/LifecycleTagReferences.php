<?php

declare(strict_types=1);

namespace MagoPHPUnit\Analyzer\TestClass;

use Mago\Sdk\Analyzer\Metadata\MemberIdentifier;
use Mago\Sdk\Analyzer\ReferenceOrigin;
use Mago\Sdk\Analyzer\ReferenceRegistry;
use MagoPHPUnit\Internal\Text\Docblocks;

use function preg_match;

/**
 * Marks the methods with a lifecycle tag of PHPUnit 10 and 11 as used.
 *
 * The extension registers the methods with `#[Before]` and similar
 * attributes with Mago as entry points. Mago can't register a method by a
 * docblock tag, so the methods with a `@before`, `@after`, `@preCondition`
 * or `@postCondition` tag get a reference from their file here. Mago then
 * doesn't report them as `unused-method`, nor the private methods and
 * properties used only by them.
 *
 * @internal
 */
final class LifecycleTagReferences
{
    private const TAGS = ['before', 'after', 'preCondition', 'postCondition'];

    private function __construct() {}

    /**
     * Adds a reference from the file to each tagged method declared in the class body.
     */
    public static function add(TestClass $test, ReferenceRegistry $references): void
    {
        if (preg_match('/@(?:before|after|precondition|postcondition)\b/i', $test->text) !== 1) {
            return;
        }

        $origin = ReferenceOrigin::file($test->source->path);
        foreach ($test->methods() as $method) {
            $location = $method->location;
            $name = $method->name;
            $docblock = $location === null || !$test->inBody($location)
                ? null
                : $test->methodAnnotationDocblock($method);
            if (
                $name === null
                || $docblock === null
                || !Docblocks::hasSymbolTag($test->contents, $docblock, self::TAGS)
            ) {
                continue;
            }

            $references->add($origin, new MemberIdentifier($test->class->name, $name));
        }
    }
}
