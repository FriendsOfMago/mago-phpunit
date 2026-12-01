<?php

declare(strict_types=1);

namespace MagoPHPUnit\Analyzer;

use Mago\Sdk\Analyzer\Codebase;
use Mago\Sdk\Analyzer\IssueFilterContext;
use Mago\Sdk\Analyzer\IssueFilterDecision;
use Mago\Sdk\Analyzer\IssueFilterHook;
use Mago\Sdk\Analyzer\Metadata\MethodFields;
use Mago\Sdk\Analyzer\Metadata\MethodMetadataProjection;
use Mago\Sdk\Span;
use MagoPHPUnit\Analyzer\TestClass\PHPUnitAttributes;
use MagoPHPUnit\Internal\PHPUnitFeatures;
use MagoPHPUnit\Internal\Text\Docblocks;
use MagoPHPUnit\Internal\Text\PhpTokens;
use PhpToken;

use function array_flip;
use function array_intersect_key;
use function array_key_exists;
use function array_map;
use function array_pop;
use function array_reverse;
use function count;
use function implode;
use function in_array;
use function preg_match;
use function strtolower;

use const T_CLASS;
use const T_COALESCE_EQUAL;
use const T_DOUBLE_COLON;
use const T_ELLIPSIS;
use const T_FN;
use const T_FUNCTION;
use const T_LIST;
use const T_NEW;
use const T_OBJECT_OPERATOR;
use const T_STATIC;
use const T_STRING;
use const T_VARIABLE;

/**
 * Drops Mago's reports on the properties set by the methods with the `@before` and `@preCondition` tags of PHPUnit 10 and 11.
 *
 * The extension registers the methods with `#[Before]` and similar
 * attributes with Mago, so they count as initializers. Mago can't register
 * a method by a docblock tag, so the methods with a `@before` or
 * `@preCondition` tag are handled here. `LifecycleTagReferences` marks the
 * tagged methods as used. PHPUnit 12 and later ignore these tags, and so
 * does this filter.
 *
 * Only the test class's own methods in the analyzed file are read. A
 * method with a PHPUnit attribute is left out, since PHPUnit 10 and 11
 * ignore its tags then. A property counts as set when a tagged method, or
 * a method of the class called by it, assigns it, as `$this->name = ...`,
 * outside a closure or an anonymous class. An assignment on one branch
 * counts too.
 *
 * @internal
 *
 * @mago-expect lint:cyclomatic-complexity
 * @mago-expect lint:kan-defect
 * @mago-expect lint:too-many-methods
 */
final class LifecycleTagFilter implements IssueFilterHook
{
    private const TEST_CASE = 'phpunit\framework\testcase';

    /**
     * The tags of the methods run before each test, which set properties like a constructor.
     */
    private const BEFORE = ['before', 'preCondition'];

    private const FIELDS = MethodFields::NAMES | MethodFields::LOCATIONS | MethodFields::ATTRIBUTES;

    /**
     * The text of the file the cached data comes from.
     *
     * Mago filters the issues of one file after another, so only the last
     * file is kept.
     */
    private static ?string $contents = null;

    /**
     * The tagged methods of each class and tag list in the last file.
     *
     * @var array<string, list<MethodMetadataProjection>>
     */
    private static array $tagged = [];

    /**
     * Filters the reports on uninitialized properties and on readonly writes.
     */
    public function getCodes(): array
    {
        return ['uninitialized-property', 'possibly-invalid-property-write'];
    }

    /**
     * Removes the report when a lifecycle tag of the test class explains it.
     */
    public function filterIssue(IssueFilterContext $context): IssueFilterDecision
    {
        if (
            preg_match('/@(?:before|precondition)\b/i', $context->contents) !== 1
            || !PHPUnitFeatures::readsAnnotations($context->codebase)
        ) {
            return IssueFilterDecision::Keep;
        }

        if (self::$contents !== $context->contents) {
            self::$contents = $context->contents;
            self::$tagged = [];
        }

        $issue = $context->issue;
        $where = $issue->annotations[0]->span ?? null;
        if ($where === null) {
            return IssueFilterDecision::Keep;
        }

        $explained = match ($issue->code) {
            'uninitialized-property' => self::isSetBefore($context, $issue->message),
            'possibly-invalid-property-write' => self::isWrittenBefore($context, $issue->message, $where),
            default => false,
        };

        return $explained ? IssueFilterDecision::Remove : IssueFilterDecision::Keep;
    }

    /**
     * Whether a `@before` or `@preCondition` method of the class in the message assigns the property, directly or through a method called by it.
     *
     * Only the class's own methods in the analyzed file are followed, through
     * calls on `$this`, `self` and `static`.
     */
    private static function isSetBefore(IssueFilterContext $context, string $message): bool
    {
        $matches = [];
        if (
            preg_match(
                '/^Property `\$(\w+)` is not initialized in the constructor of class `([^`]+)`/',
                $message,
                $matches,
            ) !== 1
        ) {
            return false;
        }

        $tokens = PhpTokens::of($context->contents);
        $own = null;
        $queue = [];
        foreach (self::taggedMethods($context, $matches[2], self::BEFORE) as $method) {
            $span = $method->location?->span;
            if ($span !== null) {
                $queue[] = $span;
            }
        }

        $seen = [];
        while ($queue !== []) {
            $span = array_pop($queue);
            if (array_key_exists($span->start, $seen)) {
                continue;
            }

            $seen[$span->start] = true;
            if (self::assigns($tokens, $span, $matches[1])) {
                return true;
            }

            $own ??= self::ownMethods($context, $matches[2]);
            foreach (array_intersect_key($own, array_flip(self::calls($tokens, $span))) as $called) {
                $queue[] = $called;
            }
        }

        return false;
    }

    /**
     * The lowercase names of the methods called on `$this`, `self` or `static` by the method's own code.
     *
     * A method taken as a first-class callable, such as `$this->m(...)`,
     * isn't called there, so its name is left out. `...` is the last token
     * of the argument list only in that form. A call with a spread
     * argument, such as `$this->m(...$args)`, is counted.
     *
     * @param list<PhpToken> $tokens
     * @return list<string>
     */
    private static function calls(array $tokens, Span $method): array
    {
        $calls = [];
        foreach (self::ownTokens($tokens, $method) as $index) {
            $token = $tokens[$index];
            $isThis = $token->id === T_VARIABLE && $token->text === '$this';
            $isClass = $token->id === T_STATIC || $token->id === T_STRING && strtolower($token->text) === 'self';
            if (!$isThis && !$isClass) {
                continue;
            }

            $operator = PhpTokens::next($tokens, $index + 1);
            $expected = $isThis ? T_OBJECT_OPERATOR : T_DOUBLE_COLON;
            if ($operator === null || $tokens[$operator]->id !== $expected) {
                continue;
            }

            $name = PhpTokens::next($tokens, $operator + 1);
            $open = $name === null ? null : PhpTokens::next($tokens, $name + 1);
            if ($name === null || $tokens[$name]->id !== T_STRING || $open === null || $tokens[$open]->text !== '(') {
                continue;
            }

            $close = PhpTokens::closer($tokens, $open, open: '(', close: ')');
            $last = PhpTokens::previous($tokens, $close - 1);
            if ($last === null || $tokens[$last]->id !== T_ELLIPSIS) {
                $calls[] = strtolower($tokens[$name]->text);
            }
        }

        return $calls;
    }

    /**
     * The span of each of the class's own methods in the analyzed file, by lowercase name.
     *
     * @return array<string, Span>
     */
    private static function ownMethods(IssueFilterContext $context, string $class): array
    {
        $spans = [];
        foreach ($context->codebase->findMethods(class: $class, fields: self::FIELDS, declaredOnly: true) as $method) {
            $location = $method->location;
            if ($location === null || $location->file !== $context->file || $method->name === null) {
                continue;
            }

            $spans[strtolower($method->name)] = $location->span;
        }

        return $spans;
    }

    /**
     * Whether the readonly write at the span is in the code of a `@before` or `@preCondition` method of the class in the message.
     */
    private static function isWrittenBefore(IssueFilterContext $context, string $message, Span $where): bool
    {
        $matches = [];
        if (preg_match('/^Readonly property `([^`]+)::\$\w+` may already be initialized/', $message, $matches) !== 1) {
            return false;
        }

        $tokens = PhpTokens::of($context->contents);
        $at = PhpTokens::at($tokens, $where->start);
        foreach (self::taggedMethods($context, $matches[1], self::BEFORE) as $method) {
            $span = $method->location?->span;
            if ($span !== null && $at !== null && in_array($at, self::ownTokens($tokens, $span), strict: true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * The indexes of the tokens of the method's body, without the tokens of a closure, an arrow function or an anonymous class in it.
     *
     * A closure or an arrow function runs later, and an anonymous class has
     * its own `$this`. Comments and strings are tokens of their own, so their
     * text isn't read as code.
     *
     * @param list<PhpToken> $tokens
     * @return list<int>
     */
    private static function ownTokens(array $tokens, Span $method): array
    {
        $count = count($tokens);
        $open = PhpTokens::at($tokens, $method->start) ?? $count;
        while ($open < $count && $tokens[$open]->pos < $method->end && $tokens[$open]->text !== '{') {
            $open++;
        }

        if ($open >= $count || $tokens[$open]->pos >= $method->end) {
            return [];
        }

        $own = [];
        $close = PhpTokens::closer($tokens, $open, open: '{', close: '}');
        for ($index = $open + 1; $index < $close; $index++) {
            $nested = self::nestedEnd($tokens, $index);
            if ($nested !== null) {
                $index = $nested;
                continue;
            }

            $own[] = $index;
        }

        return $own;
    }

    /**
     * Whether the method's own code assigns the property.
     *
     * An assignment is `$this->name = ...` or `$this->name ??= ...`, also to
     * an element as `$this->name[0] = ...`, or a destructuring such as
     * `[$this->name, $other] = ...` or `list($this->name) = ...`.
     *
     * @param list<PhpToken> $tokens
     */
    private static function assigns(array $tokens, Span $method, string $property): bool
    {
        /** @var list<int> $open */
        $open = [];
        foreach (self::ownTokens($tokens, $method) as $index) {
            $text = $tokens[$index]->text;
            if (in_array($text, ['(', '[', '{', '#[', '${'], strict: true)) {
                $open[] = $index;
                continue;
            }

            if (in_array($text, [')', ']', '}'], strict: true)) {
                array_pop($open);
                continue;
            }

            if (self::isPropertyOf($tokens, $index, $property) && self::isWritten($tokens, $index, $open)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether the tokens at the index are `$this->name` for the property.
     *
     * @param list<PhpToken> $tokens
     */
    private static function isPropertyOf(array $tokens, int $index, string $property): bool
    {
        if ($tokens[$index]->id !== T_VARIABLE || $tokens[$index]->text !== '$this') {
            return false;
        }

        $arrow = PhpTokens::next($tokens, $index + 1);
        $name =
            $arrow === null || $tokens[$arrow]->id !== T_OBJECT_OPERATOR ? null : PhpTokens::next($tokens, $arrow + 1);

        return $name !== null && $tokens[$name]->id === T_STRING && $tokens[$name]->text === $property;
    }

    /**
     * Whether the `$this->name` at the index is written, directly, through an element, or by a destructuring.
     *
     * @param list<PhpToken> $tokens
     * @param list<int> $open The indexes of the brackets open around it, the innermost last.
     *
     * @mago-expect lint:halstead
     */
    private static function isWritten(array $tokens, int $index, array $open): bool
    {
        // `$this`, `->` and the name, then any `[...]` of an element.
        $after = PhpTokens::next(
            $tokens,
            (int) PhpTokens::next($tokens, (int) PhpTokens::next($tokens, $index + 1) + 1) + 1,
        );
        while ($after !== null && $tokens[$after]->text === '[') {
            $after = PhpTokens::next($tokens, PhpTokens::closer($tokens, $after, open: '[', close: ']') + 1);
        }

        if ($after !== null && ($tokens[$after]->text === '=' || $tokens[$after]->id === T_COALESCE_EQUAL)) {
            return true;
        }

        // A destructuring is a `[` or a `list(` that isn't an element access, with `=` after its closer.
        foreach (array_reverse($open) as $bracket) {
            $before = PhpTokens::previous($tokens, $bracket - 1);
            $previous = $before === null ? null : $tokens[$before];
            $isList = $tokens[$bracket]->text === '(' && $previous?->id === T_LIST;
            if ($tokens[$bracket]->text !== '[' && !$isList) {
                return false;
            }

            if (
                !$isList
                && $previous !== null
                && !in_array($previous->text, [';', '{', '}', ',', '[', '(', '=>'], strict: true)
            ) {
                return false;
            }

            $close = PhpTokens::closer($tokens, $bracket, open: $tokens[$bracket]->text, close: $isList ? ')' : ']');
            $next = PhpTokens::next($tokens, $close + 1);
            if ($next !== null && $tokens[$next]->text === '=') {
                return true;
            }
        }

        return false;
    }

    /**
     * The index of the last token of a closure, an arrow function or an anonymous class starting at the index, or null.
     *
     * A `function` or `fn` keyword starts one only when a `(` or a `&`
     * follows it, so a named argument such as `function: 'x'` doesn't.
     *
     * @param list<PhpToken> $tokens
     *
     * @mago-expect lint:halstead
     */
    private static function nestedEnd(array $tokens, int $index): ?int
    {
        $token = $tokens[$index];
        $count = count($tokens);
        $next = PhpTokens::next($tokens, $index + 1);
        $starts = $next !== null && in_array($tokens[$next]->text, ['(', '&'], strict: true);
        $previous = PhpTokens::previous($tokens, $index - 1);
        $anonymous = $token->id === T_CLASS && $previous !== null && $tokens[$previous]->id === T_NEW;
        if ($token->id === T_FUNCTION && $starts || $anonymous) {
            $open = $index;
            while ($open < $count && $tokens[$open]->text !== '{') {
                $open++;
            }

            return $open < $count ? PhpTokens::closer($tokens, $open, open: '{', close: '}') : $count - 1;
        }

        if ($token->id !== T_FN || !$starts) {
            return null;
        }

        // An arrow function's body ends at the first `,`, `;` or closing bracket outside its own brackets.
        $depth = 0;
        for ($end = $index + 1; $end < $count; $end++) {
            $text = $tokens[$end]->text;
            if (in_array($text, ['(', '[', '{', '#[', '${'], strict: true)) {
                $depth++;
                continue;
            }

            if (in_array($text, [')', ']', '}'], strict: true)) {
                if ($depth === 0) {
                    return $end - 1;
                }

                $depth--;
                continue;
            }

            if ($depth === 0 && ($text === ',' || $text === ';')) {
                return $end - 1;
            }
        }

        return $count - 1;
    }

    /**
     * The test class's own methods in the analyzed file with one of the tags and without a PHPUnit attribute.
     *
     * @param list<string> $tags
     * @return list<MethodMetadataProjection>
     */
    private static function taggedMethods(IssueFilterContext $context, string $class, array $tags): array
    {
        $key = strtolower($class) . ':' . implode(',', $tags);
        if (array_key_exists($key, self::$tagged)) {
            return self::$tagged[$key];
        }

        $codebase = $context->codebase;
        $found = [];
        foreach (self::isTestCase($codebase, $class)
            ? $codebase->findMethods(class: $class, fields: self::FIELDS, declaredOnly: true)
            : [] as $method) {
            $location = $method->location;
            if (
                $location === null
                || $location->file !== $context->file
                || PHPUnitAttributes::hasExisting($codebase, $method->attributes ?? [])
            ) {
                continue;
            }

            $docblock = Docblocks::before($context->contents, $location->span->start);
            if ($docblock === null || !Docblocks::hasSymbolTag($context->contents, $docblock, $tags)) {
                continue;
            }

            $found[] = $method;
        }

        return self::$tagged[$key] = $found;
    }

    /**
     * Whether the class extends PHPUnit's `TestCase`.
     */
    private static function isTestCase(Codebase $codebase, string $class): bool
    {
        $parents = $codebase->getClassLike($class)->parentClasses ?? [];

        return in_array(self::TEST_CASE, array_map(strtolower(...), $parents), strict: true);
    }
}
