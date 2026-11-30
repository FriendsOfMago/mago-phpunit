<?php

declare(strict_types=1);

namespace MagoPHPUnit\Analyzer\Assertion;

use PhpToken;

use function array_pop;
use function count;
use function in_array;
use function str_contains;
use function str_starts_with;

/**
 * Finds class constants in the text of an argument.
 *
 * Mago turns a class constant narrowed by an assertion into `mixed`, so a
 * class constant isn't narrowed by the extension.
 *
 * @internal
 */
final class ClassConstants
{
    /**
     * The assignment operators.
     */
    private const ASSIGNMENTS = ['=', '??=', '+=', '-=', '*=', '/=', '.=', '%=', '**=', '&=', '|=', '^=', '<<=', '>>='];

    private function __construct() {}

    /**
     * Whether the expression ends in a class constant, such as `self::LIST`, `$this->holder::LIST` or `Foo::{$name}`.
     *
     * Closing parentheses at the end are left out, so `(Foo::LIST)` is a
     * class constant. So is a call like `foo(Foo::LIST)`, which isn't
     * narrowed by Mago anyway. An expression with an assignment, such as
     * `$x = Foo::LIST`, isn't a class constant.
     */
    public static function endsWithOne(string $expression): bool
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

        while ($tokens !== [] && $tokens[count($tokens) - 1] === ')') {
            array_pop($tokens);
        }

        $last = count($tokens) - 1;
        if ($last < 1) {
            return false;
        }

        // A name after `::` is a constant. `Foo::$name` is a static property.
        if ($tokens[$last] !== '}') {
            return $tokens[$last - 1] === '::' && !str_starts_with($tokens[$last], '$');
        }

        $depth = 0;
        for ($index = $last; $index > 0; $index--) {
            $depth += match ($tokens[$index]) {
                '}' => 1,
                '{' => -1,
                default => 0,
            };
            if ($depth === 0) {
                return $tokens[$index - 1] === '::';
            }
        }

        return false;
    }
}
