<?php

/**
 * @file
 * Providers used by OtherFileProvidersTest through a trait and `#[DataProviderExternal]`.
 */

declare(strict_types=1);

namespace Corpus;

trait OtherFileTraitRows
{
    public static function traitRows(): iterable
    {
        yield [1, 'one'];
        // @mago-expect analysis:phpunit/data-provider-mismatch
        yield 'missing a value' => [1];
    }
}

trait OtherFileNestedRows
{
    use OtherFileTraitRows;

    public static function nestedRows(): array
    {
        // @mago-expect analysis:phpunit/data-provider-mismatch
        return [['nested', 'one']];
    }
}

final class OtherFileExternalRows
{
    public static function externalRows(): array
    {
        // @mago-expect analysis:phpunit/data-provider-mismatch
        return [[1, 2]];
    }

    /**
     * @return list<array{int, string}>
     */
    public static function fittingRows(): array
    {
        return [[1, 'one']];
    }

    public static function slashRows(): array
    {
        // @mago-expect analysis:phpunit/data-provider-mismatch
        return [['slash', 'one']];
    }

    public static function notArrayRows(): array
    {
        // @mago-expect analysis:phpunit/invalid-data-provider
        return ['not an array'];
    }

    public static function dependsRows(): array
    {
        // @mago-expect analysis:phpunit/data-provider-mismatch
        return [
            [1],
            ['depends'],
        ];
    }

    public static function classDependencyRows(): array
    {
        // @mago-expect analysis:phpunit/data-provider-mismatch
        return [[1]];
    }

    public static function docblockRows(): array
    {
        // @mago-expect analysis:phpunit/data-provider-mismatch
        return [[0, 'zero']];
    }
}

// Corpus: PHPUnit 11 and later.

/**
 * PHPUnit 11 and later pass the values under string keys by parameter name.
 */
final class OtherFileNamedRows
{
    public static function namedRows(): array
    {
        // The second data set doesn't have a value for $name, and `other` isn't a parameter.
        // @mago-expect analysis:phpunit/data-provider-mismatch(2)
        return [
            ['name' => 'one', 'number' => 1],
            ['number' => 1, 'other' => 'one'],
        ];
    }
}

// Corpus: PHPUnit 12 and later.

/**
 * PHPUnit 12.5 and later warn about more values than parameters, unless
 * `validateArgumentCount` is false.
 */
final class OtherFileLongRows
{
    public static function countedRows(): array
    {
        // @mago-expect analysis:phpunit/data-provider-mismatch
        return [[1, 'one', 'extra']];
    }

    public static function uncountedRows(): array
    {
        return [[1, 'one', 'extra']];
    }

    public static function constantRows(): array
    {
        // @mago-expect analysis:phpunit/data-provider-mismatch
        return [[1, 'one', 'extra']];
    }
}

// Corpus: PHPUnit 12 and later.

trait OtherFileLongTraitRows
{
    public static function uncountedTraitRows(): array
    {
        return [[1, 'one', 'extra']];
    }
}

/**
 * The enum's other methods aren't read for `cases()`.
 */
enum OtherFileRowEnum: string
{
    case One = 'one';

    /**
     * @return list<list<string>>
     */
    public static function helper(): array
    {
        return [['not a case']];
    }
}

// Corpus: PHPUnit 11 and earlier.

/**
 * PHPUnit 11 and earlier don't warn about more values than parameters.
 */
final class OtherFileQuietRows
{
    public static function longRows(): array
    {
        return [[1, 'one', 'extra']];
    }
}

// Corpus: PHPUnit 10 only.

/**
 * PHPUnit 10 passes the values under string keys in order.
 */
final class OtherFilePositionalRows
{
    public static function keyedRows(): array
    {
        return [['number' => 1, 'other' => 'one']];
    }
}
