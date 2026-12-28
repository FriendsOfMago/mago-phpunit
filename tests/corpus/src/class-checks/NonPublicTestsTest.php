<?php

/**
 * @file
 * Test methods that aren't run, since they aren't public.
 */

declare(strict_types=1);

namespace Corpus;

use PHPUnit\Framework\Attributes\Depends;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

/**
 * A comment in the method's header doesn't hide it.
 */
final class NonPublicTestWithACommentTest extends TestCase
{
    #[TestWith([1])]
    // @mago-expect analysis:phpunit/non-public-test
    // @mago-expect analysis:unused-method
    private /* {see testTwo()}; */ static function /* (note) */ testOne(int $number): void
    {
        self::assertGreaterThan(0, $number);
    }
}

final class NonPublicTestsTest extends TestCase
{
    #[Test]
    public function runs(): void
    {
        $this->assertTrue($this->helper());
        $this->testHelper();
    }

    #[Test]
    // @mago-expect analysis:phpunit/non-public-test
    // @mago-expect analysis:unused-method
    protected function protectedTest(): void
    {
        $this->addToAssertionCount(1);
    }

    #[Test]
    // @mago-expect analysis:phpunit/non-public-test
    // @mago-expect analysis:unused-method
    private function privateTest(): void
    {
        $this->addToAssertionCount(1);
    }

    /**
     * The method is run as a hook.
     */
    #[Test]
    #[\PHPUnit\Framework\Attributes\Before]
    protected function alsoAHook(): void {}

    /**
     * A data set is only given to a test, so this method was meant to be one.
     */
    #[TestWith([1])]
    // @mago-expect analysis:phpunit/non-public-test
    // @mago-expect analysis:unused-method
    protected function testWithData(int $number): void
    {
        $this->assertGreaterThan(0, $number);
    }

    #[Depends('runs')]
    // @mago-expect analysis:phpunit/non-public-test
    // @mago-expect analysis:unused-method
    protected function testDepending(): void
    {
        $this->addToAssertionCount(1);
    }

    /**
     * PHPUnit only reads its method attributes on a test.
     */
    #[Group('slow')]
    // @mago-expect analysis:phpunit/non-public-test
    // @mago-expect analysis:unused-method
    protected function testGrouped(): void
    {
        $this->addToAssertionCount(1);
    }

    /**
     * A non-public method with the `test` prefix is often a helper of a public test.
     */
    protected function testHelper(): void
    {
        $this->addToAssertionCount(1);
    }

    private function helper(): bool
    {
        return true;
    }
}

/**
 * The only PHPUnit attribute of the class is on a non-public test.
 */
final class NonPublicGroupedTest extends TestCase
{
    public function testRuns(): void
    {
        $this->addToAssertionCount(1);
    }

    #[Group('slow')]
    // @mago-expect analysis:phpunit/non-public-test
    // @mago-expect analysis:unused-method
    protected function testGrouped(): void
    {
        $this->addToAssertionCount(1);
    }
}

/**
 * A test method of a trait isn't checked.
 */
trait NonPublicTestRows
{
    #[Test]
    protected function fromTrait(): void {}
}

final class NonPublicTraitTestsTest extends TestCase
{
    use NonPublicTestRows;

    public function testOne(): void
    {
        $this->addToAssertionCount(1);
    }
}

// Corpus: PHPUnit 11 and earlier.

final class NonPublicTaggedTestsTest extends TestCase
{
    public static function rows(): array
    {
        return [[1]];
    }

    /**
     * @depends testTaggedProvider
     */
    // @mago-expect analysis:phpunit/non-public-test
    // @mago-expect analysis:unused-method
    protected function testTaggedDependency(): void
    {
        $this->addToAssertionCount(1);
    }

    /**
     * @testWith [1]
     */
    // @mago-expect analysis:phpunit/non-public-test
    // @mago-expect analysis:unused-method
    protected function testTaggedData(int $number): void
    {
        $this->assertGreaterThan(0, $number);
    }

    /**
     * @dataProvider rows
     */
    // @mago-expect analysis:phpunit/non-public-test
    // @mago-expect analysis:unused-method
    protected function testTaggedProvider(int $number): void
    {
        $this->assertGreaterThan(0, $number);
    }

    /**
     * @test
     */
    // @mago-expect analysis:phpunit/non-public-test
    // @mago-expect analysis:unused-method
    protected function tagged(): void
    {
        $this->addToAssertionCount(1);
    }

    /**
     * Mail goes to me@test.com.
     */
    protected function notTagged(): void
    {
        $this->addToAssertionCount(1);
    }

    public function testOne(): void
    {
        $this->notTagged();
    }
}
