<?php

declare(strict_types=1);

namespace MagoPHPUnit\Internal\Declaration;

use Mago\Sdk\Analyzer\Metadata\ClassLikeMetadata;
use Mago\Sdk\Analyzer\Metadata\MetadataFlags;
use MagoPHPUnit\Internal\Text\CodeMask;
use PhpToken;

use function array_key_exists;
use function count;
use function file_get_contents;
use function is_file;
use function max;
use function preg_match;
use function preg_quote;
use function strcasecmp;
use function strtolower;

use const T_ABSTRACT;
use const T_COMMENT;
use const T_CURLY_OPEN;
use const T_DOC_COMMENT;
use const T_DOLLAR_OPEN_CURLY_BRACES;
use const T_ENCAPSED_AND_WHITESPACE;
use const T_FINAL;
use const T_FUNCTION;
use const T_INLINE_HTML;
use const T_PRIVATE;
use const T_PROTECTED;
use const T_PUBLIC;
use const T_STATIC;
use const T_WHITESPACE;

/**
 * Reads modifiers that Mago's metadata doesn't have from the declaration's file.
 *
 * Mago sets the final flag for a `@final` docblock tag too, while PHP and
 * reflection only see the keyword. When a class has an `@method` tag and a
 * method of the same name, Mago keeps the tag's metadata, without the method's
 * own modifiers. The visibility and the aliases set in a class's `use` block
 * aren't in the metadata either.
 *
 * @internal
 *
 * @mago-expect lint:cyclomatic-complexity
 */
final class NativeModifiers
{
    /**
     * How many bytes before the class name are read. The modifiers and the
     * `class` keyword are just before the name.
     */
    private const LOOK_BACK = 256;

    /**
     * Matches modifiers with `final` and the `class` keyword at the end of
     * the text. The modifiers start a line or follow the open tag, a
     * statement, an attribute or a comment block, so a `final` in a line
     * comment doesn't count.
     */
    private const FINAL_CLASS = '/(?:^|[;{}\]\n]|\*\/|<\?php\s)[ \t]*(?:(?:abstract|readonly)\s+)*final\s+(?:(?:abstract|readonly)\s+)*class\s+$/i';

    /**
     * The modifier tokens that can come before `function` in a class body.
     */
    private const METHOD_MODIFIERS = [T_ABSTRACT, T_FINAL, T_PRIVATE, T_PROTECTED, T_PUBLIC, T_STATIC];

    /**
     * The tokens skipped between a method's modifiers, `function` and its name.
     */
    private const SKIPPED = [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT];

    /**
     * The answers of isFinalClass() by file and declaration span.
     *
     * @var array<string, bool>
     */
    private array $known = [];

    /**
     * Whether the class has the `final` keyword.
     *
     * A built-in class is final when its flag says so. For any other class,
     * the text before the class name is read from its file. The answer is
     * false when the file can't be read.
     */
    public function isFinalClass(ClassLikeMetadata $class): bool
    {
        if (!$class->flags->contains(MetadataFlags::FINAL)) {
            return false;
        }

        if ($class->flags->contains(MetadataFlags::BUILTIN)) {
            return true;
        }

        $file = $class->location->file;
        $name = $class->nameLocation?->span->start;
        if ($file === null || $name === null) {
            return false;
        }

        $key = "{$file}:{$class->location->span->start}:{$name}";
        if (!array_key_exists($key, $this->known)) {
            $text = self::read($file, max(0, $name - self::LOOK_BACK), $name);
            $this->known[$key] = $text !== null && preg_match(self::FINAL_CLASS, $text) === 1;
        }

        return $this->known[$key];
    }

    /**
     * The lowercased modifiers written before a method declared in the class's body, or null when it isn't found.
     *
     * A method of an anonymous class inside a method body isn't counted. The
     * file is read on each call, so an edited file is read again in watch mode.
     *
     * @return list<string>|null
     */
    public static function ofMethod(ClassLikeMetadata $class, string $method): ?array
    {
        $text = self::body($class);

        return $text === null ? null : self::modifiers(PhpToken::tokenize('<?php ' . $text), $method);
    }

    /**
     * Whether the class's `use` block makes a trait method public, as in `m as public;`, or names a public alias, as in `n as public m;`.
     *
     * `$traitMethod` is the method's name in the trait, and `$name` the name used on the class.
     */
    public static function madePublic(ClassLikeMetadata $class, string $traitMethod, string $name): bool
    {
        $text = $class->usedTraits === [] ? null : self::body($class);
        $pattern =
            '/\b(?:'
            . preg_quote($traitMethod, delimiter: '/')
            . '\s+as\s+public\s*;|as\s+public\s+'
            . preg_quote($name, delimiter: '/')
            . '\s*;)/i';

        return $text !== null && preg_match($pattern, CodeMask::fragment($text)) === 1;
    }

    /**
     * The modifiers before the method named in the tokens of a class, or null when it isn't found at depth one.
     *
     * @param list<PhpToken> $tokens
     *
     * @return list<string>|null
     */
    private static function modifiers(array $tokens, string $method): ?array
    {
        $count = count($tokens);
        $depth = 0;
        foreach ($tokens as $index => $token) {
            // A `{` or `}` that is text inside a string or inline HTML isn't counted.
            $depth += match (true) {
                $token->is([T_ENCAPSED_AND_WHITESPACE, T_INLINE_HTML]) => 0,
                $token->text === '{', $token->is([T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES]) => 1,
                $token->text === '}' => -1,
                default => 0,
            };
            if ($depth !== 1 || !$token->is(T_FUNCTION)) {
                continue;
            }

            $name = $index + 1;
            while ($name < $count && ($tokens[$name]->is(self::SKIPPED) || $tokens[$name]->text === '&')) {
                $name++;
            }

            if ($name < $count && strcasecmp($tokens[$name]->text, $method) === 0) {
                return self::before($tokens, $index);
            }
        }

        return null;
    }

    /**
     * The lowercased modifier keywords right before the token at the index.
     *
     * @param list<PhpToken> $tokens
     *
     * @return list<string>
     */
    private static function before(array $tokens, int $index): array
    {
        $found = [];
        for ($back = $index - 1; $back > 0; $back--) {
            if ($tokens[$back]->is(self::SKIPPED)) {
                continue;
            }

            if (!$tokens[$back]->is(self::METHOD_MODIFIERS)) {
                break;
            }

            $found[] = strtolower($tokens[$back]->text);
        }

        return $found;
    }

    /**
     * The text of the class's declaration, or null when its file can't be read.
     */
    private static function body(ClassLikeMetadata $class): ?string
    {
        $file = $class->location->file;
        $span = $class->location->span;

        return $file === null ? null : self::read($file, $span->start, $span->end);
    }

    /**
     * The bytes of the file from the start offset to the end offset, or null when the file can't be read.
     */
    private static function read(string $file, int $start, int $end): ?string
    {
        if (!is_file($file)) {
            return null;
        }

        $text = file_get_contents($file, offset: $start, length: $end - $start);

        return $text === false ? null : $text;
    }
}
