<?php

declare(strict_types=1);

namespace MagoPHPUnit\Tests;

use MagoPHPUnit\Analyzer\Support\TraversableDouble;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(TraversableDouble::class)]
final class TraversableDoubleTest extends TestCase
{
    /**
     * Matches the five `Iterator` methods case-insensitively.
     */
    public function testIsIteratorMethod(): void
    {
        foreach (['current', 'key', 'next', 'rewind', 'valid', 'CURRENT', 'Rewind'] as $method) {
            self::assertTrue(TraversableDouble::isIteratorMethod($method));
        }

        self::assertFalse(TraversableDouble::isIteratorMethod('getIterator'));
        self::assertFalse(TraversableDouble::isIteratorMethod('count'));
    }
}
