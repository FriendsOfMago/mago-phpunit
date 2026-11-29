<?php

/**
 * @file
 * Providers used by tests of this file and by tests of SharedProvidersTest.php.
 *
 * A problem found for both is reported once.
 */

declare(strict_types=1);

namespace Corpus;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\DataProviderClosure;
use PHPUnit\Framework\Attributes\Depends;
use PHPUnit\Framework\TestCase;

/**
 * The provider of a test of an abstract class in another file.
 */
abstract class SharedRootRows extends TestCase
{
    public static function overriddenRows(): array
    {
        return [['root']];
    }
}

final class SharedDependencyRowsTest extends TestCase
{
    public const TARGET = 'testTarget';

    public static function dependencyRows(): array
    {
        // @mago-expect analysis:phpunit/data-provider-mismatch(1)
        return [[1]];
    }

    public function testTarget(): int
    {
        $this->addToAssertionCount(1);

        return 1;
    }

    /**
     * The dependency is named by a constant.
     */
    #[Depends(self::TARGET)]
    #[DataProvider('dependencyRows')]
    public function testLocal(int $number, int $result, int $missing): void
    {
        $this->assertGreaterThan(0, $number + $result + $missing);
    }
}

/**
 * A trait whose provider builds a value of the class that uses it.
 */
trait SharedSelfRows
{
    public static function selfRows(): array
    {
        return [[self::make()]];
    }

    abstract public static function make(): self;
}

/**
 * The class that uses this trait has its own testReplaced().
 */
trait SharedReplacedTests
{
    public static function replacedRows(): array
    {
        return [['replaced']];
    }

    #[DataProvider('replacedRows')]
    public function testReplaced(int $number): void {}

    #[DataProvider('replacedRows')]
    public function testKept(string $name): void {}
}

/**
 * The class that uses this trait makes the test private, so PHPUnit doesn't run it.
 */
trait SharedHiddenTests
{
    public static function hiddenRows(): array
    {
        return [['hidden']];
    }

    #[DataProvider('hiddenRows')]
    public function testHidden(int $number): void {}
}

// Corpus: PHPUnit 12 and later.

/**
 * Used by a parent class whose subclasses run the same test.
 *
 * The warning about the extra value names the class, and it's reported once.
 */
trait SharedParentTraitTests
{
    public static function parentTraitRows(): array
    {
        // @mago-expect analysis:phpunit/data-provider-mismatch(1)
        return [[1, 2]];
    }

    #[DataProvider('parentTraitRows')]
    public function testParentTrait(int $number): void {}
}

/**
 * The class that uses this trait adds a private alias, and the test stays public.
 */
trait SharedAliasTests
{
    public static function aliasRows(): array
    {
        // @mago-expect analysis:phpunit/data-provider-mismatch(1)
        return [['alias']];
    }

    #[DataProvider('aliasRows')]
    public function testAlias(int $number): void {}
}

/**
 * Used by the parent of a class with its own test whose provider is in another file.
 */
trait SharedBaseTraitTests
{
    public static function baseRows(): array
    {
        return [[1]];
    }

    #[DataProvider('baseRows')]
    public function testBase(int $number): void {}
}

final class SharedSubRows
{
    public static function subRows(): array
    {
        // @mago-expect analysis:phpunit/data-provider-mismatch(1)
        return [['sub']];
    }
}

/**
 * A test whose dependency returns `static`, which is the class that uses the trait.
 */
trait SharedStaticDependencyTests
{
    public static function numberRows(): array
    {
        return [[1]];
    }

    public function testMakeStatic(): static
    {
        return $this;
    }

    #[Depends('testMakeStatic')]
    #[DataProvider('numberRows')]
    public function testUseStatic(int $number, TestCase $case): void {}
}

/**
 * A test whose docblock type names `static`, which is the class that uses the trait.
 */
trait SharedClassStringTests
{
    /**
     * @param class-string<static> $class
     */
    #[DataProvider('classRows')]
    public function testClassString(string $class): void {}
}

/**
 * Two traits with the same test. The class keeps the first one, and runs the other under an alias.
 *
 * A test renamed by an alias isn't checked, so the second provider's value isn't reported.
 */
trait SharedFirstTests
{
    public static function firstRows(): array
    {
        return [[1]];
    }

    #[DataProvider('firstRows')]
    public function testSame(int $number): void {}
}

trait SharedSecondTests
{
    public static function secondRows(): array
    {
        return [['second']];
    }

    #[DataProvider('secondRows')]
    public function testSame(int $number): void {}
}

interface SharedMarker {}

/**
 * Values built with `self` are left out, and the other data sets are checked.
 */
trait SharedMixedSelfRows
{
    /**
     * @return SharedMarker&self
     */
    abstract public static function marked(): SharedMarker;

    public static function mixedRows(): array
    {
        // @mago-expect analysis:phpunit/data-provider-mismatch(1)
        return [[1, self::marked()], ['mixed', self::marked()], [2, new \stdClass()]];
    }
}

/**
 * The class that uses this trait makes the test private and declares its provider.
 */
trait SharedPrivateInheritedTests
{
    #[DataProvider('privateInheritedRows')]
    public function testPrivateInherited(int $number): void {}
}

final class SharedTwiceRows
{
    public static function twiceRows(): array
    {
        // @mago-expect analysis:phpunit/invalid-data-provider(1)
        return ['twice' => [1]];
    }
}

// Corpus: PHPUnit 11 and earlier.

final class SharedTagRowsTest extends TestCase
{
    public static function tagRows(): array
    {
        // @mago-expect analysis:phpunit/data-provider-mismatch(1)
        return [['tag']];
    }

    /**
     * @dataProvider tagRows
     */
    public function testLocal(int $number): void
    {
        $this->assertGreaterThan(0, $number);
    }
}

// Corpus: PHPUnit 13 and later.

/**
 * A closure provider whose value is built with `self`, which is the class that uses the trait.
 */
trait SharedClosureSelfTests
{
    abstract public static function made(): self;

    #[DataProviderClosure(static function (): array {
        return [[self::made()]];
    })]
    public function testClosureSelf(TestCase $case): void {}
}

// Corpus: PHPUnit 13 and later.

final class SharedClosureRowsTest extends TestCase
{
    public static function emptyRows(): array
    {
        // @mago-expect analysis:phpunit/invalid-data-provider(1)
        return [];
    }

    #[DataProvider('emptyRows')]
    // @mago-expect analysis:phpunit/invalid-data-provider(1)
    #[DataProviderClosure(static function (): array {
        return [];
    })]
    public function testLocal(int $number): void
    {
        $this->assertGreaterThan(0, $number);
    }
}
