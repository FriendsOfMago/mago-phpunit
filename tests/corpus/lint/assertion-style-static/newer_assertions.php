<?php

use PHPUnit\Framework\TestCase;

/**
 * @file
 * Assertions and constraint factories of PHPUnit 11.5 to 13.
 */
final class NewerAssertionsTest extends TestCase
{
    public function testNewer(array $values): void
    {
        // @mago-expect lint:phpunit/assertion-style-static
        $this->assertContainsOnlyInt($values);
        // @mago-expect lint:phpunit/assertion-style-static
        $this->assertContainsNotOnlyString($values);
        // @mago-expect lint:phpunit/assertion-style-static
        self::assertArraysAreIdenticalIgnoringOrder($values, $values);
        // @mago-expect lint:phpunit/assertion-style-static
        $this->assertStringEqualsStringIgnoringWhitespace('a', 'a');
        // @mago-expect lint:phpunit/assertion-style-static(2)
        $this->assertThat($values, $this->containsOnlyInt());
        // @mago-expect lint:phpunit/assertion-style-static(2)
        $this->assertThat($values, $this->isInt());
    }
}
