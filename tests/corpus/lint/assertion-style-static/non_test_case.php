<?php

use PHPUnit\Framework\TestCase;

class PlainHelper
{
    public function testUnrelated(): void
    {
        $this->assertEquals(1, 1);
        self::assertTrue(true);
    }
}

enum SampleEnum
{
    case One;

    public function testEnumMethod(): void
    {
        self::assertTrue(true);
    }
}

class CrossFileTestCaseChild extends ExternalBaseTestCase
{
    public function testExternalParentStillChecked(): void
    {
        // @mago-expect lint:phpunit/assertion-style-static
        $this->assertTrue(true);
        // @mago-expect lint:phpunit/assertion-style-static
        self::assertFalse(false);
    }

    public static function testStaticMethodStillChecked(): void
    {
        // @mago-expect lint:phpunit/assertion-style-static
        self::assertTrue(true);
        static::assertTrue(true);
    }
}

trait SharedTestTrait
{
    public function testInTrait(): void
    {
        // @mago-expect lint:phpunit/assertion-style-static
        $this->assertTrue(true);
    }
}

final class DirectTestCaseChild extends TestCase
{
    public function testDirectChild(): void
    {
        // @mago-expect lint:phpunit/assertion-style-static
        $this->assertTrue(true);
    }
}

if (class_exists(TestCase::class)) {
    abstract class CompatTestCase extends TestCase {}
} else {
    abstract class CompatTestCase {}
}

final class CompatUserTest extends CompatTestCase
{
    public function testConditionalParentStillChecked(): void
    {
        // @mago-expect lint:phpunit/assertion-style-static
        $this->assertTrue(true);
    }
}
