<?php

use PHPUnit\Framework\TestCase;

final class InvalidAndCollidingNamesTest extends TestCase
{
    public function test_123(): void {}

    public function test_0_starts_with_digit(): void {}

    public function test___construct(): void {}

    public function test___toString(): void {}

    public function testFoo(): void {}

    public function foo(): void {}

    public function testCaseInsensitive(): void {}

    private function CASEINSENSITIVE(): void {}

    public function testBar(): void {}

    public function test_bar(): void {}

    // @mago-expect lint:phpunit/prefer-test-attribute
    public function testSafe(): void {}
}

abstract class AbstractContractTest extends TestCase
{
    // The abstract method and its overrides are all renamed, so the classes still load.
    // @mago-expect lint:phpunit/prefer-test-attribute
    abstract public function testContract(): void;

    // `class()` is a valid method name.
    // @mago-expect lint:phpunit/prefer-test-attribute
    public function testClass(): void {}
}
