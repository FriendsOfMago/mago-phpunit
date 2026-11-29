<?php

declare(strict_types=1);

namespace MagoPHPUnit\Analyzer\TestClass\DataSets;

use Mago\Sdk\Analyzer\Metadata\AttributeMetadata;
use Mago\Sdk\Analyzer\Metadata\MethodMetadataProjection;
use Mago\Sdk\SourceLocation;
use Mago\Sdk\Span;
use Mago\Sdk\Syntax\SourceFile;
use MagoPHPUnit\Analyzer\TestClass\PHPUnitAttributes;
use MagoPHPUnit\Analyzer\TestClass\TestClass;
use MagoPHPUnit\Internal\PHPUnitFeatures;

use function explode;
use function ltrim;
use function preg_match;
use function str_contains;
use function strlen;
use function strtolower;
use function substr;

use const PREG_OFFSET_CAPTURE;

/**
 * Finds the data providers of a test, including closure providers.
 *
 * @internal
 *
 * @mago-expect lint:cyclomatic-complexity
 * @mago-expect lint:kan-defect
 */
final class TestProviders
{
    private function __construct() {}

    /**
     * The providers of the test method, with their flags.
     *
     * Each provider has its class, its method name or the location of its
     * closure, its count flag, whether the class name is omitted, and whether
     * it's a first-class callable in `#[DataProviderClosure]`. The
     * class is null for a provider looked up in the test class. A closure that
     * is a first-class callable, such as `self::cases(...)` or
     * `Rows::cases(...)`, is given by the class and the method's name.
     *
     * @return list<array{?string, string, ?SourceLocation, bool|SourceLocation, bool, bool}>
     */
    public static function of(TestClass $test, MethodMetadataProjection $method): array
    {
        // The `@dataProvider` tags are checked when annotations are parsed by PHPUnit.
        $found = [];
        foreach (PHPUnitAttributes::of($method, name: 'DataProvider') as $attribute) {
            $name = PHPUnitAttributes::string($attribute, index: 0, name: 'methodName');
            if ($name !== null) {
                $found[] = [null, $name, null, self::countsValues($attribute), true, false];
            }
        }

        foreach (PHPUnitAttributes::of($method, name: 'DataProviderExternal') as $attribute) {
            $class = PHPUnitAttributes::string($attribute, index: 0, name: 'className');
            $name = PHPUnitAttributes::string($attribute, index: 1, name: 'methodName');
            if ($class !== null && $name !== null) {
                // PHP's reflection ignores a leading backslash.
                $found[] = [
                    ltrim($class, characters: '\\'),
                    $name,
                    null,
                    self::countsValues($attribute, index: 2),
                    false,
                    false,
                ];
            }
        }

        $closures = PHPUnitFeatures::hasClosureProviders($test->codebase);
        foreach ($closures ? PHPUnitAttributes::of($method, name: 'DataProviderClosure') : [] as $attribute) {
            $closure = $attribute->getArgument(0, 'closure')?->valueLocation;
            if ($closure === null) {
                continue;
            }

            $source = $test->sourceOf($closure->file ?? '');
            if ($source === null) {
                continue;
            }

            $callable = self::classCallable($test, $closure->span, $source);
            $found[] = $callable === null
                ? [null, '', $closure, self::countsValues($attribute), false, false]
                : [$callable[0], $callable[1], null, self::countsValues($attribute), false, true];
        }

        foreach ($test->methodTags($method, ['dataProvider']) as $tag) {
            $value = DataProviderCheck::tagValue($tag['value']);
            [$class, $name] = str_contains($value, '::') ? explode('::', $value, limit: 2) : ['', $value];
            $class = ltrim($class, characters: '\\');
            if ($tag['gap'] !== '' && $name !== '') {
                $found[] = [$class === '' ? null : $class, $name, null, true, $class === '', false];
            }
        }

        return $found;
    }

    /**
     * Whether PHPUnit counts the values of each data set of the attribute's provider.
     *
     * PHPUnit counts them unless `validateArgumentCount` is false. A flag
     * that isn't a literal is given as its location, for the analysis.
     */
    private static function countsValues(AttributeMetadata $attribute, int $index = 1): bool|SourceLocation
    {
        $validate = $attribute->getArgument($index, 'validateArgumentCount');
        $literal = $validate?->valueType?->getLiteralBool();

        return $validate === null ? true : $literal ?? $validate->valueLocation ?? false;
    }

    /**
     * The class and the method named by a first-class callable such as `self::cases(...)`, or null.
     *
     * The class is null for the test class. `parent` gives the direct parent
     * class. Another class name is resolved through the file's imports. PHP
     * doesn't allow `static` there. A name that can't be resolved gives null.
     *
     * @param SourceFile $source The file of the closure.
     * @return array{?string, string}|null
     */
    public static function classCallable(TestClass $test, Span $closure, SourceFile $source): ?array
    {
        $text = substr($source->contents, $closure->start, $closure->length());
        $matches = [];
        if (
            preg_match('/^\s*([\w\\\\]+)\s*::\s*(\w+)\s*\(\s*\.\.\.\s*\)\s*$/', $text, $matches, PREG_OFFSET_CAPTURE)
            !== 1
        ) {
            return null;
        }

        [$written, $offset] = $matches[1];
        $method = $matches[2][0];
        $lower = strtolower($written);
        if ($lower === 'self') {
            return [null, $method];
        }

        if ($lower === 'parent') {
            $parent = $test->class->directParentClass;

            return $parent === null ? null : [$parent, $method];
        }

        $start = $closure->start + $offset;
        $resolved = $source->getResolvedName(new Span($start, $start + strlen($written)))?->name;
        if ($resolved === null) {
            return null;
        }

        $class = ltrim($resolved, characters: '\\');

        return [strtolower($class) === strtolower($test->class->name) ? null : $class, $method];
    }
}
