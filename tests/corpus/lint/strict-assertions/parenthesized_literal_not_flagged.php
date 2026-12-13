<?php

use PHPUnit\Framework\TestCase;

final class Test extends TestCase
{
    public function testFoo(): void
    {
        // A literal in parentheses isn't read, the same as in Mago's built-in rule.
        self::assertEquals((1), $result);
        self::assertEquals($result, ('a'));
    }
}
