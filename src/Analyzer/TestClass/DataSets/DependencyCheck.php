<?php

declare(strict_types=1);

namespace MagoPHPUnit\Analyzer\TestClass\DataSets;

use Mago\Sdk\Analyzer\Metadata\MetadataFlags;
use Mago\Sdk\Analyzer\Metadata\MethodMetadataProjection;
use Mago\Sdk\Analyzer\Metadata\ParameterMetadata;
use Mago\Sdk\Analyzer\Type;
use Mago\Sdk\Analyzer\TypeComparison;
use Mago\Sdk\SourceLocation;
use Mago\Sdk\Span;
use MagoPHPUnit\Analyzer\Support\KnownHierarchy;
use MagoPHPUnit\Analyzer\Support\Reporter;
use MagoPHPUnit\Analyzer\TestClass\TestClass;
use MagoPHPUnit\Internal\Type\Comparisons;
use MagoPHPUnit\Internal\Type\GenericParts;
use MagoPHPUnit\Internal\Type\TypeText;
use WeakMap;

use function array_key_exists;
use function count;
use function stripos;
use function strtolower;

/**
 * Reports a dependency whose result doesn't fit the test's parameter.
 *
 * PHPUnit passes the result of each dependency after the test's data, and
 * its test runner uses strict types. The test errors out with a `TypeError`
 * when a result doesn't fit its parameter. The result has the native return
 * type of the test it comes from. A result that only breaks the parameter's
 * docblock type is a warning, since PHP doesn't check docblock types.
 *
 * @internal
 *
 * @mago-expect lint:cyclomatic-complexity
 * @mago-expect lint:kan-defect
 */
final class DependencyCheck
{
    public const CODE = 'dependency-mismatch';

    /**
     * The reported dependencies of each class, keyed by test, position and
     * parameter. A test is checked once per data provider and per number of
     * values in its data sets.
     *
     * @var WeakMap<TestClass, array<string, true>>|null
     */
    private static ?WeakMap $reported = null;

    /**
     * Whether each class passes its own arguments to its tests.
     *
     * @var WeakMap<TestClass, bool>|null
     */
    private static ?WeakMap $ownArguments = null;

    private function __construct() {}

    /**
     * Checks the results passed to each test of the class that doesn't get data.
     *
     * The results of a test with data are checked with its data sets.
     */
    public static function check(TestClass $test): void
    {
        // The text has the `@depends` tags and the names of the `Depends*` attributes.
        if (stripos($test->text, needle: 'depends') === false) {
            return;
        }

        foreach ($test->methods() as $method) {
            if (!$test->isTest($method)) {
                continue;
            }

            $passed = Dependencies::passed($test, $method);
            if ($passed !== null && $passed !== [] && !TestWithSets::givesData($test, $method)) {
                self::checkResults($test, $method, $passed, 0);
            }
        }
    }

    /**
     * Checks the results passed to a test after the given number of values.
     *
     * A test runs with the arguments of `invokeTestMethod()` on PHPUnit 12.5
     * and later. A class that overrides it isn't checked.
     *
     * @param non-empty-list<array{string, ?Type, Span|SourceLocation, 'null'|'exception'|null}> $passed
     * @param int $after The number of data values before the results.
     *
     * @mago-expect lint:halstead
     */
    public static function checkResults(
        TestClass $test,
        MethodMetadataProjection $method,
        array $passed,
        int $after,
    ): void {
        $own = self::$ownArguments ?? new WeakMap();
        self::$ownArguments = $own;
        $own[$test] ??= self::passesOwnArguments($test);
        if ($own[$test]) {
            return;
        }

        // A result that may fit isn't reported. That includes the null passed by a test that expects an exception.
        // A result rejected by the native type isn't reported again for the docblock type.
        $comparisons = [];
        $pending = [];
        // In a test from a trait, `static` in a docblock type is the trait.
        $trait = Dependencies::traitOf($test, $method->identifier->class ?? '');
        foreach (self::parameters($method, $after, $passed) as $position => $parameter) {
            [, $type, , $null] = $passed[$position];
            $types = DataSetMatch::types($parameter, $trait);
            if ($type === null || $types === null) {
                continue;
            }

            [$native, $docblock] = $types;
            // Mago compares a generic object or a closure with a generic or callable type more strictly than PHP runs it.
            $docblock = $docblock !== null && GenericParts::in($type) && GenericParts::in($docblock) ? null : $docblock;
            $result = $null === 'exception' ? Type::union($type, Type::null()) : $type;
            $expected = [];
            foreach (['native' => $native, 'docblock' => $docblock] as $source => $parameterType) {
                // A class whose parents aren't all known may still fit.
                if ($parameterType === null || !KnownHierarchy::isComplete($test->codebase, $type, $parameterType)) {
                    continue;
                }

                $expected[$source] = [$parameterType, count($comparisons)];
                $comparisons[] = TypeComparison::containedBy($type, $parameterType);
                $comparisons[] = TypeComparison::canBeIdentical($result, $parameterType);
            }

            if ($expected !== []) {
                $pending[] = [$position, $parameter->name, $type, $expected];
            }
        }

        // Each type has two answers in a row. The first is contained by, and the second is can be identical.
        $answers = $comparisons === []
            ? []
            : (new Comparisons($test->context->types, $test->codebase))->multiple($comparisons);
        $map = self::$reported ?? new WeakMap();
        self::$reported = $map;

        /** @var array<string, true> $reported */
        $reported = $map[$test] ?? [];
        $name = $method->originalName ?? $method->name ?? '';
        foreach ($pending as [$position, $parameter, $type, $expected]) {
            $key = "{$name}:{$position}:{$parameter}";
            foreach ($expected as $source => [$parameterType, $at]) {
                if (($answers[$at] ?? true) || ($answers[$at + 1] ?? true) || array_key_exists($key, $reported)) {
                    continue;
                }

                $reported[$key] = true;
                self::report(
                    $test,
                    $passed[$position],
                    $type,
                    $parameter,
                    $name,
                    $parameterType,
                    $source === 'docblock',
                );
            }
        }

        $map[$test] = $reported;
    }

    /**
     * Reports a result that doesn't fit its parameter's native type, or a warning when only the docblock type rejects it.
     *
     * @param array{string, ?Type, Span|SourceLocation, 'null'|'exception'|null} $result
     *
     * @mago-expect lint:excessive-parameter-list
     * @mago-expect lint:no-boolean-flag-parameter
     */
    private static function report(
        TestClass $test,
        array $result,
        Type $type,
        string $parameter,
        string $name,
        Type $expected,
        bool $docblock,
    ): void {
        [$target, , $where, $null] = $result;
        $given = $null === 'null'
            ? "PHPUnit passes null for `{$target}`"
            : "`{$target}` returns `" . TypeText::value($type) . '`';
        $message = $docblock
            ? "{$given}, but the docblock type of {$parameter} of {$name}() is `" . TypeText::of($expected) . '`.'
            : "{$given}, but {$parameter} of {$name}() takes `" . TypeText::of($expected) . '`.';
        if ($docblock) {
            $test->reporter->warning(self::CODE, Reporter::issue(
                $message,
                $where,
                "PHP doesn't check the docblock types of {$name}(), so the test runs. Fix the return type or the "
                . 'docblock type.',
            ));

            return;
        }

        $test->reporter->error(self::CODE, Reporter::issue(
            $message,
            $where,
            'PHPUnit passes the result of each dependency to the test after its data, so the test errors out with a '
            . '`TypeError`.',
        ));
    }

    /**
     * The parameter filled by each result, keyed by the result's position.
     *
     * A variadic parameter takes the results after the other parameters. A
     * result past the parameters isn't checked.
     *
     * @param list<mixed> $passed
     *
     * @return array<int, ParameterMetadata>
     */
    private static function parameters(MethodMetadataProjection $method, int $after, array $passed): array
    {
        $parameters = $method->parameters ?? [];
        $last = $parameters[count($parameters) - 1] ?? null;
        $variadic = $last !== null && $last->flags->contains(MetadataFlags::VARIADIC) ? $last : null;
        $found = [];
        foreach ($passed as $position => $_) {
            $index = $after + $position;
            $parameter =
                $variadic !== null && $index >= (count($parameters) - 1) ? $variadic : $parameters[$index] ?? null;
            if ($parameter === null) {
                break;
            }

            $found[$position] = $parameter;
        }

        return $found;
    }

    /**
     * Whether the class or a parent other than `TestCase` overrides `invokeTestMethod()`.
     *
     * The test may get other arguments then.
     * PHPUnit 12.5 and later call the test through `invokeTestMethod()`.
     * Earlier versions don't have it.
     */
    private static function passesOwnArguments(TestClass $test): bool
    {
        $codebase = $test->codebase;
        $declaring = $codebase->getDeclaringMethod($test->class->name, 'invokeTestMethod')?->identifier->class;

        return (
            $declaring !== null
            && strtolower($declaring) !== 'phpunit\framework\testcase'
            && $codebase->methodExists('PHPUnit\Framework\TestCase', method: 'invokeTestMethod')
        );
    }
}
