<?php

use PHPUnit\Framework\TestCase;

/**
 * @file
 * A new name of a non-private `TestCase` or `Assert` method would override it. `count()` is final.
 */
final class InheritedNamesTest extends TestCase
{
    // Corpus: reported without a fix.
    // @mago-expect lint:phpunit/prefer-test-attribute
    public function testCount(): void {}

    // Corpus: reported without a fix.
    // @mago-expect lint:phpunit/prefer-test-attribute
    public function testSetUp(): void {}

    // Corpus: reported without a fix.
    // @mago-expect lint:phpunit/prefer-test-attribute
    public function testName(): void {}

    // Corpus: reported without a fix.
    // @mago-expect lint:phpunit/prefer-test-attribute
    public function test_assertTrue(): void {}

    // Corpus: reported without a fix.
    // @mago-expect lint:phpunit/prefer-test-attribute
    public function testIsInt(): void {}

    // `returnValue()` is a method of `TestCase` on PHPUnit 10.5 and 11.5 only.
    // Corpus: reported without a fix.
    // @mago-expect lint:phpunit/prefer-test-attribute
    public function testReturnValue(): void {}

    // Corpus: reported without a fix.
    // @mago-expect lint:phpunit/prefer-test-attribute
    public function testCreateMock(): void {}

    // `attribute()` was removed before PHPUnit 10.5.
    // Corpus: reported with 2 edits.
    // @mago-expect lint:phpunit/prefer-test-attribute
    public function testAttribute(): void {}

    // Corpus: reported with 2 edits.
    // @mago-expect lint:phpunit/prefer-test-attribute
    public function testCounter(): void {}
}
