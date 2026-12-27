<?php

/**
 * @file
 * Data sets of `#[DataProviderClosure]` closures. They're matched with the
 * test's parameters like the data sets of a provider method.
 */

// Corpus: PHPUnit 13 and later.

declare(strict_types=1);

namespace Corpus;

use Corpus\OtherClosureRows as AliasedClosureRows;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\DataProviderClosure;
use PHPUnit\Framework\TestCase;

final class ClosureProviderTest extends TestCase
{
    #[DataProviderClosure(static function (): array {
        // @mago-expect analysis:phpunit/data-provider-mismatch
        return [
            [1, 'one'],
            [2],
        ];
    })]
    public function testMissingValue(int $number, string $label): void
    {
        $this->assertNotSame('', $label . $number);
    }

    #[DataProviderClosure(static function (): iterable {
        yield [1, 'one'];
        // @mago-expect analysis:phpunit/data-provider-mismatch(2)
        yield ['two', 2];
    })]
    public function testWrongTypes(int $number, string $label): void
    {
        $this->assertNotSame('', $label . $number);
    }

    #[DataProviderClosure(static function (): iterable {
        yield 'first' => ['label' => 'one', 'number' => 1];
        // @mago-expect analysis:phpunit/data-provider-mismatch
        yield 'second' => ['number' => 2, 'extra' => 3];
    })]
    public function testNamed(int $number, string $label = ''): void
    {
        $this->assertNotSame('', $label . $number);
    }

    /**
     * A closure next to a provider method is checked with it.
     */
    #[DataProvider('numbers')]
    #[DataProviderClosure(static function (): iterable {
        // @mago-expect analysis:phpunit/data-provider-mismatch
        yield ['three'];
    })]
    public function testWithMethod(int $number): void
    {
        $this->assertGreaterThan(0, $number);
    }

    /**
     * PHPUnit warns about a data set with more values than parameters, unless
     * the count isn't validated.
     */
    #[DataProviderClosure(static function (): iterable {
        // @mago-expect analysis:phpunit/data-provider-mismatch
        yield [1, 2];
    })]
    #[DataProviderClosure(static function (): iterable {
        yield [3, 4];
    }, false)]
    public function testExtraValues(int $number): void
    {
        $this->assertGreaterThan(0, $number);
    }

    #[DataProviderClosure(static function (): iterable {
        yield [1, 'one'];
        yield 'two' => [2, 'two'];
    })]
    public function testFits(int $number, string $label): void
    {
        $this->assertNotSame('', $label . $number);
    }

    #[DataProviderClosure(static function (): array {
        // @mago-expect analysis:phpunit/invalid-data-provider
        return [];
    })]
    public function testEmpty(int $number): void
    {
        $this->assertGreaterThan(0, $number);
    }

    /**
     * An empty provider method next to a closure with data isn't reported.
     */
    #[DataProvider('none')]
    #[DataProviderClosure(static function (): iterable {
        yield [1];
    })]
    public function testEmptyMethodNextToClosure(int $number): void
    {
        $this->assertGreaterThan(0, $number);
    }

    #[DataProviderClosure(static function (int $first = 1): array {
        return [[$first]];
    })]
    public function testOptionalParameter(int $number): void
    {
        $this->assertGreaterThan(0, $number);
    }

    /**
     * A data set that isn't an array is reported on its own line. Mago's "less specific" report on the
     * generator is removed.
     */
    #[DataProviderClosure(static function (): iterable {
        // @mago-expect analysis:phpunit/invalid-data-provider
        yield 1;
    })]
    public function testScalarDataSet(int $number): void
    {
        $this->assertGreaterThan(0, $number);
    }

    /**
     * Mago's "less specific" report on a pure callable of a method declared `: array` is removed.
     */
    #[DataProviderClosure(self::pureRows(...))]
    public function testPureCallable(int $number): void
    {
        $this->assertGreaterThan(0, $number);
    }

    /**
     * Mago's report stays for a value that isn't a closure.
     */
    // @mago-expect analysis:invalid-argument
    #[DataProviderClosure('words')]
    public function testString(int $number): void
    {
        $this->assertGreaterThan(0, $number);
    }

    /**
     * An array callable isn't a closure either.
     */
    // @mago-expect analysis:invalid-argument
    #[DataProviderClosure([self::class, 'pureRows'])]
    public function testArrayCallable(int $number): void
    {
        $this->assertGreaterThan(0, $number);
    }

    /**
     * A first-class callable of the class is read like a provider method.
     */
    #[DataProviderClosure(self::words(...))]
    public function testCallable(int $number): void
    {
        $this->assertGreaterThan(0, $number);
    }

    /**
     * Values in a nested closure, a `return` after `yield`, and the rows of
     * `yield from` are handled like in a provider method.
     */
    #[DataProviderClosure(static function (): iterable {
        $make = static function (): array {
            return ['nested'];
        };
        yield [1];
        yield from [[2], [3]];

        // @mago-expect analysis:hidden-generator-return
        return [$make()];
    })]
    public function testBody(int $number): void
    {
        $this->assertGreaterThan(0, $number);
    }

    /**
     * The same key in a closure and a provider method is reported once.
     */
    #[DataProvider('keyed')]
    #[DataProviderClosure(static function (): iterable {
        // @mago-expect analysis:phpunit/invalid-data-provider
        yield 'same' => [2];
    })]
    public function testSameKey(int $number): void
    {
        $this->assertGreaterThan(0, $number);
    }

    #[DataProviderClosure(static function (): iterable {
        // @mago-expect analysis:phpunit/invalid-data-provider
        yield '' => [1];
    })]
    public function testEmptyKey(int $number): void
    {
        $this->assertGreaterThan(0, $number);
    }

    /**
     * A variadic test takes any number of values.
     */
    #[DataProviderClosure(static function (): iterable {
        yield [1, 2, 3];
    }, self::VALIDATE)]
    public function testVariadic(int ...$numbers): void
    {
        $this->assertCount(3, $numbers);
    }

    #[DataProviderClosure(static function (int ...$extra): array {
        return [[count($extra) + 1]];
    })]
    public function testVariadicParameter(int $number): void
    {
        $this->assertGreaterThan(0, $number);
    }

    #[DataProvider('none')]
    #[DataProviderClosure(static function (): array {
        // @mago-expect analysis:phpunit/invalid-data-provider
        return [];
    })]
    public function testBothEmpty(int $number): void
    {
        $this->assertGreaterThan(0, $number);
    }

    // @mago-expect analysis:phpunit/invalid-data-provider
    // @mago-expect analysis:invalid-static-method-access
    // @mago-expect analysis:no-value
    #[DataProviderClosure(self::instanceRows(...))]
    public function testInstanceMethod(int $number): void
    {
        $this->assertGreaterThan(0, $number);
    }

    /**
     * The test class can be named by its short name or its full name.
     */
    #[DataProviderClosure(ClosureProviderTest::shortRows(...))]
    public function testShortName(int $number): void
    {
        $this->assertGreaterThan(0, $number);
    }

    #[DataProviderClosure(\Corpus\ClosureProviderTest::fullRows(...))]
    public function testFullName(int $number): void
    {
        $this->assertGreaterThan(0, $number);
    }

    /**
     * Another class can be named by an alias or its full name.
     */
    #[DataProviderClosure(AliasedClosureRows::aliasRows(...))]
    public function testAlias(int $number): void
    {
        $this->assertGreaterThan(0, $number);
    }

    #[DataProviderClosure(\Corpus\OtherClosureRows::fullRows(...))]
    public function testOtherFullName(int $number): void
    {
        $this->assertGreaterThan(0, $number);
    }

    /**
     * A provider named twice by one test is checked once.
     */
    #[DataProvider('twiceRows')]
    #[DataProviderClosure(self::twiceRows(...))]
    public function testTwice(int $number): void
    {
        $this->assertGreaterThan(0, $number);
    }

    /**
     * PHP can't create a closure of a private method of another class, so its data isn't checked.
     */
    // @mago-expect analysis:invalid-method-access
    #[DataProviderClosure(OtherClosureRows::privateRows(...))]
    public function testOtherPrivate(int $number): void
    {
        $this->assertGreaterThan(0, $number);
    }

    /**
     * A callable of another class is followed to its method.
     */
    #[DataProviderClosure(OtherClosureRows::rows(...))]
    public function testOtherClass(int $number): void
    {
        $this->assertGreaterThan(0, $number);
    }

    /**
     * The method of another class must be static too.
     */
    // @mago-expect analysis:phpunit/invalid-data-provider
    // @mago-expect analysis:invalid-static-method-access
    // @mago-expect analysis:no-value
    #[DataProviderClosure(OtherClosureRows::otherInstanceRows(...))]
    public function testOtherClassInstance(int $number): void
    {
        $this->assertGreaterThan(0, $number);
    }

    /**
     * @return array<array{int}>
     */
    public function instanceRows(): array
    {
        return [[1]];
    }

    /**
     * @return array<array{int}>
     */
    public static function withParameter(int $number): array
    {
        return [[$number]];
    }

    public const VALIDATE = true;

    /**
     * @return iterable<array{string}>
     */
    public static function shortRows(): iterable
    {
        // @mago-expect analysis:phpunit/data-provider-mismatch
        yield ['word'];
    }

    /**
     * @return iterable<array{string}>
     */
    public static function fullRows(): iterable
    {
        // @mago-expect analysis:phpunit/data-provider-mismatch
        yield ['word'];
    }

    /**
     * @return array<array{string}>
     */
    public static function twiceRows(): array
    {
        // @mago-expect analysis:phpunit/data-provider-mismatch(1)
        return [['word']];
    }

    /**
     * Data sets of a pure method.
     *
     * @pure
     */
    public static function pureRows(): array
    {
        return [[1]];
    }

    /**
     * Numbers, which aren't data sets.
     *
     * @return list<int>
     */
    public static function plainNumbers(): array
    {
        return [1];
    }

    /**
     * @return iterable<array{string}>
     */
    public static function words(): iterable
    {
        // @mago-expect analysis:phpunit/data-provider-mismatch
        yield ['word'];
    }

    /**
     * @return iterable<array{int}>
     */
    public static function keyed(): iterable
    {
        yield 'same' => [1];
    }

    /**
     * @return array<array{int}>
     */
    public static function none(): array
    {
        // @mago-expect analysis:phpunit/invalid-data-provider
        return [];
    }

    /**
     * @return iterable<array{int}>
     */
    public static function numbers(): iterable
    {
        yield [1];
    }
}

final class OtherClosureRows
{
    /**
     * @return array<array{string}>
     */
    public static function rows(): array
    {
        // @mago-expect analysis:phpunit/data-provider-mismatch
        return [['word']];
    }

    /**
     * @return array<array{int}>
     */
    public function otherInstanceRows(): array
    {
        return [[1]];
    }

    /**
     * @return array<array{string}>
     */
    public static function rowsFor(string $name): array
    {
        return [[$name]];
    }

    /**
     * @return array<array{string}>
     */
    private static function privateRows(): array
    {
        return [['word']];
    }

    /**
     * @return array<array{string}>
     */
    public static function aliasRows(): array
    {
        // @mago-expect analysis:phpunit/data-provider-mismatch
        return [['word']];
    }

    /**
     * @return array<array{string}>
     */
    public static function fullRows(): array
    {
        // @mago-expect analysis:phpunit/data-provider-mismatch
        return [['word']];
    }
}

trait ClosureProviderTraitRows
{
    /**
     * @return array<array{string}>
     */
    private static function traitPrivateRows(): array
    {
        // @mago-expect analysis:phpunit/data-provider-mismatch
        return [['word']];
    }

    /**
     * @return array<array{string}>
     */
    protected static function traitProtectedRows(): array
    {
        // @mago-expect analysis:phpunit/data-provider-mismatch
        return [['word']];
    }
}

/**
 * A private or protected method of a trait used by the test class can be named by a callable.
 */
final class ClosureProviderTraitTest extends TestCase
{
    use ClosureProviderTraitRows;

    #[DataProviderClosure(self::traitPrivateRows(...))]
    public function testTraitPrivate(int $number): void
    {
        $this->assertGreaterThan(0, $number);
    }

    #[DataProviderClosure(self::traitProtectedRows(...))]
    public function testTraitProtected(int $number): void
    {
        $this->assertGreaterThan(0, $number);
    }
}

/**
 * A class that isn't related to the test classes and uses the trait.
 */
final class ClosureProviderTraitUser
{
    use ClosureProviderTraitRows;
}

abstract class ClosureProviderTraitBase extends TestCase
{
    use ClosureProviderTraitRows;
}

/**
 * PHP can't create a closure of a private method of the parent's trait, or of a protected method of an unrelated class, so their data isn't checked.
 */
final class ClosureProviderTraitChildTest extends ClosureProviderTraitBase
{
    // @mago-expect analysis:invalid-argument
    // @mago-expect analysis:invalid-method-access
    #[DataProviderClosure(parent::traitPrivateRows(...))]
    public function testParentTraitPrivate(int $number): void
    {
        $this->assertGreaterThan(0, $number);
    }

    // @mago-expect analysis:invalid-method-access
    #[DataProviderClosure(ClosureProviderTraitUser::traitProtectedRows(...))]
    public function testUnrelatedProtected(int $number): void
    {
        $this->assertGreaterThan(0, $number);
    }
}

abstract class ClosureProviderBase extends TestCase
{
    /**
     * @return array<array{string}>
     */
    public static function parentRows(): array
    {
        // @mago-expect analysis:phpunit/data-provider-mismatch
        return [['word']];
    }
}

final class ClosureProviderParentTest extends ClosureProviderBase
{
    /**
     * A `parent::` callable is followed to the parent's method.
     */
    #[DataProviderClosure(parent::parentRows(...))]
    public function testParent(int $number): void
    {
        $this->assertGreaterThan(0, $number);
    }
}

// Corpus: PHPUnit 13.5 and later.
/**
 * Closures that PHPUnit can't use. PHPUnit 13.5 documents the closure's type,
 * so they're reported by Mago.
 */
final class ClosureProviderSignatureTest extends TestCase
{
    // @mago-expect analysis:invalid-argument
    #[DataProviderClosure(static function (int $first): array {
        return [[$first]];
    })]
    public function testRequiredParameter(int $number): void
    {
        $this->assertGreaterThan(0, $number);
    }

    // @mago-expect analysis:invalid-argument
    #[DataProviderClosure(static function (): int {
        return 1;
    })]
    public function testNotIterable(int $number): void
    {
        $this->assertGreaterThan(0, $number);
    }

    // @mago-expect analysis:possibly-invalid-argument
    #[DataProviderClosure(static function (): void {})]
    public function testVoid(int $number): void
    {
        $this->assertGreaterThan(0, $number);
    }

    // @mago-expect analysis:invalid-argument
    #[DataProviderClosure(ClosureProviderTest::withParameter(...))]
    public function testMethodWithParameter(int $number): void
    {
        $this->assertGreaterThan(0, $number);
    }

    /**
     * PHPUnit calls the closure without arguments, so the data of a method with a required parameter isn't checked.
     */
    // @mago-expect analysis:invalid-argument
    #[DataProviderClosure(OtherClosureRows::rowsFor(...))]
    public function testOtherRequiredParameter(int $number): void
    {
        $this->assertGreaterThan(0, $number);
    }

    /**
     * A data set that isn't an array is reported twice: by Mago on the closure, and by the extension on the data set.
     */
    // @mago-expect analysis:invalid-argument
    #[DataProviderClosure(static function (): array {
        // @mago-expect analysis:phpunit/invalid-data-provider
        return [1, 2];
    })]
    public function testReturnedScalarDataSets(int $number): void
    {
        $this->assertGreaterThan(0, $number);
    }

    /**
     * Data sets returned by a call aren't read by the extension. Mago reports them by their type.
     */
    // @mago-expect analysis:invalid-argument
    #[DataProviderClosure(static function (): array {
        return ClosureProviderTest::plainNumbers();
    })]
    public function testDataSetsFromCall(int $number): void
    {
        $this->assertGreaterThan(0, $number);
    }
}

// Corpus: PHPUnit 13.4 and earlier.
/**
 * The same closures without the type documented by PHPUnit 13.5. They're
 * reported by the extension.
 */
final class ClosureProviderOwnSignatureTest extends TestCase
{
    // @mago-expect analysis:phpunit/invalid-data-provider
    #[DataProviderClosure(static function (int $first): array {
        return [[$first]];
    })]
    public function testRequiredParameter(int $number): void
    {
        $this->assertGreaterThan(0, $number);
    }

    // @mago-expect analysis:phpunit/invalid-data-provider
    #[DataProviderClosure(static function (): int {
        return 1;
    })]
    public function testNotIterable(int $number): void
    {
        $this->assertGreaterThan(0, $number);
    }

    // @mago-expect analysis:phpunit/invalid-data-provider
    #[DataProviderClosure(static function (): void {})]
    public function testVoid(int $number): void
    {
        $this->assertGreaterThan(0, $number);
    }

    // @mago-expect analysis:phpunit/invalid-data-provider
    #[DataProviderClosure(ClosureProviderTest::withParameter(...))]
    public function testMethodWithParameter(int $number): void
    {
        $this->assertGreaterThan(0, $number);
    }

    /**
     * PHPUnit calls the closure without arguments, so the data of a method with a required parameter isn't checked.
     */
    // @mago-expect analysis:phpunit/invalid-data-provider
    #[DataProviderClosure(OtherClosureRows::rowsFor(...))]
    public function testOtherRequiredParameter(int $number): void
    {
        $this->assertGreaterThan(0, $number);
    }

    #[DataProviderClosure(static function (): array {
        // @mago-expect analysis:phpunit/invalid-data-provider
        return [1, 2];
    })]
    public function testReturnedScalarDataSets(int $number): void
    {
        $this->assertGreaterThan(0, $number);
    }

    /**
     * Data sets returned by a call aren't read by the extension, so they aren't checked.
     */
    #[DataProviderClosure(static function (): array {
        return ClosureProviderTest::plainNumbers();
    })]
    public function testDataSetsFromCall(int $number): void
    {
        $this->assertGreaterThan(0, $number);
    }
}
