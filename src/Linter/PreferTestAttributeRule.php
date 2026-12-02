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

use function array_key_exists;
use function ctype_upper;
use function lcfirst;
use function preg_match;
use function str_starts_with;
use function stripos;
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
     * Reports each test-prefixed method in the class-like that can safely switch to `#[Test]`.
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

        foreach ($candidates as [$method, $nameNode, $name, $newName]) {
            if (($targetCounts[strtolower($newName)] ?? 0) > 1) {
                continue;
            }

            self::report($context, $method, $nameNode, $name, $newName);
        }
    }

    /**
     * Returns the replacement method name when the method can safely switch to `#[Test]`, or null.
     *
     * @param array<string, true> $declared Lowercased names of methods declared in the same class-like.
     */
    private static function replacementName(SourceFile $file, Node $method, string $name, array $declared): ?string
    {
        // PHPUnit only accepts a lowercase `test` prefix. `TestFoo()` isn't a test.
        if (!str_starts_with($name, 'test')) {
            return null;
        }

        $rest = substr($name, offset: 4);
        if ($rest !== '' && $rest[0] !== '_' && !ctype_upper($rest[0])) {
            return null;
        }

        // PHPUnit only runs public methods as tests, even with `#[Test]`.
        if (
            TestMethods::attributes($file, $method, TestMethods::TEST_ATTRIBUTE) !== []
            || !self::isPublic($file, $method)
        ) {
            return null;
        }

        $newName = self::newName($name);
        if (
            !self::isValidMethodName($newName)
            || strtolower($newName) !== strtolower($name) && array_key_exists(strtolower($newName), $declared)
        ) {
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
            Issue::new(
                "Use `#[Test]` attribute instead of `test` prefix on method `{$name}`.",
                $nameNode->span,
                "Method `{$name}` uses the `test` prefix.",
            )
                ->withHelp("Rename to `{$newName}` and add `#[Test]` attribute.")
                ->withEdit(TextEdit::replace($nameNode->span, $newName)->withSafety(Safety::PotentiallyUnsafe))
                ->withEdit(TextEdit::insert(
                    $span->start,
                    "#[\\" . TestMethods::TEST_ATTRIBUTE . "]\n{$indent}",
                )->withSafety(Safety::PotentiallyUnsafe)),
        );
    }

    /**
     * Whether the method doesn't have a `private` or `protected` modifier.
     */
    private static function isPublic(SourceFile $file, Node $method): bool
    {
        foreach ($file->getChildren($method) as $modifier) {
            if ($modifier->kind !== NodeKind::Modifier) {
                continue;
            }

            $visibility = strtolower($file->getText($modifier));
            if ($visibility === 'private' || $visibility === 'protected') {
                return false;
            }
        }

        return true;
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
