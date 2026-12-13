<?php

use PHPUnit\Framework\TestCase;

final class SpecificEdgesTest extends TestCase
{
    /**
     * @param list<mixed> $rest
     */
    public function testEdges(mixed $value, array $rest): void
    {
        // There's no fix when an argument is unpacked.
        // Corpus: reported without a fix.
        // @mago-expect lint:phpunit/use-specific-assertions
        self::assertSame(null, ...$rest);
        // The fix is kept when a nested call has named arguments.
        // Corpus: reported with 2 edits.
        // @mago-expect lint:phpunit/use-specific-assertions
        self::assertSame(null, self::id(a: 1, b: $value));
        // There's no fix when the assertion has named arguments.
        // Corpus: reported without a fix.
        // @mago-expect lint:phpunit/use-specific-assertions
        self::assertSame(expected: $value, actual: null);
        // Corpus: reported with 2 edits.
        // @mago-expect lint:phpunit/use-specific-assertions
        self::assertSame($value, null, 'The value is null.');
        // Corpus: reported with 2 edits.
        // @mago-expect lint:phpunit/use-specific-assertions
        self::assertSame(null, $value, 'The value is null.');
        // A literal in parentheses isn't read, the same as in Mago's built-in rule.
        self::assertSame((null), $value);
        self::assertSame($value, (true));
    }

    private static function id(int $a, mixed $b): mixed
    {
        return $b;
    }
}
