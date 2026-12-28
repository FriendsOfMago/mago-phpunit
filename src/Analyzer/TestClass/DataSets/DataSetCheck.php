<?php

declare(strict_types=1);

namespace MagoPHPUnit\Analyzer\TestClass\DataSets;

use Mago\Sdk\Analyzer\Metadata\MethodMetadataProjection;
use Mago\Sdk\SourceLocation;
use Mago\Sdk\Span;
use MagoPHPUnit\Analyzer\Support\Reporter;
use MagoPHPUnit\Analyzer\TestClass\TestClass;
use MagoPHPUnit\Internal\Type\Comparisons;

use function array_key_exists;
use function count;

/**
 * Reports the data sets of a test, from its data providers or its `#[TestWith*]` sets, that don't fit its parameters.
 *
 * @internal
 *
 * @mago-expect lint:cyclomatic-complexity
 */
final class DataSetCheck
{
    public const CODE = 'data-provider-mismatch';

    private function __construct() {}

    /**
     * Reports the data sets that don't fit the test's parameters.
     *
     * A data set in another file than the test is reported in its own file,
     * and the message names the test with its class.
     *
     * @param list<DataSet> $sets
     * @param bool $countsValues Whether to report sets with more values than parameters.
     * @param string $file The file of the data sets. The test's file is given as `''` too.
     *
     * @mago-expect lint:excessive-parameter-list
     */
    public static function checkSets(
        TestClass $test,
        MethodMetadataProjection $method,
        array $sets,
        bool $named,
        bool $countsValues,
        string $file = '',
    ): void {
        $passed = Dependencies::passed($test, $method);
        $dependencies = $passed === null ? null : count($passed);
        // PHPUnit stops the test at a data set that isn't an array, so the dependencies aren't checked then.
        if ($passed !== null && $passed !== [] && DataSetMatch::notArray($sets) === null) {
            foreach (DataSetMatch::valueCounts($sets, $named) as $count) {
                DependencyCheck::checkResults($test, $method, $passed, $count);
            }
        }

        self::report($test, $method, $sets, $named, $dependencies, $countsValues, $file);
    }

    /**
     * Reports the data sets that don't fit the test's parameters, without checking the dependency results.
     *
     * @param list<DataSet> $sets
     * @param ?int $dependencies How many results of other tests come after the data, or null when it isn't known.
     * @param bool $countsValues Whether to report sets with more values than parameters.
     * @param string $file The file of the data sets. The test's file is given as `''` too.
     *
     * @mago-expect lint:excessive-parameter-list
     */
    public static function report(
        TestClass $test,
        MethodMetadataProjection $method,
        array $sets,
        bool $named,
        ?int $dependencies,
        bool $countsValues,
        string $file = '',
    ): void {
        $elsewhere = $file !== '' && $file !== $test->class->location->file;
        $name =
            ($elsewhere ? "{$test->class->originalName}::" : '')
            . ($method->originalName ?? $method->name ?? '')
            . '()';
        $trait = Dependencies::traitOf($test, $method->identifier->class ?? '');
        foreach (self::problems(
            new Comparisons($test->context->types, $test->codebase),
            $method,
            $name,
            $sets,
            $named,
            $dependencies,
            $countsValues,
            $trait,
        ) as [
            $error,
            $message,
            $where,
            $help,
        ]) {
            $issue = Reporter::issue($message, $elsewhere ? new SourceLocation($file, $where) : $where, $help);
            if ($error !== null) {
                $test->reporter->error($error, $issue);
                continue;
            }

            $test->reporter->warning(self::CODE, $issue);
        }
    }

    /**
     * The problems of the data sets that don't fit the test's parameters.
     *
     * Each problem has the code of its error, or null for a warning, its
     * message, its span and its help text.
     *
     * @param string $name The test as it's named in the messages, such as `testSum()`.
     * @param list<DataSet> $sets
     * @param ?int $dependencies How many results of other tests come after the data, or null when it isn't known.
     * @param bool $countsValues Whether to report sets with more values than parameters.
     * @param ?string $trait The trait that declares the test, or null.
     * @return list<array{?string, string, Span, string}>
     *
     * @mago-expect lint:excessive-parameter-list
     * @mago-expect lint:no-boolean-flag-parameter
     */
    private static function problems(
        Comparisons $types,
        MethodMetadataProjection $method,
        string $name,
        array $sets,
        bool $named,
        ?int $dependencies,
        bool $countsValues,
        ?string $trait,
    ): array {
        // PHPUnit stops the test at a data set that isn't an array. The other sets aren't checked
        // in that case.
        $notArray = DataSetMatch::notArray($sets);
        if ($notArray !== null) {
            [$label, $where] = $notArray;

            return [[
                DataProviderCheck::CODE,
                "Data set {$label} isn't an array.",
                $where,
                "PHPUnit stops {$name} when one of its data sets isn't an array. Put the values of the data set in "
                    . 'an array.',
            ]];
        }

        $found = [];
        $reported = [];
        foreach (DataSetMatch::problems($types, $method, $sets, $named, $dependencies, $trait) as [
            $label,
            $problem,
            $where,
            $docblock,
        ]) {
            if ($docblock) {
                $found[] = [
                    null,
                    "Data set {$label} {$problem}",
                    $where,
                    "PHP doesn't check the docblock types of {$name}, so the test runs. Fix the value or the docblock "
                        . 'type.',
                ];
                continue;
            }

            $found[] = [
                self::CODE,
                "Data set {$label} {$problem}",
                $where,
                "PHPUnit passes each data set to {$name} as its arguments, so the test errors out.",
            ];
            $reported[$label] = true;
        }

        // A set with an error already has a value that doesn't fit, so the
        // warning about its value count is left out.
        $parameters = count($method->parameters ?? []);
        foreach ($countsValues ? DataSetMatch::extraValues($method, $sets) : [] as [$label, $count, $where]) {
            if (array_key_exists($label, $reported)) {
                continue;
            }

            $found[] = [
                null,
                "Data set {$label} has {$count} values, but {$name} only takes {$parameters}.",
                $where,
                'PHPUnit warns about a data set with more values than the test has parameters.',
            ];
        }

        return $found;
    }
}
