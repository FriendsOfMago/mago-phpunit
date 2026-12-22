<?php

declare(strict_types=1);

namespace MagoPHPUnit\Analyzer\TestClass\DataSets;

use Mago\Sdk\Analyzer\AfterAnalysisContext;
use Mago\Sdk\Analyzer\AfterAnalysisHook;
use Mago\Sdk\Analyzer\Codebase;
use Mago\Sdk\Analyzer\Metadata\ClassLikeMetadata;
use Mago\Sdk\Analyzer\Metadata\MemberIdentifier;
use Mago\Sdk\Analyzer\Metadata\MethodFields;
use Mago\Sdk\Analyzer\Metadata\MethodMetadataProjection;
use Mago\Sdk\Reporting\Issue;
use Mago\Sdk\Syntax\NodeKind;
use MagoPHPUnit\Analyzer\Support\RecordedIssues;
use MagoPHPUnit\Analyzer\Support\Reporter;
use MagoPHPUnit\Analyzer\TestClass\PHPUnitAttributes;
use MagoPHPUnit\Analyzer\TestClass\TestClassHook;
use MagoPHPUnit\Internal\PHPUnitFeatures;

use function array_diff_key;
use function array_key_exists;
use function array_keys;
use function array_map;
use function array_values;
use function in_array;
use function ltrim;
use function strtolower;

/**
 * Checks the data sets of providers declared in another analyzed file than the test.
 *
 * The types of a provider's expressions aren't available while the test's
 * file is analyzed, so DataProviderDataCheck skips such a provider then.
 * After all files are analyzed, this hook runs DataProviderDataCheck again
 * on each test class with such a provider, with every analyzed file known.
 * That run also checks the tests of the class's traits.
 *
 * Problems already reported while a file was analyzed aren't reported
 * again. To find them, DataProviderDataCheck is run once more on each test
 * class of each file with a problem, as it ran while that file was
 * analyzed, and its problems are recorded without being reported.
 *
 * The classes are found by the provider attributes of their tests. A class
 * whose tests only have `@dataProvider` tags isn't checked here.
 *
 * @internal
 *
 * @mago-expect lint:cyclomatic-complexity
 * @mago-expect lint:kan-defect
 */
final class OtherFileProviderCheck implements AfterAnalysisHook
{
    private const TEST_CASE = 'PHPUnit\Framework\TestCase';

    /**
     * The fields read for every method with a provider attribute.
     */
    private const SEARCH_FIELDS = MethodFields::NAMES | MethodFields::LOCATIONS | MethodFields::ATTRIBUTES;

    /**
     * Checks each test class against the data sets of its providers in other files.
     */
    public function afterAnalysis(AfterAnalysisContext $context): void
    {
        $classes = self::classes($context);
        if ($classes === []) {
            return;
        }

        $found = new RecordedIssues();
        foreach (self::byFile($classes) as $file => $byOffset) {
            self::checkFile($context, $file, $found, $byOffset);
        }

        $files = [];
        foreach ($found->issues as [, , $issue]) {
            $file = $issue->annotations[0]->file;
            if ($file !== null) {
                $files[$file] = true;
            }
        }

        $replayed = new RecordedIssues();
        foreach (array_keys($files) as $file) {
            self::checkFile($context, $file, $replayed);
        }

        $known = [];
        foreach ($replayed->issues as [, $code, $issue]) {
            $known[self::key($code, $issue)] = true;
        }

        foreach ($found->issues as [$level, $code, $issue]) {
            $key = self::key($code, $issue);
            if (array_key_exists($key, $known)) {
                continue;
            }

            $known[$key] = true;
            Reporter::report($context, $level, $code, $issue);
        }
    }

    /**
     * Runs DataProviderDataCheck on test classes of the file, and records their problems.
     *
     * With classes, each of them is checked with every analyzed file known,
     * together with its tests from traits. Without, each test class of the
     * file is checked as it was while the file was analyzed.
     *
     * @param array<int, list<string>>|null $classes The names of the tests from traits of each class, keyed by
     *   the offset of the class, or null for all classes.
     */
    private static function checkFile(
        AfterAnalysisContext $context,
        string $file,
        RecordedIssues $recorded,
        ?array $classes = null,
    ): void {
        $analysis = $context->analysis->getFile($file);
        if ($analysis === null) {
            return;
        }

        $source = $analysis->getSourceFile();
        $reporter = new Reporter($context, $file, $recorded);
        foreach ($source->getNodes(NodeKind::Class_) as $node) {
            $traitTests = $classes[$node->span->start] ?? null;
            if ($classes !== null && $traitTests === null) {
                continue;
            }

            $test = $classes === null
                ? TestClassHook::testClass($context, $analysis, $source, $node, $reporter)
                : TestClassHook::declared($context, $analysis, $source, $node, $reporter, $context->analysis);
            if ($test === null || !self::isTestCase($test->class)) {
                continue;
            }

            $test->traitTests = $traitTests ?? [];
            DataProviderDataCheck::check($test);
        }
    }

    /**
     * The test classes with a test whose provider may be in another file than the class.
     *
     * A test from a trait isn't checked while the class's file is analyzed,
     * so a class with such a test is taken too. A subclass also has it, but
     * it's only checked with the first class that gets it from the trait. A
     * provider named by a closure isn't looked up here, so a class with one
     * is taken.
     *
     * @return list<array{ClassLikeMetadata, list<string>}> Each class with the names of its tests from traits.
     *
     * @mago-expect lint:halstead
     */
    private static function classes(AfterAnalysisContext $context): array
    {
        $codebase = $context->codebase;
        $attributes = [
            PHPUnitAttributes::NAMESPACE . 'DataProvider',
            PHPUnitAttributes::NAMESPACE . 'DataProviderExternal',
        ];
        if (PHPUnitFeatures::hasClosureProviders($codebase)) {
            $attributes[] = PHPUnitAttributes::NAMESPACE . 'DataProviderClosure';
        }

        $rows = $codebase->findMethods(
            descendantsOf: self::TEST_CASE,
            withAnyAttribute: $attributes,
            fields: self::SEARCH_FIELDS,
        );
        $traits = self::traits($codebase, $rows);
        $taken = [];
        $wanted = [];
        foreach ($rows as $row) {
            $class = $row->method->class;
            $owner = strtolower($row->identifier->class ?? '');
            $file = $row->location->file ?? '';
            if ($context->analysis->getFile($file) === null) {
                continue;
            }

            if (array_key_exists($owner, $traits)) {
                $taken[strtolower($class)] ??= [$class, [], false];
                $taken[strtolower($class)][1][$owner . '::' . strtolower($row->name ?? '')] = $row->name ?? '';
                continue;
            }

            // A test inherited from a parent class is checked with that class.
            if ($owner !== strtolower($class)) {
                continue;
            }

            foreach (self::named($row) as $provider) {
                if ($provider === null) {
                    $taken[strtolower($class)] ??= [$class, [], false];
                    $taken[strtolower($class)][2] = true;
                    continue;
                }

                $wanted[] = [$class, $file, new MemberIdentifier($provider[0], $provider[1])];
            }
        }

        $identifiers = array_map(static fn(array $one): MemberIdentifier => $one[2], $wanted);
        foreach ($identifiers === [] ? [] : $codebase->getMultipleDeclaringMethods($identifiers) as $index => $found) {
            [$class, $file] = $wanted[$index];
            $where = $found?->location->file;
            if ($where !== null && $where !== $file) {
                $taken[strtolower($class)] ??= [$class, [], false];
                $taken[strtolower($class)][2] = true;
            }
        }

        $metadata = [];
        $names = array_map(static fn(array $one): string => $one[0], $taken);
        foreach ($names === [] ? [] : $codebase->getMultipleClassLikes(array_values($names)) as $index => $class) {
            $metadata[strtolower(array_values($names)[$index])] = $class;
        }

        $classes = [];
        foreach ($taken as $key => [, $traitTests, $own]) {
            $class = $metadata[$key] ?? null;
            if ($class === null) {
                continue;
            }

            // A trait test that a parent class gets from the same trait is checked with that class.
            foreach ($class->parentClasses as $parent) {
                $traitTests = array_diff_key($traitTests, $taken[strtolower($parent)][1] ?? []);
            }

            if ($traitTests === [] && !$own) {
                continue;
            }

            $classes[] = [$class, array_values($traitTests)];
        }

        return $classes;
    }

    /**
     * The traits with a method of the rows, as keys in lowercase.
     *
     * @param list<MethodMetadataProjection> $rows
     * @return array<string, true>
     */
    private static function traits(Codebase $codebase, array $rows): array
    {
        // A method found on another class than its own comes from a parent class or a trait.
        $owners = [];
        foreach ($rows as $row) {
            $owner = $row->identifier->class ?? '';
            if (strtolower($owner) !== strtolower($row->method->class)) {
                $owners[strtolower($owner)] = $owner;
            }
        }

        $traits = [];
        $names = array_values($owners);
        foreach ($names === [] ? [] : $codebase->checkMultipleTraitsExist($names) as $index => $exists) {
            if (!$exists) {
                continue;
            }

            $traits[strtolower($names[$index])] = true;
        }

        return $traits;
    }

    /**
     * The class and the name of each provider of the test's attributes, or null for a closure.
     *
     * A provider named without a class is looked up in the test's class.
     *
     * @return list<array{string, string}|null>
     */
    private static function named(MethodMetadataProjection $row): array
    {
        $found = [];
        foreach (PHPUnitAttributes::of($row, name: 'DataProvider') as $attribute) {
            $name = PHPUnitAttributes::string($attribute, index: 0, name: 'methodName');
            if ($name !== null) {
                $found[] = [$row->method->class, $name];
            }
        }

        foreach (PHPUnitAttributes::of($row, name: 'DataProviderExternal') as $attribute) {
            $class = PHPUnitAttributes::string($attribute, index: 0, name: 'className');
            $name = PHPUnitAttributes::string($attribute, index: 1, name: 'methodName');
            if ($class !== null && $name !== null && ltrim($class, characters: '\\') !== '') {
                $found[] = [ltrim($class, characters: '\\'), $name];
            }
        }

        foreach (PHPUnitAttributes::of($row, name: 'DataProviderClosure') as $_) {
            $found[] = null;
        }

        return $found;
    }

    /**
     * The names of the tests from traits of each class by the class's offset, keyed by the file of each class.
     *
     * @param list<array{ClassLikeMetadata, list<string>}> $classes
     * @return array<string, array<int, list<string>>>
     */
    private static function byFile(array $classes): array
    {
        $files = [];
        foreach ($classes as [$class, $traitTests]) {
            $file = $class->location->file;
            if ($file !== null) {
                $files[$file][$class->location->span->start] = $traitTests;
            }
        }

        return $files;
    }

    /**
     * Whether the class extends PHPUnit's `TestCase`.
     */
    private static function isTestCase(ClassLikeMetadata $class): bool
    {
        return in_array(strtolower(self::TEST_CASE), array_map(strtolower(...), $class->parentClasses), strict: true);
    }

    /**
     * The key of a problem, by its code, its place and its message.
     *
     * An `invalid-data-provider` problem is a problem of the provider or its
     * data sets, such as an empty provider or a key given twice. It's the
     * same whatever test it's found for, but a message can name the
     * provider as seen from the test's class. Its message is left out of the
     * key.
     */
    private static function key(string $code, Issue $issue): string
    {
        $at = $issue->annotations[0];
        $message = $code === DataProviderCheck::CODE ? '' : $issue->message;

        return "{$code}:{$at->file}:{$at->span->start}:{$message}";
    }
}
