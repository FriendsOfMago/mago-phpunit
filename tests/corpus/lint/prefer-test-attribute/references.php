<?php

use PHPUnit\Framework\Attributes\Depends;
use PHPUnit\Framework\TestCase;

/**
 * @file
 * A method whose old name is used elsewhere in the class is reported without a fix.
 */
final class ReferencesTest extends TestCase
{
    // Corpus: reported without a fix.
    // @mago-expect lint:phpunit/prefer-test-attribute
    public function testCreate(): int
    {
        return 1;
    }

    // Corpus: reported without a fix.
    // @mago-expect lint:phpunit/prefer-test-attribute
    #[Depends('testCreate')]
    public function testUse(int $id): void {}

    /**
     * @depends testUse
     */
    // Corpus: reported without a fix.
    // @mago-expect lint:phpunit/prefer-test-attribute
    public function testThird(): void {}

    // Corpus: reported with 2 edits.
    // @mago-expect lint:phpunit/prefer-test-attribute
    public function testCallsOther(): void
    {
        $this->testThird();
    }

    /**
     * Runs after testOnlyInComments().
     */
    // Corpus: reported with 2 edits.
    // @mago-expect lint:phpunit/prefer-test-attribute
    public function testOnlyInComments(): void
    {
        // testOnlyInComments() is only named in comments.
    }

    /**
     * @dataProvider testRows
     */
    // Corpus: reported with 2 edits.
    // @mago-expect lint:phpunit/prefer-test-attribute
    public function testTagProvided(int $value): void {}

    // Corpus: reported without a fix.
    // @mago-expect lint:phpunit/prefer-test-attribute
    public static function testRows(): iterable
    {
        yield [1];
    }

    // `TestCase` and `TestKernel` don't have the case of the method names.
    // Corpus: reported with 2 edits.
    // @mago-expect lint:phpunit/prefer-test-attribute
    public function testCase(): void {}

    // Corpus: reported with 2 edits.
    // @mago-expect lint:phpunit/prefer-test-attribute
    public function testKernel(): void
    {
        self::assertInstanceOf(TestKernel::class, new TestKernel());
    }
}
