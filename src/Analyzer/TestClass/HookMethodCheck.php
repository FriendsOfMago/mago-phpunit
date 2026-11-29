<?php

declare(strict_types=1);

namespace MagoPHPUnit\Analyzer\TestClass;

use Mago\Sdk\Analyzer\Metadata\MetadataFlags;
use Mago\Sdk\Analyzer\Metadata\MethodMetadataProjection;
use Mago\Sdk\Analyzer\Type\Visibility;
use MagoPHPUnit\Analyzer\Support\Reporter;
use MagoPHPUnit\Internal\PHPUnitFeatures;

use function lcfirst;
use function preg_match;
use function stripos;

/**
 * Reports a hook method that isn't run by PHPUnit, or that can't be called by PHPUnit.
 *
 * The hooks are the methods with a `#[BeforeClass]`, `#[AfterClass]`,
 * `#[Before]`, `#[After]`, `#[PreCondition]` or `#[PostCondition]`
 * attribute, or the matching tag on PHPUnit 10 and 11. A hook that PHPUnit
 * skips without a warning is reported as a warning, and a hook that makes
 * PHPUnit report an error is reported as an error:
 *
 * - A class hook that isn't static, as a warning. PHPUnit skips it.
 * - A private hook of an abstract class, as a warning. PHPUnit doesn't run
 *   a private hook of a parent class.
 * - Another static class hook that isn't public, as an error. PHPUnit
 *   reports an error for the class when it calls the hook.
 * - A private test hook of a class that isn't abstract, on PHPUnit 13.1 and
 *   earlier, as an error. Each test fails with an error there.
 *
 * A private hook of a test class that isn't abstract isn't run for the
 * tests of its subclasses either. That isn't reported.
 *
 * @internal
 *
 * @mago-expect lint:cyclomatic-complexity
 * @mago-expect lint:kan-defect
 */
final class HookMethodCheck
{
    public const CODE = 'invalid-hook-method';

    /**
     * The hooks run once for the class.
     */
    private const CLASS_HOOKS = ['BeforeClass', 'AfterClass'];

    /**
     * The hooks run for each test.
     */
    private const TEST_HOOKS = ['Before', 'After', 'PreCondition', 'PostCondition'];

    private function __construct() {}

    /**
     * Checks the methods declared in the class body.
     */
    public static function check(TestClass $test): void
    {
        // The class text ends with the short names of its PHPUnit attributes, one per line.
        if (
            preg_match(
                '/^(?:Before|After|BeforeClass|AfterClass|PreCondition|PostCondition)$|@(?:before|after|preCondition|postCondition)/m',
                $test->text,
            ) !== 1
        ) {
            return;
        }

        foreach ($test->methods() as $method) {
            $location = $method->location;
            if ($location === null || !$test->inBody($location)) {
                continue;
            }

            $problem = self::classHookProblem($test, $method) ?? self::testHookProblem($test, $method);
            if ($problem === null) {
                continue;
            }

            [$message, $help, $warns] = $problem;
            $name = $method->originalName ?? $method->name ?? '';
            $issue = Reporter::issue("{$name}() {$message}.", $method->nameLocation ?? $location, $help);
            if ($warns) {
                $test->reporter->warning(self::CODE, $issue);
                continue;
            }

            $test->reporter->error(self::CODE, $issue);
        }
    }

    /**
     * The message, the help and whether it's a warning, for a `#[BeforeClass]` or `#[AfterClass]` method that isn't run or can't be called, or null.
     *
     * @return array{string, string, bool}|null
     */
    private static function classHookProblem(TestClass $test, MethodMetadataProjection $method): ?array
    {
        $marker = self::marker($test, $method, self::CLASS_HOOKS);
        $visibility = $method->visibility;
        $article = stripos($marker ?? '', needle: 'after') === false ? 'a' : 'an';

        // A private method of a parent class isn't listed for a subclass, so it's skipped there.
        return match (true) {
            $marker === null => null,
            $method->static !== true => [
                "isn't run as {$article} {$marker} method, since it isn't static",
                "PHPUnit only runs a static {$marker} method, and doesn't warn about this one. Make the method "
                    . ($visibility === Visibility::Public ? 'static.' : 'public and static.'),
                true,
            ],
            $visibility === Visibility::Private && $test->class->flags->contains(MetadataFlags::ABSTRACT) => [
                "isn't run for the tests of subclasses, since it's private",
                "PHPUnit doesn't run a private {$marker} method of a parent class, and doesn't warn about it. Make the method public.",
                true,
            ],
            $visibility !== null && $visibility !== Visibility::Public => [
                "can't be called as {$article} {$marker} method, since it isn't public",
                "PHPUnit reports an error for the class instead of running {$article} {$marker} method that isn't public. Make the method public.",
                false,
            ],
            default => null,
        };
    }

    /**
     * The message, the help and whether it's a warning, for a private `#[Before]`, `#[After]`, `#[PreCondition]` or `#[PostCondition]` method that isn't run or can't be called, or null.
     *
     * @return array{string, string, bool}|null
     */
    private static function testHookProblem(TestClass $test, MethodMetadataProjection $method): ?array
    {
        if ($method->visibility !== Visibility::Private) {
            return null;
        }

        $marker = self::marker($test, $method, self::TEST_HOOKS);
        if ($marker === null) {
            return null;
        }

        if ($test->class->flags->contains(MetadataFlags::ABSTRACT)) {
            return [
                "isn't run for the tests of subclasses, since it's private",
                "PHPUnit doesn't run a private {$marker} method of a parent class, and doesn't warn about it. Make the method protected.",
                true,
            ];
        }

        return (
            PHPUnitFeatures::callsPrivateHookMethods($test->codebase)
                ? null
                : [
                    "can't be called by PHPUnit, since it's private",
                    "PHPUnit 13.1 and earlier fail each test of the class with an error for a private {$marker} method. Make the method protected.",
                    false,
                ]
        );
    }

    /**
     * Whether the method has a hook attribute, or a hook tag read by PHPUnit.
     */
    public static function isHook(TestClass $test, MethodMetadataProjection $method): bool
    {
        return self::marker($test, $method, [...self::CLASS_HOOKS, ...self::TEST_HOOKS]) !== null;
    }

    /**
     * The first of the given hook attributes on the method, or the matching tag, as written in the help.
     *
     * @param list<string> $hooks
     */
    private static function marker(TestClass $test, MethodMetadataProjection $method, array $hooks): ?string
    {
        foreach ($hooks as $hook) {
            if (PHPUnitAttributes::of($method, $hook) !== []) {
                return "#[{$hook}]";
            }
        }

        foreach ($hooks as $hook) {
            $tag = lcfirst($hook);
            if ($test->hasSymbolTag($method, $tag)) {
                return "@{$tag}";
            }
        }

        return null;
    }
}
