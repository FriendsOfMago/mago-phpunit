<?php

declare(strict_types=1);

namespace MagoPHPUnit\Internal\Text;

use PhpToken;

use function array_key_last;
use function array_pop;
use function count;
use function in_array;
use function ord;

use const T_AMPERSAND_FOLLOWED_BY_VAR_OR_VARARG;
use const T_AS;
use const T_CATCH;
use const T_COALESCE_EQUAL;
use const T_DOUBLE_COLON;
use const T_ENCAPSED_AND_WHITESPACE;
use const T_FN;
use const T_FOREACH;
use const T_FUNCTION;
use const T_INLINE_HTML;
use const T_LIST;
use const T_STRING;
use const T_VARIABLE;

/**
 * Finds whether a piece of code gives a variable a new value.
 *
 * @internal
 *
 * @mago-expect lint:cyclomatic-complexity
 */
final class VariableWrites
{
    /**
     * A bracket that sets every variable in it: the parameters of a function, a `catch`, or a `foreach` after its `as`.
     */
    private const BINDING = 'binding';

    /**
     * The bracket of a `foreach` before its `as`.
     */
    private const LOOP = 'loop';

    /**
     * An array or a `list()`, which sets its variables when a `=` follows it.
     */
    private const ITEMS = 'items';

    /**
     * An array or a `list()` that has the variable as an item.
     */
    private const ITEMS_WITH_VARIABLE = 'items with variable';

    private const OTHER = 'other';

    /**
     * The tokens of text, which may look like code, such as the `)` in `"f($a)"`.
     */
    private const TEXT = [T_ENCAPSED_AND_WHITESPACE, T_INLINE_HTML];

    private function __construct() {}

    /**
     * Whether the code between the offsets writes the variable, or declares another one with the same name.
     *
     * These are an assignment, also in a list, a reference, a `foreach` or
     * `catch` variable, and a parameter of a closure or of an anonymous
     * class's method.
     *
     * @param list<PhpToken> $tokens
     * @param string $name The name with its `$`.
     *
     * @mago-expect lint:halstead
     */
    public static function has(array $tokens, int $start, int $end, string $name): bool
    {
        /** @var list<string> $open The kinds of the brackets open around the token, the innermost last. */
        $open = [];
        $count = count($tokens);
        for ($i = PhpTokens::at($tokens, $start) ?? $count; $i < $count && $tokens[$i]->pos < $end; $i++) {
            $token = $tokens[$i];
            if ($token->is(self::TEXT)) {
                continue;
            }

            if (in_array($token->text, ['(', '[', '{', '#[', '${'], strict: true)) {
                $open[] = self::kind($tokens, $i);
                continue;
            }

            $last = array_key_last($open);
            if (in_array($token->text, [')', ']', '}'], strict: true)) {
                if (array_pop($open) !== self::ITEMS_WITH_VARIABLE) {
                    continue;
                }

                if (self::isAssigned($tokens, $i)) {
                    return true;
                }

                // The variable is also an item of the list around this one.
                $last = array_key_last($open);
                if ($last !== null && $open[$last] === self::ITEMS) {
                    $open[$last] = self::ITEMS_WITH_VARIABLE;
                }

                continue;
            }

            if ($token->id === T_AS && $last !== null && $open[$last] === self::LOOP) {
                $open[$last] = self::BINDING;
                continue;
            }

            if ($token->id !== T_VARIABLE || $token->text !== $name) {
                continue;
            }

            $before = PhpTokens::previous($tokens, $i - 1);
            if ($before !== null && $tokens[$before]->id === T_DOUBLE_COLON) {
                continue;
            }

            if (
                $before !== null && $tokens[$before]->id === T_AMPERSAND_FOLLOWED_BY_VAR_OR_VARARG
                || in_array(self::BINDING, $open, strict: true)
                || self::isAssigned($tokens, $i)
            ) {
                return true;
            }

            if ($last !== null && $open[$last] === self::ITEMS) {
                $open[$last] = self::ITEMS_WITH_VARIABLE;
            }
        }

        return false;
    }

    /**
     * What the opening bracket at the index is for.
     *
     * @param list<PhpToken> $tokens
     */
    private static function kind(array $tokens, int $index): string
    {
        $before = PhpTokens::previous($tokens, $index - 1);
        $previous = $before === null ? null : $tokens[$before];
        if ($tokens[$index]->text === '[') {
            // After a variable, a name or a `]`, it's an element such as `$rows[0]`.
            $isElement = $previous !== null && ($previous->is([T_VARIABLE, T_STRING]) || $previous->text === ']');

            return $isElement ? self::OTHER : self::ITEMS;
        }

        if ($before === null || $previous === null || $tokens[$index]->text !== '(') {
            return self::OTHER;
        }

        // A method can be named `list` or `foreach`, so this comes first.
        if (self::isFunction($tokens, $before)) {
            return self::BINDING;
        }

        return match ($previous->id) {
            T_LIST => self::ITEMS,
            T_FOREACH => self::LOOP,
            T_CATCH => self::BINDING,
            default => self::OTHER,
        };
    }

    /**
     * Whether the token at the index ends the `function`, `function name` or `fn` before a parameter list, also with a `&`.
     *
     * @param list<PhpToken> $tokens
     */
    private static function isFunction(array $tokens, int $index): bool
    {
        $at = self::skipReference($tokens, $index);
        if ($at === null || $tokens[$at]->is([T_FUNCTION, T_FN])) {
            return $at !== null;
        }

        // The name can be a keyword, so its token isn't checked.
        $at = PhpTokens::previous($tokens, $at - 1);
        $at = $at === null ? null : self::skipReference($tokens, $at);

        return $at !== null && $tokens[$at]->id === T_FUNCTION;
    }

    /**
     * The index, or the index of the token before it when it's a `&`.
     *
     * @param list<PhpToken> $tokens
     */
    private static function skipReference(array $tokens, int $index): ?int
    {
        return $tokens[$index]->text === '&' ? PhpTokens::previous($tokens, $index - 1) : $index;
    }

    /**
     * Whether a `=` or a `??=` follows the token at the index.
     *
     * @param list<PhpToken> $tokens
     */
    private static function isAssigned(array $tokens, int $index): bool
    {
        $after = PhpTokens::next($tokens, $index + 1);

        return $after !== null && ($tokens[$after]->id === ord('=') || $tokens[$after]->id === T_COALESCE_EQUAL);
    }
}
