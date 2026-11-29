<?php

declare(strict_types=1);

namespace MagoPHPUnit\Analyzer\TestClass\DataSets;

use Mago\Sdk\Analyzer\Metadata\AttributeMetadata;
use Mago\Sdk\Analyzer\Metadata\ClassLikeKind;
use Mago\Sdk\Analyzer\Metadata\ClassLikeMetadata;
use Mago\Sdk\Analyzer\Metadata\MemberIdentifier;
use Mago\Sdk\Analyzer\Metadata\MetadataFlags;
use Mago\Sdk\Analyzer\Metadata\MethodMetadataProjection;
use Mago\Sdk\Analyzer\Type\Visibility;
use Mago\Sdk\SourceLocation;
use Mago\Sdk\Span;
use MagoPHPUnit\Analyzer\Support\Reporter;
use MagoPHPUnit\Analyzer\TestClass\PHPUnitAttributes;
use MagoPHPUnit\Analyzer\TestClass\TestClass;
use MagoPHPUnit\Internal\PHPUnitFeatures;

use function array_map;
use function in_array;
use function ltrim;
use function preg_match;
use function str_starts_with;
use function stripos;
use function strtolower;

/**
 * Reports a dependency on a test that PHPUnit can't find.
 *
 * PHPUnit fails a test whose dependency doesn't exist: a missing class or
 * method, a class that isn't a test case, or a method that isn't a public
 * test. It skips a test whose dependency exists but never runs under the
 * name as written: a name in another case, a class with a leading
 * backslash, or a test of an abstract class. PHPUnit 10 to 13 follow the
 * same rules.
 *
 * @internal
 *
 * @mago-expect lint:cyclomatic-complexity
 * @mago-expect lint:kan-defect
 * @mago-expect lint:too-many-methods
 * @mago-expect lint:halstead
 */
final class DependencyTargetCheck
{
    public const CODE = 'invalid-dependency';

    /**
     * The attributes that name a test class, lowercased.
     */
    private const ON_CLASS = ['dependsonclass', 'dependsonclassusingdeepclone', 'dependsonclassusingshallowclone'];

    /**
     * The class all test classes extend, lowercased.
     */
    private const TEST_CASE = 'phpunit\framework\testcase';

    private function __construct() {}

    /**
     * Checks the dependencies of each test of the class.
     *
     * A dependency on a test of the same class is looked up in the class
     * that runs the test. In an abstract class, that's each concrete
     * subclass, unless the abstract class declares or inherits the test.
     * A test declared in a trait isn't checked.
     */
    public static function check(TestClass $test): void
    {
        if (stripos($test->text, needle: 'depends') === false) {
            return;
        }

        $abstract = $test->class->flags->contains(MetadataFlags::ABSTRACT);
        foreach ($test->methods() as $method) {
            if (!$test->isTest($method)) {
                continue;
            }

            $testName = ($method->originalName ?? $method->name ?? '') . '()';
            foreach (self::targets($test, $method) as [$class, $name, $where, $own]) {
                $problem = match (true) {
                    $name === null => self::classProblem($test, $class),
                    $own && $abstract && $test->codebase->getDeclaringMethod($test->class->name, $name) === null
                        => self::subclassProblem($test, $method, $name),
                    default => self::methodProblem($test, $class, $name, $own),
                };
                if ($problem === null) {
                    continue;
                }

                [$fails, $detail] = $problem;
                $issue = Reporter::issue(
                    "{$testName} depends on {$detail}",
                    $where,
                    $fails
                        ? "PHPUnit fails the test, since it can't find the test or the class it depends on."
                        : 'PHPUnit always skips this test, since the test or the class it depends on is never recorded as passed under the name as written.',
                );
                if ($fails) {
                    $test->reporter->error(self::CODE, $issue);
                    continue;
                }

                $test->reporter->warning(self::CODE, $issue);
            }
        }
    }

    /**
     * The dependencies of the test.
     *
     * Each has its class, its method or null for a dependency on the whole
     * class, its place, and whether it's on the test's own class. PHPUnit
     * reads a method named `class` as a dependency on the whole class.
     *
     * @return list<array{string, ?string, Span|SourceLocation, bool}>
     */
    private static function targets(TestClass $test, MethodMetadataProjection $method): array
    {
        $own = $test->class->originalName;
        $found = [];
        foreach ($test->methodTags($method, ['depends']) as $tag) {
            $target = $tag['gap'] === '' ? null : Dependencies::tagTarget($tag['value']);
            if ($target === null) {
                continue;
            }

            [$class, $name] = $target;
            $found[] = [$class ?? $own, $name === 'class' ? null : $name, $tag['span'], $class === null];
        }

        foreach ($method->attributes ?? [] as $attribute) {
            $short = PHPUnitAttributes::shortName($attribute->name) ?? '';
            if (in_array($short, self::ON_CLASS, strict: true)) {
                $class = PHPUnitAttributes::string($attribute, index: 0, name: 'className');
                if ($class !== null) {
                    $found[] = [$class, null, $attribute->location, false];
                }

                continue;
            }

            $external = Dependencies::DEPENDS[$short] ?? null;
            if ($external === null) {
                continue;
            }

            $class = $external ? PHPUnitAttributes::string($attribute, index: 0, name: 'className') : $own;
            $name = Dependencies::methodName($test, $attribute, $external);
            if ($class !== null && $name !== '') {
                $found[] = [$class, $name === 'class' ? null : $name, $attribute->location, !$external];
            }
        }

        return $found;
    }

    /**
     * Whether a dependency on the whole class fails or is skipped, with the rest of the message, or null.
     *
     * PHPUnit's `class_exists()` is false for an interface or a trait. A
     * class is recorded as passed when its tests have finished, so a
     * dependency on the test's own class never passes. The class is looked up
     * under its name as written, so another case or a leading backslash never
     * matches.
     *
     * @return array{bool, string}|null
     */
    private static function classProblem(TestClass $test, string $class): ?array
    {
        $metadata = self::classLike($test, $class);
        if ($metadata === null) {
            return [true, "the class {$class}, which doesn't exist."];
        }

        return match (true) {
            $metadata->kind === ClassLikeKind::Interface => [true, "{$class}, which is an interface."],
            $metadata->kind === ClassLikeKind::Trait => [true, "{$class}, which is a trait."],
            strtolower($metadata->name) === strtolower($test->class->name) => [false, "its own class {$class}."],
            str_starts_with($class, '\\') => [false, "the class {$class}, which has a leading backslash."],
            $class !== $metadata->originalName => [
                false,
                "the class {$class}, but it's named {$metadata->originalName}.",
            ],
            !self::isTestCase($metadata) => [false, "the class {$class}, which isn't a test case."],
            $metadata->flags->contains(MetadataFlags::ABSTRACT) => [false, "the class {$class}, which is abstract."],
            default => null,
        };
    }

    /**
     * Whether a dependency of a test of this abstract class on a test the class doesn't have fails or is skipped, with the rest of the message, or null.
     *
     * PHPUnit runs the test in each concrete subclass and looks the
     * dependency up there. A subclass that overrides the test reads its own
     * attributes, so it's left out. So are the subclasses outside the
     * analyzed source paths. The first subclass with a problem is reported.
     *
     * @return array{bool, string}|null
     */
    private static function subclassProblem(TestClass $test, MethodMetadataProjection $method, string $name): ?array
    {
        if (!self::isMethodName($name)) {
            return [true, self::written($test->class->originalName, $name) . ", which isn't a method name."];
        }

        $codebase = $test->codebase;
        $concrete = [];
        foreach ($codebase->getMultipleClassLikes($codebase->getClassDescendants($test->class->name)) as $class) {
            if (
                $class === null
                || $class->flags->contains(MetadataFlags::ABSTRACT)
                || !$class->flags->contains(MetadataFlags::USER_DEFINED)
            ) {
                continue;
            }

            $concrete[] = $class;
        }

        $own = strtolower($test->class->name);
        $tests = $concrete === []
            ? []
            : $codebase->getMultipleDeclaringMethods(array_map(
                static fn(ClassLikeMetadata $class): MemberIdentifier => new MemberIdentifier(
                    $class->name,
                    $method->name ?? '',
                ),
                $concrete,
            ));
        foreach ($concrete as $index => $class) {
            if (strtolower($tests[$index]?->identifier->class ?? '') !== $own) {
                continue;
            }

            $problem = self::methodProblem($test, $class->originalName, $name, own: true);
            if ($problem !== null) {
                return $problem;
            }
        }

        return null;
    }

    /**
     * Whether a dependency on a test method fails or is skipped, with the rest of the message, or null.
     *
     * @return array{bool, string}|null
     */
    private static function methodProblem(TestClass $test, string $class, string $name, bool $own): ?array
    {
        $written = self::written($class, $name);
        $metadata = self::classLike($test, $class);
        if ($metadata === null) {
            return [true, "{$written}, whose class doesn't exist."];
        }

        if (!self::isTestCase($metadata)) {
            return [true, "{$written}, but {$metadata->originalName} isn't a test case."];
        }

        // A name with parentheses, such as `testFoo()` in a tag, isn't a method name for PHPUnit.
        if (!self::isMethodName($name)) {
            return [true, "{$written}, which isn't a method name."];
        }

        $target = $test->codebase->getDeclaringMethod($metadata->name, $name);
        if ($target === null) {
            return [true, "{$written}, which doesn't exist."];
        }

        if ($target->visibility !== null && $target->visibility !== Visibility::Public) {
            return [true, "{$written}, which isn't public."];
        }

        $declared = $target->originalName;
        if (!self::isTestMethod($test, $metadata, $target->attributes, $declared, $target->hasDocblock)) {
            return [true, "{$written}, which isn't a test."];
        }

        return match (true) {
            $declared !== $name => [false, "{$written}, but the test is named {$declared}()."],
            $own => null,
            str_starts_with($class, '\\') => [false, "{$written}, which has a leading backslash."],
            $class !== $metadata->originalName => [
                false,
                "{$written}, but the class is named {$metadata->originalName}.",
            ],
            $metadata->flags->contains(MetadataFlags::ABSTRACT) => [false, "{$written}, a test of an abstract class."],
            default => null,
        };
    }

    /**
     * Whether the method is a test for PHPUnit, by its name, its `#[Test]` attribute or its docblock.
     *
     * A docblock is only read on PHPUnit 10 and 11, and a method of another
     * class with a docblock may have a `@test` tag there, so it counts.
     *
     * @param list<AttributeMetadata> $attributes
     */
    private static function isTestMethod(
        TestClass $test,
        ClassLikeMetadata $class,
        array $attributes,
        string $name,
        bool $hasDocblock,
    ): bool {
        if (str_starts_with($name, 'test')) {
            return true;
        }

        foreach ($attributes as $attribute) {
            if (strtolower($attribute->name) === 'phpunit\\framework\\attributes\\test') {
                return true;
            }
        }

        $own = strtolower($class->name) === strtolower($test->class->name) ? $test->method($name) : null;
        if ($own !== null) {
            return $test->isTest($own);
        }

        return $hasDocblock && PHPUnitFeatures::readsAnnotations($test->codebase);
    }

    /**
     * The dependency as written, with `()` after a method name.
     */
    private static function written(string $class, string $name): string
    {
        return self::isMethodName($name) ? "{$class}::{$name}()" : "{$class}::{$name}";
    }

    /**
     * Whether the name is a PHP method name.
     */
    private static function isMethodName(string $name): bool
    {
        return preg_match('/^[A-Za-z_\x80-\xff][A-Za-z0-9_\x80-\xff]*$/', $name) === 1;
    }

    /**
     * Whether the class extends PHPUnit's `TestCase`.
     */
    private static function isTestCase(ClassLikeMetadata $class): bool
    {
        return in_array(self::TEST_CASE, array_map(strtolower(...), $class->parentClasses), strict: true);
    }

    /**
     * The class named by the dependency, or null when it doesn't exist.
     *
     * PHP's `class_exists()` accepts a leading backslash, so it's dropped
     * here. A name of one backslash is empty then.
     */
    private static function classLike(TestClass $test, string $class): ?ClassLikeMetadata
    {
        $lookup = ltrim($class, characters: '\\');

        return $lookup === '' ? null : $test->codebase->getClassLike($lookup);
    }
}
