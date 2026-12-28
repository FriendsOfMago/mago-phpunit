<?php

declare(strict_types=1);

namespace MagoPHPUnit\Analyzer\TestClass;

use Mago\Sdk\Analyzer\Metadata\MethodMetadataProjection;
use Mago\Sdk\Analyzer\Type\Visibility;
use MagoPHPUnit\Analyzer\Support\Reporter;

use function preg_match;
use function str_starts_with;
use function strlen;
use function substr;

/**
 * Reports a non-public method marked as a test, which PHPUnit doesn't run.
 *
 * PHPUnit only runs public methods as tests, and skips a non-public one
 * without a warning. A method is marked by `#[Test]` or a `@test` tag. A
 * non-public method named `testFoo()` is also reported when it has a
 * PHPUnit attribute, or a `@dataProvider`, `@depends` or `@testWith` tag,
 * since PHPUnit only reads these on a test. A non-public `testFoo()`
 * without them is often a helper called by a public test, so it isn't
 * reported. A hook method isn't reported either. PHPUnit runs it as a hook,
 * and PHPUnit 12.5 and later warn about a public method that is both a hook
 * and a test.
 *
 * @internal
 *
 * @mago-expect lint:cyclomatic-complexity
 */
final class NonPublicTestCheck
{
    public const CODE = 'non-public-test';

    /**
     * The tags only read by PHPUnit 10 and 11 on a test method.
     */
    private const TEST_TAGS = ['dataProvider', 'depends', 'testWith'];

    /**
     * A space or a comment in a method's header.
     */
    private const GAP = '\s|\/\*(?:[^*]|\*(?!\/))*+\*\/|(?:\/\/|#)[^\r\n]*+';

    /**
     * The `Test` attribute, a `@test` tag, or a private or protected method named `test*`.
     *
     * The class text ends with the short names of its PHPUnit attributes, one
     * per line. A method with another name is only reported for `#[Test]` or
     * `@test`.
     */
    private const MAY_REPORT =
        '/^Test$|@test\b|\b(?:private|protected)(?:'
            . self::GAP
            . '|static|final|abstract)*+function(?:'
            . self::GAP
            . '|&)*+test/im';

    private function __construct() {}

    /**
     * Checks the methods declared in the class body.
     */
    public static function check(TestClass $test): void
    {
        if (preg_match(self::MAY_REPORT, $test->text) !== 1) {
            return;
        }

        foreach ($test->methods() as $method) {
            $visibility = $method->visibility;
            $location = $method->location;
            if (
                $visibility === null
                || $visibility === Visibility::Public
                || $method->abstract === true
                || $location === null
                || !$test->inBody($location)
            ) {
                continue;
            }

            $marker = match (true) {
                PHPUnitAttributes::of($method, name: 'Test') !== [] => '#[Test]',
                $test->hasSymbolTag($method, 'test') => '@test',
                str_starts_with($method->originalName ?? '', 'test') => self::testMarker($test, $method),
                default => null,
            };
            if ($marker === null || HookMethodCheck::isHook($test, $method)) {
                continue;
            }

            $name = $method->originalName ?? $method->name ?? '';
            $kind = $visibility === Visibility::Private ? 'private' : 'protected';
            $test->reporter->error(self::CODE, Reporter::issue(
                "{$name}() has {$marker} but isn't run as a test, since it's {$kind}.",
                $method->nameLocation ?? $location,
                'PHPUnit only runs public test methods, so this method never runs. Make the method public.',
            ));
        }
    }

    /**
     * The first PHPUnit attribute or test tag of the method, as written in the message, or null.
     *
     * PHPUnit reads its method attributes, apart from the hook attributes,
     * only on a test. An attribute whose class doesn't exist is skipped by
     * PHPUnit 10 and 11, so it doesn't count.
     */
    private static function testMarker(TestClass $test, MethodMetadataProjection $method): ?string
    {
        foreach ($method->attributes ?? [] as $attribute) {
            $short = PHPUnitAttributes::shortName($attribute->name);
            if ($short === null || !$test->codebase->classLikeExists($attribute->name)) {
                continue;
            }

            return '#[' . substr($attribute->name, -strlen($short)) . ']';
        }

        foreach (self::TEST_TAGS as $name) {
            if ($test->methodTags($method, [$name]) !== []) {
                return "@{$name}";
            }
        }

        return null;
    }
}
