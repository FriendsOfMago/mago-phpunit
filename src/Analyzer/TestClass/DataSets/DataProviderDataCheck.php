<?php

declare(strict_types=1);

namespace MagoPHPUnit\Analyzer\TestClass\DataSets;

use Mago\Sdk\Analyzer\Metadata\MetadataFlags;
use Mago\Sdk\Analyzer\Metadata\MethodMetadataProjection;
use Mago\Sdk\Analyzer\Type;
use Mago\Sdk\Span;
use Mago\Sdk\Syntax\SourceFile;
use MagoPHPUnit\Analyzer\Support\Reporter;
use MagoPHPUnit\Analyzer\TestClass\TestClass;
use MagoPHPUnit\Internal\PHPUnitFeatures;
use WeakMap;

use function array_intersect;
use function array_key_exists;
use function array_slice;
use function count;
use function stripos;
use function strtolower;

/**
 * Checks the data sets of each test's data providers in the test's file and its closure providers.
 *
 * @internal
 *
 * @mago-expect lint:cyclomatic-complexity
 * @mago-expect lint:kan-defect
 */
final class DataProviderDataCheck
{
    /**
     * The provider problems reported in each file, keyed by code and offset.
     *
     * @var WeakMap<SourceFile, array<string, true>>|null
     */
    private static ?WeakMap $reported = null;

    private function __construct() {}

    /**
     * Checks each test against the data sets of its providers in the test's file and its closure providers.
     *
     * A provider can be in the test class, a parent class, a trait or another
     * class. Only the text of the test's file is read, so a provider in
     * another file isn't checked.
     */
    public static function check(TestClass $test): void
    {
        if (stripos($test->text, needle: 'DataProvider') === false) {
            return;
        }

        [$uses, $providers, $tests] = self::uses($test);
        [$values, $uses] = self::typed($test, $providers, $uses);
        $sets = [];
        $stringKeys = [];
        $empty = [];
        foreach ($values as $key => $found) {
            $sets[$key] = ProviderReturns::build($found);
            $stringKeys[$key] = ProviderReturns::stringKeys($found);
            $first = $found[0] ?? null;
            if ($first !== null && ProviderReturns::empty($found)) {
                $empty[$key] = [$providers[$key][1] ?? null, $first->span];
            }
        }

        // A provider returning only empty arrays is invalid when the test's other
        // providers also lack data. PHPUnit 10 and later merge the providers' data sets.
        // PHPUnit fails the test when the merged sets are empty, unless `skipWhenEmpty`
        // is set on a provider. This matches phpstan-phpunit's `EmptyDataProviderRule`,
        // plus merged providers and `skipWhenEmpty`.
        EmptyProviders::report($test, $tests, $empty);

        $emptyKeys = PHPUnitFeatures::rejectsEmptyDataSetKeys($test->codebase)
            ? self::reportEmptyKeys($test, $stringKeys)
            : [];
        self::checkUses($test, $uses, $sets, $stringKeys, $emptyKeys);
    }

    /**
     * The providers used by each test, and the tests for the empty check.
     *
     * The providers are keyed by lowercased class and name, or by offset for
     * a closure.
     *
     * @return array{
     *     list<array{MethodMetadataProjection, list<string>, list<bool|Span>}>,
     *     array<string, array{Span, ?MethodMetadataProjection}>,
     *     list<list<string>>,
     * }
     */
    private static function uses(TestClass $test): array
    {
        $providers = [];
        $uses = [];
        $tests = [];
        $abstract = $test->class->flags->contains(MetadataFlags::ABSTRACT);
        foreach ($test->methods() as $method) {
            if (!$test->isTest($method)) {
                continue;
            }

            $keys = [];
            $counts = [];
            $late = false;
            foreach (TestProviders::of($test, $method) as [
                $class,
                $name,
                $closure,
                $countsValues,
                $unqualified,
                $callable,
            ]) {
                $provider = $closure === null
                    ? DataProviderCheck::provider($test, $class ?? $test->class->name, $name)
                    : null;
                // PHPUnit stops the test before it reads the data of a provider it can't call.
                if (
                    $provider !== null
                    && !CallableProviders::canBeCalled($test, $provider, $callable, $unqualified && $abstract)
                ) {
                    continue;
                }

                $span = $closure ?? self::declaration($test, $provider);
                if ($span === null) {
                    continue;
                }

                // A closure provider is keyed by the offset of its span.
                $key = $provider === null
                    ? "{closure}@{$span->start}"
                    : strtolower("{$provider->method->class}::{$provider->method->member}");
                $providers[$key] ??= [$span, $provider];
                $keys[] = $key;
                $counts[] = $countsValues;
                $late = $late || $unqualified && $abstract;
            }

            $uses[] = [$method, $keys, $counts];
            // A provider in another file may have data. A provider not found here may
            // have data too. All providers must be in this file for the empty check.
            // PHPUnit doesn't run an abstract class. A provider named without a class is
            // looked up in the concrete subclass. It can be overridden there.
            if ($keys !== [] && !$late && EmptyProviders::knowsAll($test, $method, count($keys))) {
                $tests[] = $keys;
            }
        }

        return [$uses, $providers, $tests];
    }

    /**
     * The span of the provider's declaration in the test's file, or null.
     *
     * A built-in method, such as `cases()` of an enum, has the span of its
     * class as its location. Its name has the same span, so it's skipped.
     */
    private static function declaration(TestClass $test, ?MethodMetadataProjection $provider): ?Span
    {
        $location = $provider?->location;
        $name = $provider?->nameLocation;
        if (
            $location === null
            || !$test->inFile($location)
            || $name !== null && $name->span->start === $location->span->start
        ) {
            return null;
        }

        return $location->span;
    }

    /**
     * Whether the provider problem with the code at the span isn't reported in the file yet.
     *
     * A provider in a trait or a parent class can be used by several test
     * classes of the file. A problem of the provider itself, such as being
     * empty, is reported once. The problem is recorded, so the next call for
     * it returns false.
     */
    public static function firstReport(TestClass $test, string $code, Span $where): bool
    {
        $map = self::$reported ?? new WeakMap();
        self::$reported = $map;

        /** @var array<string, true> $file */
        $file = $map[$test->context->source] ?? [];
        $key = "{$code}:{$where->start}";
        if (array_key_exists($key, $file)) {
            return false;
        }

        $file[$key] = true;
        $map[$test->context->source] = $file;

        return true;
    }

    /**
     * The typed values of each provider, and the uses with each `validateArgumentCount` flag resolved.
     *
     * @param array<string, array{Span, ?MethodMetadataProjection}> $providers
     * @param list<array{MethodMetadataProjection, list<string>, list<bool|Span>}> $uses
     * @return array{
     *     array<string, list<ReturnedValue>>,
     *     list<array{MethodMetadataProjection, list<string>, list<bool>}>,
     * }
     */
    private static function typed(TestClass $test, array $providers, array $uses): array
    {
        // One query fetches the types of every provider's values.
        $values = [];
        $spans = [];
        foreach ($providers as $key => [$span]) {
            $values[$key] = ProviderReturns::find($test->contents, $span);
            foreach ($values[$key] as $value) {
                $spans[] = $value->span;
            }
        }

        // The `validateArgumentCount` flags left to the analysis are put last
        // in the query.
        $flags = [];
        foreach ($uses as [, , $counts]) {
            foreach ($counts as $count) {
                if (!$count instanceof Span) {
                    continue;
                }

                $flags[] = $count;
            }
        }

        $wanted = [...$spans, ...$flags];
        $types = $wanted === [] ? [] : $test->context->analysis->getMultipleExpressionTypes($wanted);
        $next = 0;
        foreach ($values as $key => $found) {
            foreach ($found as $index => $value) {
                $values[$key][$index] = $value->withType($types[$next++] ?? null);
            }
        }

        return [$values, self::resolveFlags($uses, array_slice($types, count($spans)))];
    }

    /**
     * Checks the data sets of each test against its parameters.
     *
     * @param list<array{MethodMetadataProjection, list<string>, list<bool>}> $uses
     * @param array<string, list<DataSet>> $sets The data sets of each provider.
     * @param array<string, array<array-key, Span>> $stringKeys The string keys of each provider.
     * @param list<string> $emptyKeys The providers with a reported empty key.
     */
    private static function checkUses(
        TestClass $test,
        array $uses,
        array $sets,
        array $stringKeys,
        array $emptyKeys,
    ): void {
        $named = PHPUnitFeatures::namedDataSetKeys($test->codebase);
        $warns = PHPUnitFeatures::warnsAboutDataSetShape($test->codebase);
        // PHPUnit passes each data set to the test as arguments in order. PHPUnit 11 and later pass
        // string-keyed values by parameter name. Dependency results are passed after the data. A
        // value rejected by a native parameter type causes an error. A missing value causes an
        // error too. A value given twice also causes an error. A key that isn't a parameter name
        // causes an error. A value rejected only by a docblock type is a warning, since PHP doesn't
        // check it.
        foreach ($uses as [$method, $keys, $counts]) {
            // PHPUnit stops the test at an empty key, so its sets aren't checked.
            if (array_intersect($keys, $emptyKeys) !== [] || self::reportDuplicateKey($test, $keys, $stringKeys)) {
                continue;
            }

            // A provider named twice by the test, such as by `#[DataProvider]` and by a callable, is
            // checked once. Its extra values are counted when one of the names counts them.
            $checks = [];
            foreach ($keys as $index => $key) {
                $checks[$key] = ($checks[$key] ?? false) || $counts[$index];
            }

            foreach ($checks as $key => $countsValues) {
                DataSetCheck::checkSets(
                    $test,
                    $method,
                    $sets[$key] ?? [],
                    $named,
                    countsValues: $warns && $countsValues,
                );
            }
        }
    }

    /**
     * Reports providers with a data set key `''` that is always given.
     *
     * @param array<string, array<array-key, Span>> $stringKeys The string keys of each provider.
     * @return list<string> The keys of the reported providers.
     */
    private static function reportEmptyKeys(TestClass $test, array $stringKeys): array
    {
        // PHPUnit 13 stops each test of such a provider.
        $found = [];
        foreach ($stringKeys as $key => $given) {
            $where = $given[''] ?? null;
            if ($where === null) {
                continue;
            }

            $found[] = $key;
            if (!self::firstReport($test, DataProviderCheck::CODE, $where)) {
                continue;
            }

            $test->reporter->error(DataProviderCheck::CODE, Reporter::issue(
                "The data set key '' is an empty string.",
                $where,
                'PHPUnit 13 stops the test when a data set has an empty string as its key. Give the data set a '
                . 'name, or leave the key out.',
            ));
        }

        return $found;
    }

    /**
     * Reports the first string key given twice by a test's providers.
     *
     * @param list<string> $keys The keys of the test's providers in the file, in order.
     * @param array<string, array<array-key, Span>> $stringKeys The string keys of each provider.
     * @return bool Whether a duplicate was reported.
     */
    private static function reportDuplicateKey(TestClass $test, array $keys, array $stringKeys): bool
    {
        // PHPUnit merges the data sets of a test's providers. PHPUnit stops the test at a repeated
        // string key. Keys from one provider aren't compared with each other here. Its `yield`
        // statements can be on different branches.
        $seen = [];
        foreach ($keys as $key) {
            $given = $stringKeys[$key] ?? [];
            foreach ($given as $setKey => $where) {
                if (!array_key_exists($setKey, $seen)) {
                    continue;
                }

                $test->reporter->error(DataProviderCheck::CODE, Reporter::issue(
                    "The data set key '{$setKey}' is already used by another data provider of the test.",
                    $where,
                    'PHPUnit stops the test when two data sets have the same string key. Give each data set its '
                    . 'own key.',
                ));

                return true;
            }

            $seen += $given;
        }

        return false;
    }

    /**
     * The uses with each `validateArgumentCount` span replaced by whether its value is `true`.
     *
     * @param list<array{MethodMetadataProjection, list<string>, list<bool|Span>}> $uses
     * @param list<?Type> $types The type of each span, in the order of the uses.
     * @return list<array{MethodMetadataProjection, list<string>, list<bool>}>
     */
    private static function resolveFlags(array $uses, array $types): array
    {
        // A flag with an unknown value is treated as off. The warning isn't reported in that case.
        $next = 0;
        $resolved = [];
        foreach ($uses as [$method, $keys, $counts]) {
            $flags = [];
            foreach ($counts as $count) {
                $flags[] = $count instanceof Span ? ($types[$next++] ?? null)?->getLiteralBool() === true : $count;
            }

            $resolved[] = [$method, $keys, $flags];
        }

        return $resolved;
    }
}
