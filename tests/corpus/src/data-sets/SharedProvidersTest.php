<?php

/**
 * @file
 * Tests whose providers are in SharedProviderRows.php.
 */

declare(strict_types=1);

namespace Corpus;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\Attributes\Depends;
use PHPUnit\Framework\TestCase;

/**
 * PHPUnit looks the provider up in the concrete subclass, which overrides it.
 */
abstract class SharedMiddleTest extends SharedRootRows
{
    #[DataProvider('overriddenRows')]
    public function testMiddle(int $number): void
    {
        $this->assertGreaterThan(0, $number);
    }
}

final class SharedLeafTest extends SharedMiddleTest
{
    public static function overriddenRows(): array
    {
        return [[1]];
    }
}

final class SharedDependencyTest extends TestCase
{
    public const TARGET = 'testTarget';

    public function testTarget(): int
    {
        $this->addToAssertionCount(1);

        return 1;
    }

    #[Depends(self::TARGET)]
    #[DataProviderExternal(SharedDependencyRowsTest::class, 'dependencyRows')]
    public function testOther(int $number, int $result, int $missing): void
    {
        $this->assertGreaterThan(0, $number + $result + $missing);
    }
}

/**
 * The provider is called on this class, so `self` is this class.
 */
final class SharedSelfTest extends TestCase
{
    use SharedSelfRows;

    public static function make(): self
    {
        return new self('make');
    }

    #[DataProvider('selfRows')]
    public function testSelf(TestCase $case): void
    {
        $this->assertSame('make', $case->name());
    }
}

/**
 * PHPUnit runs the class's own testReplaced() instead of the trait's.
 */
final class SharedReplacedTest extends TestCase
{
    use SharedReplacedTests;

    #[DataProvider('replacedRows')]
    public function testReplaced(string $name): void
    {
        $this->assertNotSame('', $name);
    }
}

final class SharedHiddenTest extends TestCase
{
    use SharedHiddenTests {
        testHidden as private;
    }

    public function testNothing(): void
    {
        $this->addToAssertionCount(1);
    }
}

// Corpus: PHPUnit 12 and later.

/**
 * The trait test is reported once, not again for each subclass.
 */
class SharedParentTraitTest extends TestCase
{
    use SharedParentTraitTests;
}

// Corpus: PHPUnit 12 and later.

final class SharedFirstChildTest extends SharedParentTraitTest {}

// Corpus: PHPUnit 12 and later.

final class SharedSecondChildTest extends SharedParentTraitTest {}

final class SharedAliasTest extends TestCase
{
    use SharedAliasTests {
        testAlias as private testAliasCopy;
    }
}

class SharedBaseTraitTest extends TestCase
{
    use SharedBaseTraitTests;
}

/**
 * The class's own test is checked, though its trait test is checked with the parent class.
 */
final class SharedSubOwnTest extends SharedBaseTraitTest
{
    #[DataProviderExternal(SharedSubRows::class, 'subRows')]
    public function testSub(int $number): void
    {
        $this->assertGreaterThan(0, $number);
    }
}

final class SharedStaticDependencyTest extends TestCase
{
    use SharedStaticDependencyTests;
}

final class SharedClassStringTest extends TestCase
{
    use SharedClassStringTests;

    public static function classRows(): array
    {
        return [[self::class]];
    }
}

/**
 * PHPUnit runs testSame() from SharedFirstTests, and testOther() from SharedSecondTests.
 */
final class SharedInsteadOfTest extends TestCase
{
    use SharedFirstTests, SharedSecondTests {
        SharedFirstTests::testSame insteadof SharedSecondTests;
        SharedSecondTests::testSame as testOther;
    }
}

/**
 * One subclass uses the provider of this class, so its data sets are checked.
 */
abstract class SharedPartlyOverriddenTest extends TestCase
{
    public static function partRows(): array
    {
        // @mago-expect analysis:phpunit/data-provider-mismatch(1)
        return [['part']];
    }

    #[DataProvider('partRows')]
    public function testPart(int $number): void
    {
        $this->assertGreaterThan(0, $number);
    }
}

final class SharedOverridingTest extends SharedPartlyOverriddenTest
{
    public static function partRows(): array
    {
        return [[1]];
    }
}

final class SharedInheritingTest extends SharedPartlyOverriddenTest {}

final class SharedMixedSelfTest extends TestCase implements SharedMarker
{
    use SharedMixedSelfRows;

    public static function marked(): self
    {
        return new self('marked');
    }

    #[DataProvider('mixedRows')]
    public function testMixed(int $number, TestCase $case): void
    {
        $this->assertSame('marked', $case->name() . $number);
    }
}

/**
 * The only subclass runs its own test, so the provider of this class isn't used.
 */
abstract class SharedTestOverriddenTest extends TestCase
{
    public static function unusedRows(): array
    {
        return [['unused']];
    }

    #[DataProvider('unusedRows')]
    public function testOverridden(int $number): void
    {
        $this->assertGreaterThan(0, $number);
    }
}

final class SharedOwnTestTest extends SharedTestOverriddenTest
{
    public function testOverridden(int|string $number = 0): void
    {
        $this->assertNotSame('', $number);
    }
}

/**
 * PHPUnit doesn't run the private test, so its provider isn't used.
 */
final class SharedPrivateInheritedTest extends TestCase
{
    use SharedPrivateInheritedTests {
        testPrivateInherited as private;
    }

    public static function privateInheritedRows(): array
    {
        return [['private inherited']];
    }

    public function testNothing(): void
    {
        $this->addToAssertionCount(1);
    }
}

final class SharedTwiceTest extends TestCase
{
    #[DataProviderExternal(SharedTwiceRows::class, 'twiceRows')]
    #[DataProviderExternal(SharedTwiceRows::class, 'twiceRows')]
    public function testTwice(int $number): void
    {
        $this->assertGreaterThan(0, $number);
    }
}

// Corpus: PHPUnit 11 and earlier.

final class SharedTagTest extends TestCase
{
    #[DataProviderExternal(SharedTagRowsTest::class, 'tagRows')]
    public function testOther(int $number): void
    {
        $this->assertGreaterThan(0, $number);
    }
}

// Corpus: PHPUnit 13 and later.

final class SharedClosureSelfTest extends TestCase
{
    use SharedClosureSelfTests;

    public static function made(): self
    {
        return new self('made');
    }
}

// Corpus: PHPUnit 13 and later.

final class SharedClosureTest extends TestCase
{
    #[DataProviderExternal(SharedClosureRowsTest::class, 'emptyRows')]
    public function testOther(int $number): void
    {
        $this->assertGreaterThan(0, $number);
    }
}
