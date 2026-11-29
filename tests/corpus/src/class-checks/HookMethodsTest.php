<?php

/**
 * @file
 * Hook methods that aren't run, or that can't be called, by PHPUnit.
 */

declare(strict_types=1);

namespace Corpus;

use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\AfterClass;
use PHPUnit\Framework\Attributes\Before;
use PHPUnit\Framework\Attributes\BeforeClass;
use PHPUnit\Framework\Attributes\PostCondition;
use PHPUnit\Framework\Attributes\PreCondition;
use PHPUnit\Framework\TestCase;

final class ClassHookMethodsTest extends TestCase
{
    #[BeforeClass]
    public static function prepareClass(): void {}

    #[AfterClass]
    public static function cleanUpClass(): void {}

    #[BeforeClass]
    // @mago-expect analysis:phpunit/invalid-hook-method
    public function notStatic(): void {}

    #[AfterClass]
    // @mago-expect analysis:phpunit/invalid-hook-method
    // @mago-expect analysis:unused-method
    protected static function notPublic(): void {}

    #[BeforeClass]
    // @mago-expect analysis:phpunit/invalid-hook-method
    // @mago-expect analysis:unused-method
    private function neither(): void {}

    /**
     * The method is still run before each test.
     */
    #[BeforeClass]
    #[Before]
    // @mago-expect analysis:phpunit/invalid-hook-method
    public function both(): void {}

    /**
     * A static `#[Before]` method is run.
     */
    #[Before]
    public static function staticBefore(): void {}

    #[Before]
    protected function prepare(): void {}

    public function testOne(): void
    {
        $this->addToAssertionCount(1);
    }
}

abstract class PrivateParentHookMethodsBase extends TestCase
{
    /**
     * A private method of a parent class isn't listed for a subclass, so PHPUnit skips it without an error.
     */
    #[BeforeClass]
    // @mago-expect analysis:phpunit/invalid-hook-method
    // @mago-expect analysis:unused-method
    private static function prepareClass(): void {}

    #[AfterClass]
    // @mago-expect analysis:phpunit/invalid-hook-method
    protected static function cleanUpClass(): void {}

    #[Before]
    // @mago-expect analysis:phpunit/invalid-hook-method
    private function prepare(): void {}

    #[PostCondition]
    // @mago-expect analysis:phpunit/invalid-hook-method
    private function check(): void {}

    #[After]
    protected function cleanUp(): void {}
}

final class PrivateParentHookMethodsTest extends PrivateParentHookMethodsBase
{
    public function testOne(): void
    {
        $this->addToAssertionCount(1);
    }
}

// Corpus: PHPUnit 12 and earlier.

final class PrivateOwnHookMethodsTest extends TestCase
{
    #[Before]
    // @mago-expect analysis:phpunit/invalid-hook-method
    private function prepare(): void {}

    #[PreCondition]
    // @mago-expect analysis:phpunit/invalid-hook-method
    private function check(): void {}

    public function testOne(): void
    {
        $this->addToAssertionCount(1);
    }
}

// Corpus: PHPUnit 11 and earlier.

final class TaggedHookMethodsTest extends TestCase
{
    /**
     * @beforeClass
     */
    // @mago-expect analysis:phpunit/invalid-hook-method
    public function notStatic(): void {}

    /**
     * @before
     */
    // @mago-expect analysis:phpunit/invalid-hook-method
    private function prepare(): void {}

    /**
     * @after
     */
    protected function cleanUp(): void {}

    public function testOne(): void
    {
        $this->addToAssertionCount(1);
    }
}
