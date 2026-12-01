<?php

declare(strict_types=1);

namespace MagoPHPUnit\Analyzer\TestClass;

use Mago\Sdk\Analyzer\ClassLikeAnalysisHook;
use Mago\Sdk\Analyzer\ClassLikeTarget;
use Mago\Sdk\Analyzer\FileAnalysis;
use Mago\Sdk\Analyzer\FileAnalysisRequirement;
use Mago\Sdk\Analyzer\LifecycleContext;
use Mago\Sdk\Analyzer\NodeAnalysisContext;
use Mago\Sdk\Analyzer\ProjectAnalysis;
use Mago\Sdk\Span;
use Mago\Sdk\Syntax\Node;
use Mago\Sdk\Syntax\NodeKind;
use Mago\Sdk\Syntax\SourceFile;
use MagoPHPUnit\Analyzer\Support\Reporter;
use MagoPHPUnit\Analyzer\TestClass\Covers\CoversCheck;
use MagoPHPUnit\Analyzer\TestClass\DataSets\DataProviderCheck;
use MagoPHPUnit\Analyzer\TestClass\DataSets\DataProviderDataCheck;
use MagoPHPUnit\Analyzer\TestClass\DataSets\DependencyCheck;
use MagoPHPUnit\Analyzer\TestClass\DataSets\DependencyTargetCheck;
use MagoPHPUnit\Analyzer\TestClass\DataSets\InheritedTests;
use MagoPHPUnit\Analyzer\TestClass\DataSets\TestWithCheck;
use MagoPHPUnit\Internal\Declaration\DeclaredClass;
use MagoPHPUnit\Internal\Text\Docblocks;

use function preg_match;
use function stripos;
use function strlen;
use function substr;

/**
 * Runs the class checks on every class that extends PHPUnit's `TestCase`.
 *
 * @internal
 */
final class TestClassHook implements ClassLikeAnalysisHook
{
    /**
     * The annotations and the names of the PHPUnit attributes read by the checks.
     *
     * The attribute names `Test`, `Before`, `After`, `BeforeClass`,
     * `AfterClass`, `PreCondition` and `PostCondition` are only matched as a
     * whole line. Each attribute name added to the class text is on its own
     * line. PHPUnit matches attribute names with case, so these names are
     * matched with case too. A private or protected `test*` method is
     * matched too, since it's reported when it has any PHPUnit attribute.
     */
    private const CHECKED = '@(?:after|backup|before|covers|dataProvider|depends|group|postCondition|preCondition|preserveGlobalState|requires|test|ticket|uses)|DataProvider|TestWith|Depends|(?:Covers|Uses)(?:Class|Trait|Method|Function|Namespace)|Requires|^(?:Test|Before|After|BeforeClass|AfterClass|PreCondition|PostCondition)$|(?:private|protected)\s+(?:static\s+)?function\s+test';

    /**
     * Text that at least one check can report on: annotations, the names of
     * the checked PHPUnit attributes, and `setUp()` or `tearDown()`.
     */
    private const MAY_REPORT = '/' . self::CHECKED . '|set[Uu]p|tear[Dd]own/m';

    /**
     * Text read by a check other than ParentCallCheck. Those checks match
     * names without case, so this pattern does too.
     */
    private const BEYOND_PARENT_CALLS = '/' . self::CHECKED . '/im';

    /**
     * Targets every subclass of `TestCase`.
     */
    public function getTargets(): array
    {
        return [ClassLikeTarget::descendantsOf('PHPUnit\Framework\TestCase')];
    }

    /**
     * Requests the file text, since the checks match patterns against it.
     */
    public function getRequirements(): array
    {
        return [FileAnalysisRequirement::SourceText];
    }

    /**
     * Runs each class check on a test class.
     *
     * @mago-expect lint:halstead
     */
    public function analyze(NodeAnalysisContext $context): void
    {
        if ($context->node->kind !== NodeKind::Class_) {
            return;
        }

        $test = self::testClass($context, $context->analysis, $context->source, $context->node, new Reporter($context));
        if ($test === null) {
            return;
        }

        DataProviderCheck::check($test);
        DataProviderDataCheck::check($test);
        TestWithCheck::check($test);
        DependencyCheck::check($test);
        DependencyTargetCheck::check($test);
        ParentCallCheck::check($test);
        CoversCheck::check($test);
        RequiresCheck::check($test);
        AnnotationSpaceCheck::check($test);
        NonPublicTestCheck::check($test);
        HookMethodCheck::check($test);
        LifecycleTagReferences::add($test, $context->references);
    }

    /**
     * The test class declared by the class node, or null when the checks don't have anything to report on it.
     *
     * The node must be a class that extends `TestCase`. The class is also
     * built after the analysis, with the same rules, to find what was
     * reported while its file was analyzed.
     */
    public static function testClass(
        LifecycleContext $context,
        FileAnalysis $analysis,
        SourceFile $source,
        Node $node,
        Reporter $reporter,
    ): ?TestClass {
        [$text, $docblock] = self::text($source, $node);
        // Skip a class without anything to report, so a plain test class costs
        // a few pattern matches. A class with a provider for an inherited test
        // may not have anything else to report.
        $provides = InheritedTests::providerNames($text) !== [];
        if (!$provides && preg_match(self::MAY_REPORT, $text) !== 1) {
            return null;
        }

        // Most test classes only have a `setUp()` that starts with the
        // parent call. That's read from the text, so such a class doesn't
        // cost a query.
        if (
            !$provides
            && preg_match(self::BEYOND_PARENT_CALLS, $text) !== 1
            && ParentCallCheck::neverMissing($source->contents)
        ) {
            return null;
        }

        $class = DeclaredClass::resolve($source, $node, $context->codebase);

        return $class === null
            ? null
            : new TestClass($class, $context, $source, $analysis, $text, $docblock, $reporter);
    }

    /**
     * The test class declared by the class node, or null when it isn't found.
     *
     * The text isn't checked for anything to report, so a class whose checks
     * depend on other files is built too.
     *
     * @param ProjectAnalysis $project The analysis of all files.
     *
     * @mago-expect lint:excessive-parameter-list
     */
    public static function declared(
        LifecycleContext $context,
        FileAnalysis $analysis,
        SourceFile $source,
        Node $node,
        Reporter $reporter,
        ProjectAnalysis $project,
    ): ?TestClass {
        [$text, $docblock] = self::text($source, $node);
        $class = DeclaredClass::resolve($source, $node, $context->codebase);

        return $class === null
            ? null
            : new TestClass($class, $context, $source, $analysis, $text, $docblock, $reporter, $project);
    }

    /**
     * The class's text with its docblock and the short names of its PHPUnit attributes, and its docblock.
     *
     * The class node's span doesn't include its docblock, so the text starts
     * at the docblock.
     *
     * @return array{string, ?Span}
     */
    private static function text(SourceFile $source, Node $node): array
    {
        $span = $node->span;
        $docblock = Docblocks::beforeFirst($source->contents, $span->start);
        $start = $docblock->start ?? $span->start;

        return [
            substr($source->contents, $start, $span->end - $start) . self::attributeNames($source, $node),
            $docblock,
        ];
    }

    /**
     * The short names of the PHPUnit attributes in the class, one per line.
     *
     * An attribute imported under an alias only appears by the alias in the
     * text. Adding its real name lets the check patterns match it.
     */
    private static function attributeNames(SourceFile $source, Node $node): string
    {
        $names = '';
        foreach ($source->getResolvedNames($node) as $resolved) {
            if (stripos($resolved->name, PHPUnitAttributes::NAMESPACE) !== 0) {
                continue;
            }

            $names .= "\n" . substr($resolved->name, strlen(PHPUnitAttributes::NAMESPACE));
        }

        return $names;
    }
}
