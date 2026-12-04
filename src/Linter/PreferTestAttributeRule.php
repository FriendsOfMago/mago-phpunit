<?php

declare(strict_types=1);

namespace MagoPHPUnit\Linter;

use Mago\Sdk\Linter\LintContext;
use Mago\Sdk\Linter\Rule;
use Mago\Sdk\Linter\RuleDefinition;
use Mago\Sdk\Reporting\Issue;
use Mago\Sdk\Reporting\Level;
use Mago\Sdk\Reporting\Safety;
use Mago\Sdk\Reporting\TextEdit;
use Mago\Sdk\Syntax\Node;
use Mago\Sdk\Syntax\NodeKind;
use Mago\Sdk\Syntax\SourceFile;
use Mago\Sdk\Syntax\TriviaKind;
use MagoPHPUnit\Internal\Text\Docblocks;

use function array_filter;
use function array_key_exists;
use function array_values;
use function ctype_upper;
use function lcfirst;
use function preg_match;
use function preg_match_all;
use function str_contains;
use function str_starts_with;
use function stripos;
use function strlen;
use function strrpos;
use function strspn;
use function strtolower;
use function substr;

/**
 * Reports a public method named `test*` instead of having the `#[Test]` attribute.
 *
 * @internal
 *
 * @mago-expect lint:cyclomatic-complexity
 * @mago-expect lint:kan-defect
 */
final class PreferTestAttributeRule implements Rule
{
    public const CODE = 'phpunit/prefer-test-attribute';

    private const VALID_IDENTIFIER = '/^[A-Za-z_\x80-\xff][A-Za-z0-9_\x80-\xff]*$/';

    /**
     * A word that starts with `test`, such as a method name in a call, a `#[Depends]` attribute, or a `@depends` or `@dataProvider` tag.
     */
    private const TEST_WORD = '/(?<![A-Za-z0-9_\x80-\xff$])test[A-Za-z0-9_\x80-\xff]*/';

    /**
     * The attributes that pass arguments to a test, lowercased, without the `PHPUnit\Framework\Attributes\` namespace.
     *
     * @var array<string, true>
     */
    private const ARGUMENT_ATTRIBUTES = [
        'dataprovider' => true,
        'dataproviderclosure' => true,
        'dataproviderexternal' => true,
        'depends' => true,
        'dependsexternal' => true,
        'dependsexternalusingdeepclone' => true,
        'dependsexternalusingshallowclone' => true,
        'dependsusingdeepclone' => true,
        'dependsusingshallowclone' => true,
        'testwith' => true,
        'testwithjson' => true,
    ];

    /**
     * The namespace of PHPUnit's attributes, lowercased.
     */
    private const ATTRIBUTE_NAMESPACE = 'phpunit\\framework\\attributes\\';

    /**
     * Returns the rule's code, name, level and targets.
     */
    public function getDefinition(): RuleDefinition
    {
        return new RuleDefinition(
            self::CODE,
            'Prefer Test Attribute',
            'Reports a test method named with a `test` prefix instead of having the `#[Test]` attribute, '
            . 'supported by PHPUnit 10 and later.',
            Level::Warning,
            defaultEnabled: false,
            targets: [NodeKind::Class_, NodeKind::Trait],
        );
    }

    /**
     * Reports each test-prefixed method in the class-like that can switch to `#[Test]`, without a fix when the rename would break code.
     */
    public function lint(LintContext $context): void
    {
        $file = $context->file;
        if (stripos($file->contents, needle: 'test') === false) {
            return;
        }

        $methods = MethodScan::shared()->testCaseMethods($file, $context->node);
        if ($methods === []) {
            return;
        }

        $candidates = self::candidates($file, $methods);
        $words = $candidates === [] ? [] : self::testWords($file, $context->node);
        foreach ($candidates as [$method, $nameNode, $name, $newName]) {
            // A rename onto a method of `TestCase` overrides it, and `TestCase::count()` is final.
            // The declaration is one of the words. Any other word is a use of the old name, and
            // the rename breaks it.
            $help = match (true) {
                $newName === $name => null,
                array_key_exists(strtolower($newName), AssertionNames::TEST_CASE_METHODS)
                    => "`{$newName}` is a method of `TestCase` in PHPUnit 10.5 to 13. Pick another name and add `#[Test]` attribute.",
                ($words[$name] ?? 0) > 1
                    => "Rename to `{$newName}`, add `#[Test]` attribute, and change the other uses of `{$name}` in the class.",
                default => null,
            };

            if ($help !== null) {
                LintReporter::report($context, self::issue($nameNode, $name)->withHelp($help));
                continue;
            }

            self::report($context, $method, $nameNode, $name, $newName);
        }
    }

    /**
     * Returns the methods that can switch to `#[Test]`, each with its name node, name and new name.
     *
     * @param list<Node> $methods
     *
     * @return list<array{Node, Node, string, string}>
     */
    private static function candidates(SourceFile $file, array $methods): array
    {
        $declared = [];
        $named = [];
        foreach ($methods as $method) {
            $nameNode = TestMethods::nameNode($file, $method);
            if ($nameNode === null) {
                continue;
            }

            $name = $file->getText($nameNode);
            $declared[strtolower($name)] = true;
            $named[] = [$method, $nameNode, $name];
        }

        $candidates = [];
        $targetCounts = [];
        foreach ($named as [$method, $nameNode, $name]) {
            $newName = self::replacementName($file, $method, $name, $declared);
            if ($newName === null) {
                continue;
            }

            $candidates[] = [$method, $nameNode, $name, $newName];
            $targetKey = strtolower($newName);
            $targetCounts[$targetKey] = ($targetCounts[$targetKey] ?? 0) + 1;
        }

        return array_values(array_filter(
            $candidates,
            static fn(array $candidate): bool => $targetCounts[strtolower($candidate[3])] === 1,
        ));
    }

    /**
     * Returns the method's new name when it can switch to `#[Test]` without a name collision in the class, or null.
     *
     * @param array<string, true> $declared Lowercased names of methods declared in the same class-like.
     */
    private static function replacementName(SourceFile $file, Node $method, string $name, array $declared): ?string
    {
        // PHPUnit only accepts a lowercase `test` prefix. `TestFoo()` isn't a test.
        // Mago's built-in rule also reports `TestFoo()`.
        if (!str_starts_with($name, 'test')) {
            return null;
        }

        $rest = substr($name, offset: 4);
        if ($rest !== '' && $rest[0] !== '_' && !ctype_upper($rest[0])) {
            return null;
        }

        // PHPUnit only runs public methods as tests, even with `#[Test]`.
        // Visibility isn't checked in Mago's built-in rule.
        if (
            TestMethods::attributes($file, $method, TestMethods::TEST_ATTRIBUTE) !== []
            || TestMethods::hasModifier($file, $method, modifier: 'private')
            || TestMethods::hasModifier($file, $method, modifier: 'protected')
            || self::needsArguments($file, $method)
        ) {
            return null;
        }

        // The new name can't be taken by another method of the class.
        $newName = self::newName($name);
        $key = strtolower($newName);
        if (!self::isValidMethodName($newName) || $key !== strtolower($name) && array_key_exists($key, $declared)) {
            return null;
        }

        return $newName;
    }

    /**
     * Reports the method with its rename and `#[Test]` attribute edits.
     */
    private static function report(
        LintContext $context,
        Node $method,
        Node $nameNode,
        string $name,
        string $newName,
    ): void {
        $file = $context->file;
        $span = $method->span;
        $lineStart = strrpos(substr($file->contents, offset: 0, length: $span->start), needle: "\n");
        $lineStart = $lineStart === false ? 0 : $lineStart + 1;
        $indent = substr($file->contents, $lineStart, strspn($file->contents, characters: " \t", offset: $lineStart));

        LintReporter::report(
            $context,
            self::issue($nameNode, $name)
                ->withHelp("Rename to `{$newName}` and add `#[Test]` attribute.")
                ->withEdit(TextEdit::replace($nameNode->span, $newName)->withSafety(Safety::PotentiallyUnsafe))
                ->withEdit(TextEdit::insert(
                    $span->start,
                    "#[\\" . TestMethods::TEST_ATTRIBUTE . "]\n{$indent}",
                )->withSafety(Safety::PotentiallyUnsafe)),
        );
    }

    /**
     * Builds the issue for the method's name, without help or edits.
     */
    private static function issue(Node $nameNode, string $name): Issue
    {
        return Issue::new(
            "Use `#[Test]` attribute instead of `test` prefix on method `{$name}`.",
            $nameNode->span,
            "Method `{$name}` uses the `test` prefix.",
        );
    }

    /**
     * Whether the method has a required parameter but no data provider, `#[TestWith]` or `#[Depends]` that passes a value.
     *
     * PHPUnit can't call such a method, so it's a method of a class that isn't a test, such as `test($id)` of a cache.
     * An abstract method is left out. The method that implements it can have the data provider.
     */
    private static function needsArguments(SourceFile $file, Node $method): bool
    {
        if (TestMethods::hasModifier($file, $method, modifier: 'abstract')) {
            return false;
        }

        $required = false;
        $attributes = [];
        foreach ($file->getChildren($method) as $list) {
            if ($list->kind === NodeKind::AttributeList) {
                $attributes[] = $list;
                continue;
            }

            if ($list->kind !== NodeKind::FunctionLikeParameterList) {
                continue;
            }

            // A parameter without a default value that isn't variadic needs an argument.
            foreach ($file->getChildren($list) as $parameter) {
                $required =
                    $required
                    || $parameter->kind === NodeKind::FunctionLikeParameter
                    && $file->getFirstDescendant($parameter, NodeKind::FunctionLikeParameterDefaultValue) === null
                    && !str_contains($file->getText($parameter), needle: '...');
            }
        }

        if (!$required) {
            return false;
        }

        foreach ($attributes as $list) {
            foreach ($file->getChildren($list) as $attribute) {
                $resolved = strtolower($file->getResolvedName($attribute)->name ?? '');
                if (
                    str_starts_with($resolved, self::ATTRIBUTE_NAMESPACE)
                    && array_key_exists(substr($resolved, strlen(self::ATTRIBUTE_NAMESPACE)), self::ARGUMENT_ATTRIBUTES)
                ) {
                    return false;
                }
            }
        }

        $docblock = Docblocks::before($file->contents, $method->span->start);

        return (
            $docblock === null
            || Docblocks::tags($file->contents, $docblock, ['dataProvider', 'testWith', 'depends']) === []
        );
    }

    /**
     * Counts the words of the class-like's code and its `@depends` and `@dataProvider` tags that start with `test`, keyed by the word as written.
     *
     * A name in another comment, such as "Data provider for testFoo()", doesn't break when the method is renamed.
     * The case counts, so a class named `TestFoo` isn't a use of `testFoo()`.
     *
     * @return array<string, int>
     */
    private static function testWords(SourceFile $file, Node $classLike): array
    {
        // The comments come in file order. Each one in the class-like is cut out of the text.
        $span = $classLike->span;
        $text = '';
        $cursor = $span->start;
        foreach ($file->getTrivia() as $comment) {
            if (!$span->contains($comment->span) || $comment->span->start < $cursor) {
                continue;
            }

            if ($comment->kind === TriviaKind::DocBlockComment) {
                foreach (Docblocks::tags($file->contents, $comment->span, ['depends', 'dataProvider']) as $tag) {
                    $text .= ' ' . $tag['value'];
                }
            }

            $text .= ' ' . substr($file->contents, $cursor, $comment->span->start - $cursor);
            $cursor = $comment->span->end;
        }

        $text .= ' ' . substr($file->contents, $cursor, $span->end - $cursor);
        $matches = [];
        preg_match_all(self::TEST_WORD, $text, $matches);
        $counts = [];
        foreach ($matches[0] as $word) {
            $counts[$word] = ($counts[$word] ?? 0) + 1;
        }

        return $counts;
    }

    /**
     * Whether the stripped name is a valid, non-magic PHP method name.
     */
    private static function isValidMethodName(string $name): bool
    {
        return !str_starts_with($name, '__') && preg_match(self::VALID_IDENTIFIER, $name) === 1;
    }

    /**
     * The method name after removing a nonempty `test` prefix or `test_` prefix.
     */
    private static function newName(string $name): string
    {
        // For `testFoo` and `test_foo`, the result is `foo`. The names `test` and `test_` are kept
        // as written.
        $rest = substr($name, offset: 4);
        if ($rest === '' || $rest === '_') {
            return $name;
        }

        if ($rest[0] === '_') {
            return substr($rest, offset: 1);
        }

        return lcfirst($rest);
    }
}
