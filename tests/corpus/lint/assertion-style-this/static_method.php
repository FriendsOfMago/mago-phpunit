<?php

use PHPUnit\Framework\TestCase;

final class StaticMethodStyleTest extends TestCase
{
    public static function testStaticMethodSkipped(): void
    {
        self::assertSame(1, 1);
        static::assertTrue(true);
    }

    public function testInstanceMethodChecked(): void
    {
        // @mago-expect lint:phpunit/assertion-style-this
        self::assertSame(1, 1);
        // @mago-expect lint:phpunit/assertion-style-this
        static::assertTrue(true);
        $this->assertTrue(true);
    }
}
