<?php

/**
 * @file
 * Inherited tests run with a provider declared in the subclass.
 */

declare(strict_types=1);

namespace Corpus;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

abstract class InheritedTestRowsBase extends TestCase
{
    #[DataProvider('rows')]
    public function testInherited(int $number): void
    {
        $this->assertGreaterThan(0, $number);
    }

    #[DataProvider('defaultRows')]
    public function testDefault(int $number): void
    {
        $this->assertGreaterThan(0, $number);
    }

    #[DataProvider('sharedRows')]
    public function testShared(int $number): void
    {
        $this->assertGreaterThan(0, $number);
    }

    #[DataProvider('replacedRows')]
    public function testReplaced(int $number): void
    {
        $this->assertGreaterThan(0, $number);
    }

    public static function defaultRows(): array
    {
        return [[1]];
    }
}

final class InheritedTestRowsTest extends InheritedTestRowsBase
{
    public static function rows(): array
    {
        // @mago-expect analysis:phpunit/data-provider-mismatch
        return [['one']];
    }

    public static function defaultRows(): array
    {
        // @mago-expect analysis:phpunit/data-provider-mismatch
        return [['two']];
    }

    public static function sharedRows(): array
    {
        return [[3]];
    }

    public static function replacedRows(): array
    {
        return [['four']];
    }

    /**
     * The test declared here is checked with this class, against its own parameter.
     */
    #[DataProvider('replacedRows')]
    public function testReplaced(int|string $number): void
    {
        $this->assertNotSame('', $number);
    }
}

/**
 * A provider of an abstract subclass is used by the tests of its own subclasses.
 */
abstract class InheritedTestRowsMiddle extends InheritedTestRowsBase
{
    public static function rows(): array
    {
        // @mago-expect analysis:phpunit/data-provider-mismatch(1)
        return [['five']];
    }

    /**
     * Both subclasses declare their own provider, so this one isn't used and isn't checked.
     */
    public static function sharedRows(): array
    {
        return [['six']];
    }
}

final class InheritedTestRowsFirstTest extends InheritedTestRowsMiddle
{
    public static function sharedRows(): array
    {
        return [[7]];
    }

    public static function replacedRows(): array
    {
        return [[8]];
    }
}

final class InheritedTestRowsSecondTest extends InheritedTestRowsMiddle
{
    public static function sharedRows(): array
    {
        return [[9]];
    }

    public static function replacedRows(): array
    {
        return [[10]];
    }
}

/**
 * A test class that isn't abstract runs its tests with its own provider, and its subclass runs them with its provider.
 */
class InheritedTestRowsParentTest extends TestCase
{
    #[DataProvider('parentRows')]
    public function testParent(int $number): void
    {
        $this->assertGreaterThan(0, $number);
    }

    public static function parentRows(): array
    {
        return [[11]];
    }
}

final class InheritedTestRowsChildTest extends InheritedTestRowsParentTest
{
    public static function parentRows(): array
    {
        // @mago-expect analysis:phpunit/data-provider-mismatch
        return [['twelve']];
    }
}

trait InheritedTestTraitRows
{
    public static function otherFileRows(): array
    {
        return [['fourteen']];
    }
}

/**
 * The provider of this subclass comes from a trait, so it isn't checked.
 */
final class InheritedTraitRowsTest extends InheritedTestProvidersBase
{
    use InheritedTestTraitRows;
}

/**
 * The provider calls the parent's provider.
 */
final class InheritedExtendedRowsTest extends InheritedTestRowsParentTest
{
    public static function parentRows(): array
    {
        if (parent::parentRows() === []) {
            return [[13]];
        }

        // @mago-expect analysis:phpunit/data-provider-mismatch
        return [['fifteen']];
    }
}

abstract class InheritedModifiersBase extends TestCase
{
    #[DataProvider('implicitRows')]
    public function testImplicit(int $number): void
    {
        $this->assertGreaterThan(0, $number);
    }

    #[DataProvider('finalRows')]
    public function testFinal(int $number): void
    {
        $this->assertGreaterThan(0, $number);
    }

    #[DataProvider('variableRows')]
    public function testVariable(int $number): void
    {
        $this->assertGreaterThan(0, $number);
    }
}

/**
 * A method without a visibility is public. A variable named like the provider isn't a mention.
 */
final class InheritedModifiersTest extends InheritedModifiersBase
{
    static function implicitRows(): array
    {
        // @mago-expect analysis:phpunit/data-provider-mismatch
        return [['sixteen']];
    }

    final public static function finalRows(): array
    {
        // @mago-expect analysis:phpunit/data-provider-mismatch
        return [['seventeen']];
    }

    public static function variableRows(): array
    {
        $variableRows = [['eighteen']];

        // @mago-expect analysis:phpunit/data-provider-mismatch
        return $variableRows;
    }
}

trait InheritedTraitTests
{
    #[DataProvider('traitTestRows')]
    public function testFromTrait(int $number): void {}
}

/**
 * A test from a trait is matched with the provider of the class that uses the trait.
 */
final class InheritedTraitTestsTest extends TestCase
{
    use InheritedTraitTests;

    public static function &traitTestRows(): array
    {
        static $rows = [['nineteen']];

        // @mago-expect analysis:phpunit/data-provider-mismatch
        return $rows;
    }
}

final class InheritedOtherFileRowsTest extends InheritedTestProvidersBase
{
    public static function otherFileRows(): array
    {
        // @mago-expect analysis:phpunit/data-provider-mismatch
        return [['thirteen']];
    }
}

trait InheritedTraitOverrideRows
{
    public static function traitOverriddenRows(): array
    {
        return [[20]];
    }
}

/**
 * Both subclasses get the provider from a trait, so this one isn't used and isn't checked.
 */
abstract class InheritedTraitOverrideBase extends TestCase
{
    #[DataProvider('traitOverriddenRows')]
    public function testTraitOverridden(int $number): void
    {
        $this->assertGreaterThan(0, $number);
    }

    public static function traitOverriddenRows(): array
    {
        return [['twenty-one']];
    }
}

final class InheritedTraitOverrideFirstTest extends InheritedTraitOverrideBase
{
    use InheritedTraitOverrideRows;
}

final class InheritedTraitOverrideSecondTest extends InheritedTraitOverrideBase
{
    use InheritedTraitOverrideRows;
}

abstract class InheritedArgumentRowsBase extends TestCase
{
    #[DataProvider('argumentRows')]
    public function testArgument(int $number): void
    {
        $this->assertGreaterThan(0, $number);
    }
}

// Corpus: PHPUnit 11 and later.

/**
 * PHPUnit 11 and later stop the test before they read the data of a provider that takes arguments.
 */
final class InheritedArgumentRowsTest extends InheritedArgumentRowsBase
{
    /**
     * @return array<array{string}>
     */
    // @mago-expect analysis:phpunit/invalid-data-provider
    public static function argumentRows(int $count = 1): array
    {
        return [[(string) $count]];
    }
}

abstract class InheritedArgumentRowsTenBase extends TestCase
{
    #[DataProvider('argumentRows')]
    public function testArgument(int $number): void
    {
        $this->assertGreaterThan(0, $number);
    }
}

// Corpus: PHPUnit 10 only.

/**
 * PHPUnit 10 passes the test method's name to the provider and runs the test with a deprecation, so the provider is reported and its data is checked.
 */
final class InheritedArgumentRowsTenTest extends InheritedArgumentRowsTenBase
{
    /**
     * @return array<array{string}>
     */
    // @mago-expect analysis:phpunit/invalid-data-provider
    public static function argumentRows(string $name = ''): array
    {
        // @mago-expect analysis:phpunit/data-provider-mismatch
        return [[$name . 'word']];
    }
}

abstract class InheritedEmptyRowsBase extends TestCase
{
    #[DataProvider('emptyInheritedRows')]
    public function testEmptyInherited(int $number): void
    {
        $this->assertGreaterThan(0, $number);
    }
}

/**
 * The only provider of the inherited test is declared here, and it's empty.
 */
final class InheritedEmptyRowsTest extends InheritedEmptyRowsBase
{
    public static function emptyInheritedRows(): array
    {
        // @mago-expect analysis:phpunit/invalid-data-provider(1)
        return [];
    }
}

abstract class InheritedUnusedArgumentsBase extends TestCase
{
    #[DataProvider('unusedArgumentRows')]
    public function testUnusedArguments(int $number): void
    {
        $this->assertGreaterThan(0, $number);
    }
}

/**
 * Its only subclass runs its own test, so this provider isn't used and its parameter doesn't matter.
 */
abstract class InheritedUnusedArgumentsMiddle extends InheritedUnusedArgumentsBase
{
    public static function unusedArgumentRows(int $count = 1): array
    {
        return [[$count]];
    }
}

final class InheritedUnusedArgumentsTest extends InheritedUnusedArgumentsMiddle
{
    public static function leafRows(): array
    {
        return [[1]];
    }

    #[DataProvider('leafRows')]
    public function testUnusedArguments(int $number): void
    {
        $this->assertGreaterThan(0, $number);
    }
}

/**
 * Only the last of its nine subclasses uses this provider. The first eight are looked up in one request.
 */
abstract class InheritedNineBase extends TestCase
{
    #[DataProvider('nineRows')]
    public function testNine(int $number): void
    {
        $this->assertGreaterThan(0, $number);
    }

    public static function nineRows(): array
    {
        // @mago-expect analysis:phpunit/data-provider-mismatch
        return [['nine']];
    }
}

final class InheritedNineATest extends InheritedNineBase
{
    public static function nineRows(): array
    {
        return [[9]];
    }
}

final class InheritedNineBTest extends InheritedNineBase
{
    public static function nineRows(): array
    {
        return [[9]];
    }
}

final class InheritedNineCTest extends InheritedNineBase
{
    public static function nineRows(): array
    {
        return [[9]];
    }
}

final class InheritedNineDTest extends InheritedNineBase
{
    public static function nineRows(): array
    {
        return [[9]];
    }
}

final class InheritedNineETest extends InheritedNineBase
{
    public static function nineRows(): array
    {
        return [[9]];
    }
}

final class InheritedNineFTest extends InheritedNineBase
{
    public static function nineRows(): array
    {
        return [[9]];
    }
}

final class InheritedNineGTest extends InheritedNineBase
{
    public static function nineRows(): array
    {
        return [[9]];
    }
}

final class InheritedNineHTest extends InheritedNineBase
{
    public static function nineRows(): array
    {
        return [[9]];
    }
}

final class InheritedNineZTest extends InheritedNineBase {}

trait InheritedTwoAliasRows
{
    public static function wrongRows(): array
    {
        return [['twenty-five']];
    }

    public static function goodRows(): array
    {
        return [[25]];
    }
}

/**
 * The subclass uses another method of the same trait under the provider's name, so this one isn't used.
 */
abstract class InheritedTwoAliasBase extends TestCase
{
    use InheritedTwoAliasRows {
        wrongRows as twoAliasRows;
    }

    #[DataProvider('twoAliasRows')]
    public function testTwoAlias(int $number): void
    {
        $this->assertGreaterThan(0, $number);
    }
}

final class InheritedTwoAliasTest extends InheritedTwoAliasBase
{
    use InheritedTwoAliasRows {
        goodRows as twoAliasRows;
    }
}

trait InheritedAliasedRows
{
    public static function otherAliasedRows(): array
    {
        return [['twenty-two']];
    }
}

/**
 * The provider comes from a trait under an alias. The subclass declares its own, so this one isn't used.
 */
abstract class InheritedAliasedBase extends TestCase
{
    use InheritedAliasedRows {
        otherAliasedRows as aliasedRows;
    }

    #[DataProvider('aliasedRows')]
    public function testAliased(int $number): void
    {
        $this->assertGreaterThan(0, $number);
    }
}

final class InheritedAliasedTest extends InheritedAliasedBase
{
    public static function aliasedRows(): array
    {
        return [[22]];
    }
}

// Corpus: PHPUnit 10 only.

/**
 * A private provider isn't inherited, but PHPUnit 10 still finds it from the subclass and uses it.
 */
abstract class InheritedPrivateRowsBase extends TestCase
{
    #[DataProvider('privateRows')]
    public function testPrivate(int $number): void
    {
        $this->assertGreaterThan(0, $number);
    }

    // Mago doesn't treat a private method named only in an attribute as used.
    // @mago-expect analysis:unused-method
    private static function privateRows(): array
    {
        // @mago-expect analysis:phpunit/data-provider-mismatch
        return [['twenty-three']];
    }
}

// Corpus: PHPUnit 10 only.

final class InheritedPrivateRowsTest extends InheritedPrivateRowsBase {}

// Corpus: PHPUnit 11 and later.

/**
 * PHPUnit 11 and later stop a test whose provider is private, so its data isn't read.
 */
abstract class InheritedPrivateRowsLaterBase extends TestCase
{
    #[DataProvider('privateLaterRows')]
    public function testPrivateLater(int $number): void
    {
        $this->assertGreaterThan(0, $number);
    }

    // Mago doesn't treat a private method named only in an attribute as used.
    // @mago-expect analysis:unused-method
    private static function privateLaterRows(): array
    {
        return [['twenty-four']];
    }
}

// Corpus: PHPUnit 11 and later.

final class InheritedPrivateRowsLaterTest extends InheritedPrivateRowsLaterBase {}
