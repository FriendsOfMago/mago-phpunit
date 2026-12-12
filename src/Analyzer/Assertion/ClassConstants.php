<?php

declare(strict_types=1);

namespace MagoPHPUnit\Analyzer\Assertion;

use PhpToken;

use function array_pop;
use function array_slice;
use function count;
use function in_array;
use function preg_match;
use function str_contains;
use function strtolower;

/**
 * Finds class constants narrowed wrongly by Mago in the text of an argument.
 *
 * A constant read by its class name, as in `self::LIST` or `Foo::LIST`,
 * keeps its type in Mago after it's narrowed. Mago turns the other forms
 * into `mixed` or narrows them from the wrong value, so the extension
 * doesn't narrow them.
 *
 * @internal
 *
 * @mago-expect lint:cyclomatic-complexity
 */
final class ClassConstants
{
    /**
     * The assignment operators.
     */
    private const ASSIGNMENTS = ['=', '??=', '+=', '-=', '*=', '/=', '.=', '%=', '**=', '&=', '|=', '^=', '<<=', '>>='];

    /**
     * A name after one of these tokens is a property, a constant or an enum case, not a class name.
     */
    private const MEMBER_ACCESS = ['->', '?->', '::'];

    private function __construct() {}

    /**
     * Whether the expression ends in a class constant narrowed wrongly by Mago.
     *
     * Mago turns these constants into `mixed` after an assertion:
     *
     * - A constant with its class read from a value, such as `$this::LIST`,
     *   `$this->holder::LIST`, `Foo::$holder::LIST` or `Suit::Hearts::NAMES`.
     * - A dynamic constant, such as `Foo::{$name}`.
     *
     * In a class that isn't final, `static::LIST` is narrowed from the value
     * in the class that holds the code, and the values of subclasses are
     * lost. The extension can't tell whether that class is final, so
     * `static::LIST` is skipped in every class.
     *
     * Closing parentheses and element reads at the end are left out, so
     * `($this::LIST)` and `$this::LIST['a']` count. An expression with an
     * assignment, such as `$x = $this::LIST`, doesn't count.
     */
    public static function isNarrowedWrongly(string $expression): bool
    {
        if (!str_contains($expression, '::')) {
            return false;
        }

        $tokens = [];
        foreach (PhpToken::tokenize('<?php ' . $expression) as $token) {
            if ($token->isIgnorable()) {
                continue;
            }

            // Mago narrows the variable of an assignment such as `$x = Foo::LIST` fine.
            if (in_array($token->text, self::ASSIGNMENTS, strict: true)) {
                return false;
            }

            $tokens[] = $token->text;
        }

        $tokens = self::withoutTrailingParts($tokens);
        $last = count($tokens) - 1;
        if ($last < 2) {
            return false;
        }

        if ($tokens[$last] === '}') {
            $opening = self::opening($tokens, open: '{', close: '}');

            return $opening !== null && $opening > 0 && $tokens[$opening - 1] === '::';
        }

        // A name after `::` is a constant. `Foo::$name` is a static property.
        if ($tokens[$last - 1] !== '::' || $tokens[$last][0] === '$') {
            return false;
        }

        return strtolower($tokens[$last - 2]) === 'static' || !self::isClassName($tokens, $last - 2);
    }

    /**
     * Returns the tokens without the closing parentheses and element reads at the end, such as `)` or `['a']`.
     *
     * @param list<string> $tokens
     *
     * @return list<string>
     */
    private static function withoutTrailingParts(array $tokens): array
    {
        while ($tokens !== []) {
            $last = count($tokens) - 1;
            if ($tokens[$last] === ')') {
                array_pop($tokens);

                continue;
            }

            $opening = $tokens[$last] === ']' ? self::opening($tokens, open: '[', close: ']') : null;
            if ($opening === null) {
                return $tokens;
            }

            $tokens = array_slice($tokens, offset: 0, length: $opening);
        }

        return $tokens;
    }

    /**
     * Returns the position of the opening token of the group closed by the last token, or null when the group isn't balanced.
     *
     * @param list<string> $tokens
     */
    private static function opening(array $tokens, string $open, string $close): ?int
    {
        $depth = 0;
        for ($index = count($tokens) - 1; $index >= 0; $index--) {
            $depth += match ($tokens[$index]) {
                $close => 1,
                $open => -1,
                default => 0,
            };
            if ($depth === 0) {
                return $index;
            }
        }

        return null;
    }

    /**
     * Whether the token at the position is a class name, and not a property, a constant or an enum case.
     *
     * @param list<string> $tokens
     */
    private static function isClassName(array $tokens, int $position): bool
    {
        $name = $tokens[$position] ?? '';
        $before = $tokens[$position - 1] ?? '';

        return (
            preg_match('/^\\\\?[A-Za-z_\x80-\xff][A-Za-z0-9_\x80-\xff\\\\]*$/', $name) === 1
            && !in_array($before, self::MEMBER_ACCESS, strict: true)
        );
    }
}
