<?php

declare(strict_types=1);

namespace MagoPHPUnit\Analyzer\TestClass\DataSets;

use Mago\Sdk\Analyzer\Metadata\MetadataFlags;
use Mago\Sdk\Analyzer\Metadata\MethodMetadataProjection;
use Mago\Sdk\Analyzer\Type;
use Mago\Sdk\SourceLocation;
use Mago\Sdk\Span;
use Mago\Sdk\Syntax\SourceFile;
use MagoPHPUnit\Analyzer\Support\Reporter;
use MagoPHPUnit\Analyzer\TestClass\TestClass;
use MagoPHPUnit\Internal\PHPUnitFeatures;
use MagoPHPUnit\Internal\Type\Types;
use WeakMap;

use function array_intersect;
use function array_key_exists;
use function array_map;
use function count;
use function stripos;
use function strtolower;

/**
 * Checks the data sets of each test's data providers and its closure providers.
 *
 * @internal
 *
 * @mago-expect lint:cyclomatic-complexity
 * @mago-expect lint:kan-defect
 * @mago-expect lint:too-many-methods
 */
final class DataProviderDataCheck
{
    /**
     * The provider problems reported in each file, keyed by code and offset.
     *
     * @var WeakMap<SourceFile, array<string, true>>|null
     */
    private static ?WeakMap $reported = null;

    /**
     * The names declared by the subclasses of each abstract test class, and whether each test and provider pair is unused.
     *
     * @var WeakMap<TestClass, array{array<string, true>|null, array<string, bool>}>|null
     */
    private static ?WeakMap $overrides = null;

    private function __construct() {}

    /**
     * Checks each test against the data sets of its providers and its closure providers.
     *
     * A provider can be in the test class, a parent class, a trait or another
     * class. While the test's file is analyzed, only the text and the types
     * of that file are known, so a provider in another file isn't checked.
     * After the analysis, OtherFileProviderCheck runs this check again with
     * every analyzed file known, and on the tests of the class's traits too.
     * An inherited test is checked against a provider declared in this class.
     */
    public static function check(TestClass $test): void
    {
        if (
            $test->project === null
            && stripos($test->text, needle: 'DataProvider') === false
            && InheritedTests::providerNames($test->text) === []
        ) {
            return;
        }

        [$uses, $providers, $tests] = self::uses($test);
        [$values, $uses] = self::typed($test, $providers, $uses);
        $sets = [];
        $stringKeys = [];
        $empty = [];
        $files = [];
        foreach ($values as $key => $found) {
            $file = $providers[$key][0]->file ?? '';
            $files[$key] = $file;
            // The trait of the provider, or of the test for a closure provider.
            $trait = Dependencies::traitOf(
                $test,
                ($providers[$key][1] ?? $providers[$key][2])->identifier->class ?? '',
            );
            $sets[$key] = self::outsideTrait(ProviderReturns::build($found), $trait);
            $stringKeys[$key] = array_map(static fn(Span $span): Span|SourceLocation => self::at(
                $test,
                $file,
                $span,
            ), ProviderReturns::stringKeys($found));
            $first = $found[0] ?? null;
            if ($first !== null && ProviderReturns::empty($found)) {
                $empty[$key] = [$providers[$key][1], self::at($test, $file, $first->span)];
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
        self::checkUses($test, $uses, $sets, $files, $stringKeys, $emptyKeys);
    }

    /**
     * The providers used by each test, and the tests for the empty check.
     *
     * The providers are keyed by lowercased class and name, or by file and
     * offset for a closure. Each has the location of its body, its method or
     * null for a closure, and the first test that uses it.
     *
     * @return array{
     *     list<array{MethodMetadataProjection, list<string>, list<bool|SourceLocation>, bool}>,
     *     array<string, array{SourceLocation, ?MethodMetadataProjection, MethodMetadataProjection}>,
     *     list<list<string>>,
     * }
     *
     * @mago-expect lint:halstead
     */
    private static function uses(TestClass $test): array
    {
        $providers = [];
        $uses = [];
        $tests = [];
        $abstract = $test->class->flags->contains(MetadataFlags::ABSTRACT);
        $methods = $test->project === null ? $test->methods() : $test->methodsWithTraits();
        foreach ($methods as $method) {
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

                // PHPUnit doesn't run an abstract class. A provider named without a class is looked
                // up in each concrete subclass, so a subclass that overrides it gives other data.
                if ($provider !== null && $unqualified && $abstract && self::isUnused($test, $method, $provider)) {
                    continue;
                }

                $body = $closure ?? self::declaration($test, $provider);
                if ($body === null) {
                    continue;
                }

                // A closure provider is keyed by the place of its body.
                $key = $provider === null
                    ? "{closure}@{$body->file}:{$body->span->start}"
                    : strtolower("{$provider->method->class}::{$provider->method->member}");
                $providers[$key] ??= [$body, $provider, $method];
                $keys[] = $key;
                $counts[] = $countsValues;
                $late = $late || $unqualified && $abstract;
            }

            $uses[] = [$method, $keys, $counts, false];
            // A provider in a file that isn't known may have data. A provider not found may
            // have data too. All providers must be known for the empty check.
            // PHPUnit doesn't run an abstract class. A provider named without a class is
            // looked up in the concrete subclass. It can be overridden there.
            if ($keys !== [] && !$late && EmptyProviders::knowsAll($test, $method, count($keys))) {
                $tests[] = $keys;
            }
        }

        [$inherited, $providers] = InheritedTests::uses($test, $providers);
        // An inherited test whose providers are all declared in this class gets the empty check too,
        // in a class that isn't abstract.
        foreach ($abstract ? [] : $inherited as [$method, $keys]) {
            if (!EmptyProviders::knowsAll($test, $method, count($keys))) {
                continue;
            }

            $tests[] = $keys;
        }

        return [[...$uses, ...$inherited], $providers, $tests];
    }

    /**
     * Whether no subclass of the abstract test class runs the test with the provider, cached for the class.
     */
    public static function isUnused(
        TestClass $test,
        MethodMetadataProjection $method,
        MethodMetadataProjection $provider,
    ): bool {
        $map = self::$overrides ?? new WeakMap();
        self::$overrides = $map;
        /** @var array{array<string, true>|null, array<string, bool>} $entry */
        $entry = $map[$test] ?? [null, []];
        $pair = strtolower(($method->name ?? '') . '::' . ($provider->name ?? ''));
        if (!array_key_exists($pair, $entry[1])) {
            $entry[0] ??= self::declaredBySubclasses($test);
            $entry[1][$pair] = self::isOverridden($test, $method, $provider, $entry[0]);
            $map[$test] = $entry;
        }

        return $entry[1][$pair];
    }

    /**
     * The lowercased names of the methods declared by the subclasses of the test class.
     *
     * @return array<string, true>
     */
    private static function declaredBySubclasses(TestClass $test): array
    {
        $names = [];
        foreach ($test->codebase->findMethods(
            descendantsOf: $test->class->name,
            fields: 0,
            declaredOnly: true,
        ) as $found) {
            if (strtolower($found->method->class) === strtolower($test->class->name)) {
                continue;
            }

            $names[strtolower($found->method->member)] = true;
        }

        return $names;
    }

    /**
     * Whether no subclass of the abstract test class runs the test with the provider.
     *
     * PHPUnit runs the test in each concrete subclass that doesn't override
     * the test, and looks the provider up there. While a subclass uses the
     * provider, its data sets are checked. An abstract subclass counts too,
     * so the provider is checked unless every subclass overrides the test or
     * the provider. A class without a known subclass is checked too. The
     * subclasses are found with searches that read no fields. They're only
     * run when a subclass declares a method with the test's or the
     * provider's name, so an override that comes from a trait of a subclass
     * isn't seen.
     *
     * @param array<string, true> $declared The lowercased names of the methods declared by the subclasses.
     */
    private static function isOverridden(
        TestClass $test,
        MethodMetadataProjection $method,
        MethodMetadataProjection $provider,
        array $declared,
    ): bool {
        if (
            !array_key_exists(strtolower($method->name ?? ''), $declared)
            && !array_key_exists(strtolower($provider->name ?? ''), $declared)
        ) {
            return false;
        }

        $codebase = $test->codebase;
        $own = strtolower($test->class->name);
        $runs = [];
        foreach ($codebase->findMethods(descendantsOf: $own, name: $method->name ?? '', fields: 0) as $found) {
            $runs[strtolower($found->method->class)] = strtolower($found->identifier->class ?? '');
        }

        $tested = strtolower($method->identifier->class ?? '');
        $declaring = strtolower($provider->identifier->class ?? '');
        $subclasses = 0;
        foreach ($codebase->findMethods(descendantsOf: $own, name: $provider->name ?? '', fields: 0) as $found) {
            $class = strtolower($found->method->class);
            if ($class === $own) {
                continue;
            }

            ++$subclasses;
            if (strtolower($found->identifier->class ?? '') === $declaring && ($runs[$class] ?? '') === $tested) {
                return false;
            }
        }

        return $subclasses !== 0;
    }

    /**
     * The location of the provider's declaration, or null when its file isn't known.
     *
     * A built-in method, such as `cases()` of an enum, has the span of its
     * class as its location. Its name has the same span, so it's skipped.
     */
    public static function declaration(TestClass $test, ?MethodMetadataProjection $provider): ?SourceLocation
    {
        $location = $provider?->location;
        $name = $provider?->nameLocation;
        $file = $location?->file;
        if (
            $location === null
            || $file === null
            || $name !== null && $name->span->start === $location->span->start
            || $test->fileAnalysis($file) === null
        ) {
            return null;
        }

        return $location;
    }

    /**
     * The span in the test's file, or the location in another file.
     */
    private static function at(TestClass $test, string $file, Span $span): Span|SourceLocation
    {
        return $file === $test->class->location->file ? $span : new SourceLocation($file, $span);
    }

    /**
     * Whether the provider problem with the code at the place isn't reported in the file yet.
     *
     * A provider in a trait or a parent class can be used by several test
     * classes of the file. A problem of the provider itself, such as being
     * empty, is reported once. The problem is recorded, so the next call for
     * it returns false. Recorded issues are all kept, and OtherFileProviderCheck
     * drops the repeated ones.
     */
    public static function firstReport(TestClass $test, string $code, Span|SourceLocation $where): bool
    {
        if ($test->reporter->recorded !== null) {
            return true;
        }

        $map = self::$reported ?? new WeakMap();
        self::$reported = $map;

        /** @var array<string, true> $file */
        $file = $map[$test->source] ?? [];
        $span = $where instanceof SourceLocation ? $where->span : $where;
        $key = "{$code}:{$span->start}";
        if (array_key_exists($key, $file)) {
            return false;
        }

        $file[$key] = true;
        $map[$test->source] = $file;

        return true;
    }

    /**
     * The typed values of each provider, and the uses with each `validateArgumentCount` flag resolved.
     *
     * @param array<string, array{SourceLocation, ?MethodMetadataProjection, MethodMetadataProjection}> $providers
     * @param list<array{MethodMetadataProjection, list<string>, list<bool|SourceLocation>, bool}> $uses
     * @return array{
     *     array<string, list<ReturnedValue>>,
     *     list<array{MethodMetadataProjection, list<string>, list<bool>, bool}>,
     * }
     */
    private static function typed(TestClass $test, array $providers, array $uses): array
    {
        // One query for each file fetches the types of the values of its providers and of its
        // `validateArgumentCount` flags left to the analysis.
        $values = [];
        $wanted = [];
        foreach ($providers as $key => [$body]) {
            $file = $body->file ?? '';
            $values[$key] = ProviderReturns::find($test->sourceOf($file)->contents ?? '', $body->span);
            foreach ($values[$key] as $value) {
                $wanted[$file][] = $value->span;
            }
        }

        $flags = [];
        foreach ($uses as [, , $counts]) {
            foreach ($counts as $count) {
                if (!$count instanceof SourceLocation) {
                    continue;
                }

                $flags[] = $count;
                $wanted[$count->file ?? ''][] = $count->span;
            }
        }

        $types = [];
        foreach ($wanted as $file => $spans) {
            $found = $test->fileAnalysis($file)?->getMultipleExpressionTypes($spans) ?? [];
            foreach ($spans as $index => $span) {
                $types["{$file}:{$span->start}:{$span->end}"] = $found[$index] ?? null;
            }
        }

        foreach ($values as $key => $found) {
            $file = $providers[$key][0]->file;
            foreach ($found as $index => $value) {
                $values[$key][$index] = $value->withType(
                    $types["{$file}:{$value->span->start}:{$value->span->end}"] ?? null,
                );
            }
        }

        $flagTypes = [];
        foreach ($flags as $flag) {
            $flagTypes[] = $types["{$flag->file}:{$flag->span->start}:{$flag->span->end}"] ?? null;
        }

        return [$values, self::resolveFlags($uses, $flagTypes)];
    }

    /**
     * The data sets, without those with an object of the trait that declares the provider.
     *
     * The types in a trait's code are inferred with `self` and `static` as
     * the trait. PHPUnit calls the provider on the class that uses the trait,
     * so such a type isn't the type of the value.
     *
     * @param list<DataSet> $sets
     * @return list<DataSet>
     */
    private static function outsideTrait(array $sets, ?string $trait): array
    {
        if ($trait === null) {
            return $sets;
        }

        $kept = [];
        foreach ($sets as $set) {
            if (Types::hasObjectOf($set->type, $trait)) {
                continue;
            }

            $kept[] = $set;
        }

        return $kept;
    }

    /**
     * Checks the data sets of each test against its parameters.
     *
     * @param list<array{MethodMetadataProjection, list<string>, list<bool>, bool}> $uses
     * @param array<string, list<DataSet>> $sets The data sets of each provider.
     * @param array<string, string> $files The file of each provider.
     * @param array<string, array<array-key, Span|SourceLocation>> $stringKeys The string keys of each provider.
     * @param list<string> $emptyKeys The providers with a reported empty key.
     *
     * @mago-expect lint:excessive-parameter-list
     */
    private static function checkUses(
        TestClass $test,
        array $uses,
        array $sets,
        array $files,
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
        foreach ($uses as [$method, $keys, $counts, $inherited]) {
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
                // The dependency results of an inherited test aren't matched with its data here.
                if ($inherited) {
                    DataSetCheck::report(
                        $test,
                        $method,
                        $sets[$key] ?? [],
                        $named,
                        InheritedTests::dependencies($test, $method),
                        countsValues: $warns && $countsValues,
                        file: $files[$key] ?? '',
                    );
                    continue;
                }

                DataSetCheck::checkSets(
                    $test,
                    $method,
                    $sets[$key] ?? [],
                    $named,
                    countsValues: $warns && $countsValues,
                    file: $files[$key] ?? '',
                );
            }
        }
    }

    /**
     * Reports providers with a data set key `''` that is always given.
     *
     * @param array<string, array<array-key, Span|SourceLocation>> $stringKeys The string keys of each provider.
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
     * @param list<string> $keys The keys of the test's known providers, in order.
     * @param array<string, array<array-key, Span|SourceLocation>> $stringKeys The string keys of each provider.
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
     * The uses with each `validateArgumentCount` location replaced by whether its value is `true`.
     *
     * @param list<array{MethodMetadataProjection, list<string>, list<bool|SourceLocation>, bool}> $uses
     * @param list<?Type> $types The type of each location, in the order of the uses.
     * @return list<array{MethodMetadataProjection, list<string>, list<bool>, bool}>
     */
    private static function resolveFlags(array $uses, array $types): array
    {
        // A flag with an unknown value is treated as off. The warning isn't reported in that case.
        $next = 0;
        $resolved = [];
        foreach ($uses as [$method, $keys, $counts, $inherited]) {
            $flags = [];
            foreach ($counts as $count) {
                $flags[] = $count instanceof SourceLocation
                    ? ($types[$next++] ?? null)?->getLiteralBool() === true
                    : $count;
            }

            $resolved[] = [$method, $keys, $flags, $inherited];
        }

        return $resolved;
    }
}
