<?php

declare(strict_types=1);

namespace MagoPHPUnit\Analyzer\TestClass\DataSets;

use Mago\Sdk\Analyzer\Metadata\MetadataFlags;
use Mago\Sdk\Analyzer\Metadata\MethodMetadataProjection;
use Mago\Sdk\Analyzer\Type\Visibility;
use Mago\Sdk\SourceLocation;
use MagoPHPUnit\Analyzer\Support\Reporter;
use MagoPHPUnit\Analyzer\TestClass\PHPUnitAttributes;
use MagoPHPUnit\Analyzer\TestClass\TestClass;
use MagoPHPUnit\Internal\Declaration\ClassFacts;

use function array_key_exists;
use function count;
use function in_array;
use function preg_match;
use function preg_match_all;
use function preg_quote;
use function strtolower;

use const PREG_SET_ORDER;

/**
 * Finds the inherited tests that may be run with a provider declared in the class.
 *
 * PHPUnit looks up a provider named by `#[DataProvider]` in the class the
 * test is run in. A subclass can declare a provider for a test of its parent
 * class or of a trait. Only a public static method whose name isn't mentioned anywhere else
 * in the class, apart from a `parent::` call, is taken as such a provider.
 * That's checked in the class text first, so most classes don't cost a query.
 *
 * @internal
 *
 * @mago-expect lint:cyclomatic-complexity
 * @mago-expect lint:kan-defect
 */
final class InheritedTests
{
    /**
     * The static methods that aren't providers.
     */
    private const NOT_PROVIDERS = ['setupbeforeclass', 'teardownafterclass'];

    /**
     * The static methods declared in the text, with the modifiers before and after `static`.
     */
    private const STATIC_METHOD = '/\b((?:(?:public|protected|private|final|abstract)\s+)*)static\s+((?:(?:public|protected|private|final)\s+)*)function\s+&?\s*(\w+)\s*\(/i';

    /**
     * The class text of the last call to providerNames(), and its answer.
     *
     * providerNames() is called three times in a row with the same class text.
     *
     * @var array{string, list<string>}|null
     */
    private static ?array $last = null;

    private function __construct() {}

    /**
     * The lowercased names of the public static methods declared in the text and not mentioned anywhere else in it.
     *
     * A call to the parent's method of the same name, such as
     * `parent::provideCases()` in an override, doesn't count as a mention.
     *
     * @return list<string>
     */
    public static function providerNames(string $text): array
    {
        $last = self::$last;
        if ($last !== null && $last[0] === $text) {
            return $last[1];
        }

        $declared = [];
        preg_match_all(self::STATIC_METHOD, $text, $declared, PREG_SET_ORDER);
        $names = [];
        foreach ($declared as [, $before, $after, $name]) {
            // A method without `protected` or `private` is public. A variable of the same name isn't a mention.
            $lower = strtolower($name);
            if (
                preg_match('/\b(?:protected|private)\b/i', $before . $after) === 1
                || in_array($lower, self::NOT_PROVIDERS, strict: true)
                || preg_match_all('/(?<!parent::)(?<!\$)\b' . preg_quote($name, delimiter: '/') . '\b/i', $text) !== 1
            ) {
                continue;
            }

            $names[] = $lower;
        }

        self::$last = [$text, $names];

        return $names;
    }

    /**
     * The inherited tests with a `#[DataProvider]` attribute that names one of the class's candidate providers.
     *
     * @return list<MethodMetadataProjection>
     */
    private static function of(TestClass $test): array
    {
        $names = self::providerNames($test->text);
        if ($names === []) {
            return [];
        }

        $class = strtolower($test->class->name);
        $found = [];
        foreach ($test->codebase->findMethods(
            class: $test->class->name,
            withAnyAttribute: [PHPUnitAttributes::NAMESPACE . 'DataProvider'],
            fields: ClassFacts::METHOD_FIELDS,
        ) as $method) {
            if (
                strtolower($method->identifier->class ?? '') === $class
                || !$test->isTest($method)
                || !self::namesOneOf($method, $names)
                || $test->hidesTraitMethod($method->name ?? '')
            ) {
                continue;
            }

            $found[] = $method;
        }

        return $found;
    }

    /**
     * Whether a `#[DataProvider]` attribute of the test names one of the given methods.
     *
     * @param list<string> $names
     */
    private static function namesOneOf(MethodMetadataProjection $method, array $names): bool
    {
        foreach (PHPUnitAttributes::of($method, name: 'DataProvider') as $attribute) {
            $name = PHPUnitAttributes::string($attribute, index: 0, name: 'methodName');
            if ($name !== null && in_array(strtolower($name), $names, strict: true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * The uses of the inherited tests with a provider declared in this class, and the providers with those of the inherited tests added.
     *
     * @param array<string, array{SourceLocation, ?MethodMetadataProjection, MethodMetadataProjection}> $providers
     *   The providers keyed by lowercased class and name.
     * @return array{
     *     list<array{MethodMetadataProjection, list<string>, list<bool|SourceLocation>, bool}>,
     *     array<string, array{SourceLocation, ?MethodMetadataProjection, MethodMetadataProjection}>,
     * }
     */
    public static function uses(TestClass $test, array $providers): array
    {
        $uses = [];
        foreach (self::of($test) as $method) {
            $keys = [];
            $counts = [];
            foreach (self::providers($test, $method) as [$key, $body, $provider, $countsValues]) {
                $providers[$key] ??= [$body, $provider, $method];
                $keys[] = $key;
                $counts[] = $countsValues;
            }

            if ($keys !== []) {
                $uses[] = [$method, $keys, $counts, true];
            }
        }

        return [$uses, $providers];
    }

    /**
     * How many results of other tests come after the data of an inherited test, or null when it isn't known.
     *
     * A dependency of a test in another file isn't followed, since its
     * attributes are in that file's text.
     */
    public static function dependencies(TestClass $test, MethodMetadataProjection $method): ?int
    {
        if (!$test->inFile($method->location)) {
            foreach ($method->attributes ?? [] as $attribute) {
                if (array_key_exists(PHPUnitAttributes::shortName($attribute->name) ?? '', Dependencies::DEPENDS)) {
                    return null;
                }
            }

            return 0;
        }

        $passed = Dependencies::passed($test, $method);

        return $passed === null ? null : count($passed);
    }

    /**
     * Reports a provider of an inherited test that takes arguments, once per provider.
     */
    private static function reportArguments(
        TestClass $test,
        MethodMetadataProjection $method,
        MethodMetadataProjection $provider,
    ): void {
        $where = $provider->nameLocation->span ?? $provider->location?->span;
        if ($where === null || !DataProviderDataCheck::firstReport($test, DataProviderCheck::CODE, $where)) {
            return;
        }

        $name = $provider->originalName ?? $provider->name ?? '';
        $testName = $method->originalName ?? $method->name ?? '';
        $test->reporter->error(DataProviderCheck::CODE, Reporter::issue(
            "The data provider {$name}() of the inherited test {$testName}() must not take arguments.",
            $where,
            DataProviderCheck::invalidHelp($test),
        ));
    }

    /**
     * The providers of an inherited test that are declared in this class, with their keys, places and count flags.
     *
     * The test's other providers are checked with the class that declares
     * the test. A count flag that isn't a literal is treated as false when
     * the test is in another file, so the result doesn't depend on whether
     * the class is also checked after the analysis.
     *
     * @return list<array{string, SourceLocation, MethodMetadataProjection, bool|SourceLocation}>
     */
    private static function providers(TestClass $test, MethodMetadataProjection $method): array
    {
        $found = [];
        foreach (TestProviders::of($test, $method) as [$class, $name, $closure, $countsValues, $unqualified]) {
            if ($class !== null || $closure !== null || !$unqualified) {
                continue;
            }

            $provider = DataProviderCheck::provider($test, $test->class->name, $name);
            $location = $provider?->location;
            $body = DataProviderDataCheck::declaration($test, $provider);
            if (
                $provider === null
                || $location === null
                || $body === null
                || !$test->inBody($location)
                || $provider->visibility !== null && $provider->visibility !== Visibility::Public
            ) {
                continue;
            }

            // In an abstract class, the provider is skipped when every subclass runs the test with another one.
            if (
                $test->class->flags->contains(MetadataFlags::ABSTRACT)
                && DataProviderDataCheck::isUnused($test, $method, $provider, $name)
            ) {
                continue;
            }

            // This provider isn't checked by DataProviderCheck, which only runs on the class that declares the test.
            if (($provider->parameters ?? []) !== []) {
                self::reportArguments($test, $method, $provider);
            }

            // PHPUnit 11 and later stop a test whose provider takes arguments.
            if (!CallableProviders::canBeCalled($test, $provider, callable: false, late: false)) {
                continue;
            }

            $found[] = [
                strtolower("{$provider->method->class}::{$provider->method->member}"),
                $body,
                $provider,
                $countsValues instanceof SourceLocation && !$test->inFile($countsValues) ? false : $countsValues,
            ];
        }

        return $found;
    }
}
