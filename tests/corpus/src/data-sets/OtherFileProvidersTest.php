<?php

/**
 * @file
 * Data sets of providers declared in another file than the test. The issues
 * are reported in the provider's file.
 */

declare(strict_types=1);

namespace Corpus;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\DataProviderClosure;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\Attributes\Depends;
use PHPUnit\Framework\Attributes\DependsOnClass;
use PHPUnit\Framework\TestCase;

final class OtherFileProvidersTest extends OtherFileProviderBase
{
    use OtherFileNestedRows;

    #[DataProvider('parentRows')]
    public function testParent(int $number, string $name): void
    {
        $this->assertNotSame('', $name . $number);
    }

    /**
     * The same row of a parent's provider is reported once.
     */
    #[DataProvider('parentRows')]
    public function testParentAgain(int $number, string $name): void
    {
        $this->assertNotSame('', $name . $number);
    }

    /**
     * Rows built by another method aren't checked.
     */
    #[DataProvider('builtRows')]
    public function testBuilt(int $number, string $name): void
    {
        $this->assertNotSame('', $name . $number);
    }

    /**
     * PHPUnit 10 and 11 ignore the tags of a method with a PHPUnit attribute,
     * so the tag doesn't add a dependency.
     *
     * @depends testProducer
     */
    #[DataProvider('traitRows')]
    public function testTrait(int $number, string $name): void
    {
        $this->assertNotSame('', $name . $number);
    }

    #[DataProvider('nestedRows')]
    public function testNestedTrait(int $number, string $name): void
    {
        $this->assertNotSame('', $name . $number);
    }

    #[DataProviderExternal(OtherFileExternalRows::class, 'externalRows')]
    public function testExternal(int $number, string $name): void
    {
        $this->assertNotSame('', $name . $number);
    }

    #[DataProviderExternal(OtherFileExternalRows::class, 'fittingRows')]
    public function testFitting(int $number, string $name): void
    {
        $this->assertNotSame('', $name . $number);
    }

    #[DataProviderExternal('\\Corpus\\OtherFileExternalRows', 'slashRows')]
    public function testLeadingBackslash(int $number, string $name): void
    {
        $this->assertNotSame('', $name . $number);
    }

    #[DataProviderExternal(OtherFileExternalRows::class, 'notArrayRows')]
    public function testNotArray(int $number): void
    {
        $this->assertGreaterThan(0, $number);
    }

    public function testProducer(): int
    {
        $this->addToAssertionCount(1);

        return 1;
    }

    /**
     * The results of the dependency come after the data, so a missing value isn't reported.
     */
    #[Depends('testProducer')]
    #[DataProviderExternal(OtherFileExternalRows::class, 'dependsRows')]
    public function testDepends(int $number, int $result): void
    {
        $this->assertGreaterThan(0, $number + $result);
    }

    /**
     * `#[DependsOnClass]` doesn't pass a result, so a missing value is reported.
     */
    #[DependsOnClass(DataProviderDataTest::class)]
    #[DataProviderExternal(OtherFileExternalRows::class, 'classDependencyRows')]
    public function testClassDependency(int $number, string $name): void
    {
        $this->assertNotSame('', $name . $number);
    }

    /**
     * A value that only breaks the docblock type is a warning.
     *
     * @param positive-int $number
     */
    #[DataProviderExternal(OtherFileExternalRows::class, 'docblockRows')]
    public function testDocblock(int $number, string $name): void
    {
        $this->assertNotSame('', $name . $number);
    }

    #[DataProviderExternal(OtherFileRowEnum::class, 'cases')]
    public function testEnumCases(OtherFileRowEnum $row): void
    {
        $this->assertNotSame('', $row->value);
    }

    /**
     * PHPUnit doesn't run a test method that isn't public.
     */
    #[DataProviderExternal(OtherFileExternalRows::class, 'externalRows')]
    // @mago-expect analysis:phpunit/non-public-test
    // @mago-expect analysis:unused-method
    protected function testProtected(string $name): void
    {
        $this->assertNotSame('', $name);
    }

    /**
     * PHPUnit ignores the providers of a method that isn't a test.
     */
    #[DataProviderExternal(OtherFileExternalRows::class, 'externalRows')]
    public function helper(string $name): void
    {
        $this->assertNotSame('', $name);
    }
}

// Corpus: PHPUnit 11 and later.

final class OtherFileNamedProvidersTest extends TestCase
{
    #[DataProviderExternal(OtherFileNamedRows::class, 'namedRows')]
    public function testNamed(int $number, string $name): void
    {
        $this->assertNotSame('', $name . $number);
    }
}

// Corpus: PHPUnit 12 and later.

final class OtherFileLongProvidersTest extends TestCase
{
    use OtherFileLongTraitRows;

    private const COUNTS = true;

    #[DataProviderExternal(OtherFileLongRows::class, 'countedRows')]
    public function testCounted(int $number, string $name): void
    {
        $this->assertNotSame('', $name . $number);
    }

    #[DataProviderExternal(OtherFileLongRows::class, 'uncountedRows', false)]
    public function testUncounted(int $number, string $name): void
    {
        $this->assertNotSame('', $name . $number);
    }

    /**
     * A flag given by a constant is read from the constant's value.
     */
    #[DataProviderExternal(OtherFileLongRows::class, 'constantRows', self::COUNTS)]
    public function testConstantFlag(int $number, string $name): void
    {
        $this->assertNotSame('', $name . $number);
    }

    #[DataProvider('uncountedTraitRows', false)]
    public function testUncountedTrait(int $number, string $name): void
    {
        $this->assertNotSame('', $name . $number);
    }
}

// Corpus: PHPUnit 11 and earlier.

final class OtherFileQuietProvidersTest extends TestCase
{
    #[DataProviderExternal(OtherFileQuietRows::class, 'longRows')]
    public function testLong(int $number, string $name): void
    {
        $this->assertNotSame('', $name . $number);
    }
}

// Corpus: PHPUnit 10 only.

final class OtherFilePositionalProvidersTest extends TestCase
{
    #[DataProviderExternal(OtherFilePositionalRows::class, 'keyedRows')]
    public function testKeyed(int $number, string $name): void
    {
        $this->assertNotSame('', $name . $number);
    }
}

/**
 * Tests whose providers are checked after all files are analyzed.
 */
final class OtherFileMoreProvidersTest extends TestCase
{
    use OtherFileTraitTests;

    public static function usingClassRows(): array
    {
        // @mago-expect analysis:phpunit/data-provider-mismatch(1)
        return [['using class']];
    }

    public function testMoreProducer(): int
    {
        $this->addToAssertionCount(1);

        return 1;
    }

    /**
     * One result comes after the data, so the data set misses a value for `$name`, and the result is
     * passed as `$name`.
     */
    // @mago-expect analysis:phpunit/dependency-mismatch
    #[Depends('testMoreProducer')]
    #[DataProviderExternal(OtherFileMoreRows::class, 'missingValueRows')]
    public function testMissingWithDependency(int $number, string $name, int $result): void
    {
        $this->assertNotSame('', $name . $number . $result);
    }

    #[DataProviderExternal(OtherFileMoreRows::class, 'emptyRows')]
    public function testEmpty(int $number): void
    {
        $this->assertGreaterThan(0, $number);
    }

    #[DataProviderExternal(OtherFileMoreRows::class, 'firstKeyedRows')]
    #[DataProviderExternal(OtherFileMoreRows::class, 'secondKeyedRows')]
    public function testDuplicateKey(int $number): void
    {
        $this->assertGreaterThan(0, $number);
    }

    #[DataProviderExternal(OtherFileSharedRowsTest::class, 'sharedRows')]
    public function testShared(int $number): void
    {
        $this->assertGreaterThan(0, $number);
    }
}

// Corpus: PHPUnit 13 and later.

final class OtherFileClosureProvidersTest extends TestCase
{
    #[DataProviderExternal(OtherFileEmptyKeyRows::class, 'emptyKeyRows')]
    public function testEmptyKey(int $number): void
    {
        $this->assertGreaterThan(0, $number);
    }

    #[DataProviderClosure(OtherFileEmptyKeyRows::closureRows(...))]
    public function testClosure(int $number): void
    {
        $this->assertGreaterThan(0, $number);
    }
}

final class OtherFileParentTraitTest extends OtherFileParentTraitUser {}

/**
 * Uses a trait whose provider is in the trait's file, and has its own test with that provider.
 */
final class OtherFileTraitFileTest extends TestCase
{
    use OtherFileTraitFileTests;

    #[DataProviderExternal(OtherFileTraitFileRows::class, 'rows')]
    public function testOwn(int $number): void
    {
        $this->assertGreaterThan(0, $number);
    }

    #[DataProviderExternal(OtherFileHalfEmptyTest::class, 'halfEmptyRows')]
    public function testOnlyEmpty(int $number): void
    {
        $this->assertGreaterThan(0, $number);
    }
}

// Corpus: PHPUnit 11 only.

final class OtherFileVoidProducerTest extends TestCase
{
    /**
     * Makes the thing.
     */
    public function testProducer(): void
    {
        $this->addToAssertionCount(1);
    }

    #[Depends('testProducer')]
    #[DataProviderExternal(OtherFileVoidProducerRows::class, 'namedRows')]
    public function testNamed(int $number): void
    {
        $this->assertGreaterThan(0, $number);
    }
}

// Corpus: PHPUnit 13 and later.

final class OtherFileClosureCallableTest extends OtherFileClosureBase
{
    #[DataProviderClosure(parent::protectedRows(...))]
    public function testProtected(int $number): void
    {
        $this->assertGreaterThan(0, $number);
    }

    #[DataProviderClosure(OtherFileClosureBase::optionalRows(...))]
    public function testOptional(int $number): void
    {
        $this->assertGreaterThan(0, $number);
    }
}

final class OtherFileSubTraitTest extends OtherFileSubTraitBase
{
    use OtherFileSubTraitTests;
}

/**
 * Declares the provider that its trait's test names with `#[DataProviderExternal]`.
 */
final class OtherFileExternalUserTest extends TestCase
{
    use OtherFileSubTraitTests;

    public static function subTraitRows(): array
    {
        return [[1]];
    }

    public static function externalUserRows(): array
    {
        // @mago-expect analysis:phpunit/data-provider-mismatch(1)
        return [['external user']];
    }
}

/**
 * Runs the trait test with docblockNamedRows(), so InheritedTests skips the provider.
 */
final class OtherFileDocblockNamedTest extends TestCase
{
    use OtherFileNamedTraitTests;

    public static function docblockNamedRows(): array
    {
        // @mago-expect analysis:phpunit/data-provider-mismatch(1)
        return [['docblock named']];
    }

    public static function outerTraitRows(): array
    {
        return [[1]];
    }
}

final class OtherFileOuterTraitTest extends TestCase
{
    use OtherFileOuterTraitRows;
}

// Corpus: PHPUnit 13 and later.

/**
 * PHP lets this class call a protected method of its subclass.
 */
class OtherFileProtectedSubCallableTest extends TestCase
{
    #[DataProviderClosure(OtherFileProtectedSubRows::subRows(...))]
    public function testProtectedSub(int $number): void
    {
        $this->assertGreaterThan(0, $number);
    }
}

final class OtherFileDuplicateKeysOtherTest extends TestCase
{
    #[DataProviderExternal(OtherFileDuplicateKeysTest::class, 'firstRows')]
    #[DataProviderExternal(OtherFileDuplicateKeysTest::class, 'secondRows')]
    public function testOther(int $number): void
    {
        $this->assertGreaterThan(0, $number);
    }
}

// Corpus: PHPUnit 13 and later.

final class OtherFilePrivateTraitTest extends TestCase
{
    use OtherFilePrivateTraitRows;

    #[DataProviderClosure(self::privateTraitRows(...))]
    public function testPrivateTrait(int $number): void
    {
        $this->assertGreaterThan(0, $number);
    }
}

// Corpus: PHPUnit 13 and later.

final class OtherFileEmptyKeyDuplicateOtherTest extends TestCase
{
    #[DataProviderExternal(OtherFileEmptyKeyDuplicateTest::class, 'firstRows')]
    #[DataProviderExternal(OtherFileEmptyKeyDuplicateTest::class, 'secondRows')]
    public function testOther(int $number): void
    {
        $this->assertGreaterThan(0, $number);
    }
}
