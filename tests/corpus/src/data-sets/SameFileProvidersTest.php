<?php

/**
 * @file
 * Data sets of providers declared in a trait, a parent class or another class
 * of the test's file.
 */

declare(strict_types=1);

namespace Corpus;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\TestCase;

trait SameFileRows
{
    public static function traitRows(): array
    {
        // @mago-expect analysis:phpunit/data-provider-mismatch(2)
        return [
            [1, 'one'],
            [2],
            ['three', 'three'],
        ];
    }

    public static function emptyTraitRows(): array
    {
        // @mago-expect analysis:phpunit/invalid-data-provider
        return [];
    }
}

trait OtherSameFileRows
{
    public static function chosenRows(): array
    {
        // @mago-expect analysis:phpunit/data-provider-mismatch
        return [['chosen', 'one']];
    }
}

trait SkippedSameFileRows
{
    public static function chosenRows(): array
    {
        return [[1, 'one']];
    }
}

abstract class SameFileProviderBase extends TestCase
{
    public static function parentRows(): array
    {
        // @mago-expect analysis:phpunit/data-provider-mismatch
        return [[1, 2]];
    }

    public static function selfRows(): array
    {
        // @mago-expect analysis:phpunit/data-provider-mismatch
        return [['self', 'one']];
    }
}

final class SameFileExternalRows
{
    public static function externalRows(): iterable
    {
        yield [1, 'one'];
        // @mago-expect analysis:phpunit/data-provider-mismatch
        yield ['one', 'one'];
    }

    public static function caseRows(): array
    {
        // @mago-expect analysis:phpunit/data-provider-mismatch
        return [['case', 'one']];
    }
}

final class SameFileProvidersTest extends SameFileProviderBase
{
    use SameFileRows;
    use OtherSameFileRows, SkippedSameFileRows {
        OtherSameFileRows::chosenRows insteadof SkippedSameFileRows;
    }

    #[DataProvider('traitRows')]
    public function testTrait(int $number, string $name): void
    {
        $this->assertNotSame('', $name . $number);
    }

    #[DataProvider('emptyTraitRows')]
    public function testEmptyTrait(int $number): void
    {
        $this->assertGreaterThan(0, $number);
    }

    #[DataProvider('chosenRows')]
    public function testInsteadof(int $number, string $name): void
    {
        $this->assertNotSame('', $name . $number);
    }

    #[DataProvider('parentRows')]
    public function testParent(int $number, string $name): void
    {
        $this->assertNotSame('', $name . $number);
    }

    #[DataProviderExternal(SameFileExternalRows::class, 'externalRows')]
    public function testExternal(int $number, string $name): void
    {
        $this->assertNotSame('', $name . $number);
    }

    /**
     * The class and method names are matched without case.
     */
    #[DataProviderExternal(SAMEFILEEXTERNALROWS::class, 'CASEROWS')]
    public function testCase(int $number, string $name): void
    {
        $this->assertNotSame('', $name . $number);
    }

    #[DataProviderExternal(self::class, 'selfRows')]
    public function testSelf(int $number, string $name): void
    {
        $this->assertNotSame('', $name . $number);
    }

    #[DataProviderExternal(SameFileLaterRows::class, 'rows')]
    public function testLater(int $number): void
    {
        $this->assertGreaterThan(0, $number);
    }

    /**
     * The returns of the enum's other methods aren't read for `cases()`.
     */
    #[DataProviderExternal(SameFileRowEnum::class, 'cases')]
    public function testEnumCases(SameFileRowEnum $row): void
    {
        $this->assertNotSame('', $row->value);
    }

    /**
     * A provider in another file isn't checked, since only the test's file is read.
     */
    #[DataProviderExternal(ProviderBase::class, 'inherited')]
    public function testOtherFile(string $name): void
    {
        $this->assertNotSame('', $name);
    }
}

/**
 * A provider declared after the test class.
 */
final class SameFileLaterRows
{
    public static function rows(): array
    {
        // @mago-expect analysis:phpunit/data-provider-mismatch
        return [['later']];
    }
}

enum SameFileRowEnum: string
{
    case One = 'one';

    /**
     * @return list<list<string>>
     */
    public static function helper(): array
    {
        return [['not a case']];
    }

    /**
     * @return list<never>
     */
    public static function nothing(): array
    {
        return [];
    }
}

/**
 * A test class whose empty provider is also used by its subclass.
 */
class SameFileParentTest extends TestCase
{
    public static function nothing(): array
    {
        // @mago-expect analysis:phpunit/invalid-data-provider(1)
        return [];
    }

    #[DataProvider('nothing')]
    public function testParent(int $number): void
    {
        $this->assertGreaterThan(0, $number);
    }
}

final class SameFileChildTest extends SameFileParentTest
{
    #[DataProvider('nothing')]
    public function testChild(int $number): void
    {
        $this->assertGreaterThan(0, $number);
    }
}

/**
 * A provider named without a class can be replaced in a subclass, so it
 * isn't reported as empty here. One named with its class is.
 */
abstract class SameFileAbstractTest extends TestCase
{
    use SameFileEmptyRows;

    #[DataProvider('lateEmptyRows')]
    public function testLate(int $number): void
    {
        $this->assertGreaterThan(0, $number);
    }

    #[DataProviderExternal(SameFileEmptyRowsHolder::class, 'qualifiedEmptyRows')]
    public function testQualified(int $number): void
    {
        $this->assertGreaterThan(0, $number);
    }
}

trait SameFileEmptyRows
{
    public static function lateEmptyRows(): array
    {
        return [];
    }
}

final class SameFileEmptyRowsHolder
{
    public static function qualifiedEmptyRows(): array
    {
        // @mago-expect analysis:phpunit/invalid-data-provider
        return [];
    }
}

// Corpus: PHPUnit 12 and later.

final class SameFileLongRows
{
    public static function longRows(): iterable
    {
        yield [1, 'one', 'more values than parameters'];
    }

    public static function counted(): iterable
    {
        // @mago-expect analysis:phpunit/data-provider-mismatch
        yield [1, 'one', 'more values than parameters'];
    }
}

// Corpus: PHPUnit 12 and later.

/**
 * The extra value isn't reported when `validateArgumentCount` is false.
 * `#[DataProviderExternal]` has the argument on PHPUnit 12 and later.
 */
final class SameFileExternalFlagTest extends TestCase
{
    #[DataProviderExternal(SameFileLongRows::class, 'longRows', false)]
    public function testExternal(int $number, string $name): void
    {
        $this->assertNotSame('', $name . $number);
    }

    #[DataProviderExternal(SameFileLongRows::class, 'counted')]
    public function testCounted(int $number, string $name): void
    {
        $this->assertNotSame('', $name . $number);
    }
}

// Corpus: PHPUnit 11 and earlier.

final class SameFileTagRows
{
    public static function tagRows(): array
    {
        // @mago-expect analysis:phpunit/data-provider-mismatch
        return [['one', 'one']];
    }
}

// Corpus: PHPUnit 11 and earlier.

/**
 * The data provider tag of a test can name a provider of another class.
 */
final class SameFileProviderTagTest extends TestCase
{
    /**
     * @dataProvider \Corpus\SameFileTagRows::tagRows
     */
    public function testTag(int $number, string $name): void
    {
        $this->assertNotSame('', $name . $number);
    }
}

// Corpus: PHPUnit 13 and later.

/**
 * The empty key of a provider used by two test classes is reported once.
 */
final class SameFileEmptyKeyRows
{
    public static function emptyKey(): array
    {
        // @mago-expect analysis:phpunit/invalid-data-provider(1)
        return ['' => [1]];
    }
}

// Corpus: PHPUnit 13 and later.

final class SameFileEmptyKeyTest extends TestCase
{
    #[DataProviderExternal(SameFileEmptyKeyRows::class, 'emptyKey')]
    public function testEmptyKey(int $number): void
    {
        $this->assertGreaterThan(0, $number);
    }
}

// Corpus: PHPUnit 13 and later.

final class SameFileOtherEmptyKeyTest extends TestCase
{
    #[DataProviderExternal(SameFileEmptyKeyRows::class, 'emptyKey')]
    public function testEmptyKey(int $number): void
    {
        $this->assertGreaterThan(0, $number);
    }
}

/**
 * A provider named twice by one test is checked once.
 */
final class SameFileTwiceTest extends TestCase
{
    /**
     * @return array<array{string}>
     */
    public static function rows(): array
    {
        // @mago-expect analysis:phpunit/data-provider-mismatch(1)
        return [['word']];
    }

    #[DataProvider('rows')]
    #[DataProviderExternal(SameFileTwiceTest::class, 'rows')]
    public function testTwice(int $number): void
    {
        $this->assertGreaterThan(0, $number);
    }
}

// Corpus: PHPUnit 11 and later.

/**
 * PHPUnit stops the test before it reads the data of a provider that isn't public, so the data isn't checked.
 */
final class SameFilePrivateProviderTest extends TestCase
{
    // @mago-expect analysis:phpunit/invalid-data-provider
    #[DataProvider('rows')]
    public function testPrivate(int $number): void
    {
        $this->assertGreaterThan(0, $number);
    }

    /**
     * @return array<array{string}>
     */
    // @mago-expect analysis:unused-method
    private static function rows(): array
    {
        return [['word']];
    }
}
