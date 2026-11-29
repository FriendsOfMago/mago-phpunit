<?php

/**
 * @file
 * More providers used by OtherFileMoreProvidersTest from another file.
 */

declare(strict_types=1);

namespace Corpus;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\TestCase;

final class OtherFileMoreRows
{
    public static function missingValueRows(): array
    {
        // @mago-expect analysis:phpunit/data-provider-mismatch
        return [[1]];
    }

    public static function emptyRows(): array
    {
        // @mago-expect analysis:phpunit/invalid-data-provider
        return [];
    }

    public static function firstKeyedRows(): array
    {
        return ['same' => [1]];
    }

    public static function secondKeyedRows(): array
    {
        // @mago-expect analysis:phpunit/invalid-data-provider
        return ['same' => [2]];
    }

    public static function traitTestRows(): array
    {
        // @mago-expect analysis:phpunit/data-provider-mismatch
        return [['from the trait']];
    }
}

/**
 * A provider used by a test of its own file and by a test of another file.
 */
final class OtherFileSharedRowsTest extends TestCase
{
    public static function sharedRows(): array
    {
        // @mago-expect analysis:phpunit/data-provider-mismatch(1)
        return [['shared']];
    }

    #[DataProvider('sharedRows')]
    public function testShared(int $number): void
    {
        $this->assertGreaterThan(0, $number);
    }
}

// Corpus: PHPUnit 13 and later.

final class OtherFileEmptyKeyRows
{
    public static function emptyKeyRows(): array
    {
        // @mago-expect analysis:phpunit/invalid-data-provider
        return ['' => [1]];
    }

    public static function closureRows(): array
    {
        // @mago-expect analysis:phpunit/data-provider-mismatch
        return [['from a closure']];
    }
}

/**
 * A trait test whose provider is in the trait's own file isn't checked in that file.
 */
trait OtherFileTraitFileTests
{
    #[DataProviderExternal(OtherFileTraitFileRows::class, 'rows')]
    public function testTraitFile(int $number): void {}
}

final class OtherFileTraitFileRows
{
    public static function rows(): array
    {
        // @mago-expect analysis:phpunit/data-provider-mismatch(1)
        return [['trait file']];
    }
}

/**
 * The class that uses OtherFileParentTraitTests declares its provider.
 */
abstract class OtherFileParentTraitUser extends TestCase
{
    use OtherFileParentTraitTests;

    public static function parentTraitRows(): array
    {
        // @mago-expect analysis:phpunit/data-provider-mismatch(1)
        return [['parent trait']];
    }
}

/**
 * The empty provider isn't reported for the test of this file, which has another provider with data.
 */
final class OtherFileHalfEmptyTest extends TestCase
{
    public static function halfEmptyRows(): array
    {
        // @mago-expect analysis:phpunit/invalid-data-provider
        return [];
    }

    public static function fullRows(): array
    {
        return [[1]];
    }

    #[DataProvider('halfEmptyRows')]
    #[DataProvider('fullRows')]
    public function testLocal(int $number): void
    {
        $this->assertGreaterThan(0, $number);
    }
}

/**
 * Declares the provider of a trait test that only its subclass uses.
 */
abstract class OtherFileSubTraitBase extends TestCase
{
    public static function subTraitRows(): array
    {
        // @mago-expect analysis:phpunit/data-provider-mismatch(1)
        return [['sub trait']];
    }
}

/**
 * Two providers with the same key, used by a test of this file and by a test of another file.
 */
final class OtherFileDuplicateKeysTest extends TestCase
{
    public static function firstRows(): array
    {
        return ['same' => [1]];
    }

    public static function secondRows(): array
    {
        // @mago-expect analysis:phpunit/invalid-data-provider(1)
        return ['same' => [2]];
    }

    #[DataProvider('firstRows')]
    #[DataProvider('secondRows')]
    public function testLocal(int $number): void
    {
        $this->assertGreaterThan(0, $number);
    }
}

/**
 * Declares the provider of a test of the trait it uses.
 */
trait OtherFileOuterTraitRows
{
    use OtherFileNamedTraitTests;

    public static function docblockNamedRows(): array
    {
        return [[1]];
    }

    public static function outerTraitRows(): array
    {
        // @mago-expect analysis:phpunit/data-provider-mismatch(1)
        return [['outer trait']];
    }
}

// Corpus: PHPUnit 13 and later.

/**
 * Declares a protected provider named by a first-class callable in its parent.
 */
final class OtherFileProtectedSubRows extends OtherFileProtectedSubCallableTest
{
    // @mago-expect analysis:unused-method
    protected static function subRows(): array
    {
        // @mago-expect analysis:phpunit/data-provider-mismatch(1)
        return [['protected sub']];
    }
}

// Corpus: PHPUnit 13 and later.

/**
 * A test of this file stops at the `''` key before PHPUnit looks for a key given twice.
 */
final class OtherFileEmptyKeyDuplicateTest extends TestCase
{
    public static function emptyKeyRows(): array
    {
        // @mago-expect analysis:phpunit/invalid-data-provider(1)
        return ['' => [1]];
    }

    public static function firstRows(): array
    {
        return ['same' => [1]];
    }

    public static function secondRows(): array
    {
        // @mago-expect analysis:phpunit/invalid-data-provider(1)
        return ['same' => [2]];
    }

    #[DataProvider('emptyKeyRows')]
    #[DataProvider('firstRows')]
    #[DataProvider('secondRows')]
    public function testLocal(int $number): void
    {
        $this->assertGreaterThan(0, $number);
    }
}

// Corpus: PHPUnit 13 and later.

trait OtherFilePrivateTraitRows
{
    private static function privateTraitRows(): array
    {
        // @mago-expect analysis:phpunit/data-provider-mismatch
        return [['private trait']];
    }
}

// Corpus: PHPUnit 11 only.

/**
 * A test that returns `void` and has a docblock may get data from a tag on PHPUnit 11.
 */
final class OtherFileVoidProducerRows
{
    public static function namedRows(): array
    {
        return ['a' => ['number' => 1]];
    }
}

// Corpus: PHPUnit 13 and later.

abstract class OtherFileClosureBase extends TestCase
{
    protected static function protectedRows(): array
    {
        // @mago-expect analysis:phpunit/data-provider-mismatch
        return [['protected']];
    }

    public static function optionalRows(int $count = 1): array
    {
        // @mago-expect analysis:phpunit/data-provider-mismatch
        return [['optional ' . $count]];
    }
}
