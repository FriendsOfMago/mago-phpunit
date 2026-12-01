<?php

declare(strict_types=1);

namespace MagoPHPUnit\Analyzer\Mock;

use Mago\Sdk\Analyzer\Codebase;
use Mago\Sdk\Analyzer\FileAnalysisRequirement;
use Mago\Sdk\Analyzer\Metadata\ClassLikeKind;
use Mago\Sdk\Analyzer\Metadata\ClassLikeMetadata;
use Mago\Sdk\Analyzer\Metadata\FunctionLikeMetadata;
use Mago\Sdk\Analyzer\Metadata\MemberIdentifier;
use Mago\Sdk\Analyzer\Metadata\MetadataFlags;
use Mago\Sdk\Analyzer\MethodCallAnalysisHook;
use Mago\Sdk\Analyzer\MethodTarget;
use Mago\Sdk\Analyzer\NodeAnalysisContext;
use Mago\Sdk\Analyzer\Type;
use Mago\Sdk\Analyzer\Type\SimpleAtomicType;
use Mago\Sdk\Analyzer\Type\SimpleAtomicTypeKind;
use Mago\Sdk\Analyzer\Type\Visibility;
use Mago\Sdk\Reporting\Issue;
use Mago\Sdk\Reporting\Level;
use Mago\Sdk\Span;
use Mago\Sdk\Syntax\CallExpression;
use MagoPHPUnit\Analyzer\Support\Reporter;
use MagoPHPUnit\Internal\PHPUnitFeatures;
use MagoPHPUnit\Internal\Text\CodeMask;
use MagoPHPUnit\Internal\Type\Types;

use function array_map;
use function implode;
use function in_array;
use function preg_match;
use function strtolower;

/**
 * Reports `method('name')` on a double of a class that doesn't have the method.
 *
 * @internal
 * @mago-expect lint:cyclomatic-complexity
 * @mago-expect lint:kan-defect
 */
final class MockMethodHook implements MethodCallAnalysisHook
{
    public const CODE = 'mock-undefined-method';

    /**
     * The `Iterator` methods PHPUnit synthesizes for a direct `Traversable` double.
     */
    private const ITERATOR_METHODS = ['current', 'key', 'next', 'rewind', 'valid'];

    /**
     * Targets `method()` on any class.
     */
    public function getTargets(): array
    {
        return [MethodTarget::anyClass('method')];
    }

    /**
     * Asks for the receiver and argument types, the call's subtree and the
     * file's text.
     */
    public function getRequirements(): array
    {
        return [
            FileAnalysisRequirement::ReceiverType,
            FileAnalysisRequirement::ArgumentTypes,
            FileAnalysisRequirement::TargetSubtree,
            FileAnalysisRequirement::SourceText,
        ];
    }

    /**
     * Checks `$double->method()` and `$double->expects(...)->method()`.
     */
    public function analyze(NodeAnalysisContext $context): void
    {
        // The `method()` method is declared on PHPUnit's `Stub`. Mago accepts any name there.
        // PHPUnit throws at runtime if the method is missing or can't be replaced. Missing, final,
        // private and protected methods are checked here. This matches phpstan-phpunit's
        // `MockMethodCallRule`, plus the final, private and protected cases.
        $receiver = $context->receiverType;
        if ($receiver === null) {
            return;
        }

        $call = CallExpression::fromNode($context->source, $context->node);
        $names = Types::literalStrings($context->argumentTypes[0] ?? null);
        $argument = $call->arguments[0] ?? null;
        $span = $argument === null ? $context->node->span : $argument->value->span;
        // On a builder, the double is read from the type set by MockerTypeProvider, also when the builder is
        // kept in a variable. A builder without the double in its type, such as one from a helper, isn't checked.
        if ($names !== null) {
            self::check($context, self::mocked(MockerTypeProvider::tagged($receiver)[0] ?? $receiver), $names, $span);
        }
    }

    /**
     * Reports each method name that can't be configured on a double of the classes.
     *
     * @param non-empty-list<string>|null $classes
     * @param list<string> $names
     */
    private static function check(NodeAnalysisContext $context, ?array $classes, array $names, Span $span): void
    {
        if ($classes === null) {
            return;
        }

        foreach ($names as $name) {
            $problem = $name === '' ? null : self::problem($context, $classes, $name);
            if ($problem === null) {
                continue;
            }

            Reporter::report(
                $context,
                Level::Error,
                self::CODE,
                Issue::new($problem, $span)->withHelp(
                    'PHPUnit throws when the test runs. Name a method that can be replaced in the double.',
                ),
            );
        }
    }

    /**
     * The non-PHPUnit classes of a type that is one double, such as
     * `MockObject&Foo`, or null for any other type.
     *
     * A `null` member isn't counted, so a nullable double is checked too,
     * with `?->method()` or `->method()`.
     *
     * @return non-empty-list<string>|null
     */
    private static function mocked(Type $type): ?array
    {
        $members = 0;
        foreach ($type->atomicTypes as $atomic) {
            $members += $atomic instanceof SimpleAtomicType && $atomic->kind === SimpleAtomicTypeKind::Null ? 0 : 1;
        }

        if ($members !== 1) {
            return null;
        }

        $classes = Doubles::classes($type);

        return $classes === [] ? null : $classes;
    }

    /**
     * Why PHPUnit can't configure the method on a double of the classes, or null.
     *
     * @param non-empty-list<string> $classes
     */
    private static function problem(NodeAnalysisContext $context, array $classes, string $method): ?string
    {
        if (PropertyHookCheck::matches($method)) {
            return PropertyHookCheck::problem($context, $classes, $method);
        }

        // PHPUnit doubles public and abstract methods. Final methods, constructors and destructors
        // aren't doubled. Methods aren't added by `__call()` or `@method` tags.
        $codebase = $context->codebase;
        $identifiers = [];
        foreach ($classes as $class) {
            $identifiers[] = new MemberIdentifier($class, $method);
        }

        // Protected methods can be selected with `getMockBuilder()`, `createPartialMock()`,
        // `onlyMethods()`, `getMockForTrait()` or `getMockForAbstractClass()`.
        $declared = null;
        foreach ($codebase->getMultipleDeclaringMethods($identifiers) as $index => $metadata) {
            if ($metadata === null) {
                continue;
            }

            // A subclass `@method` tag can narrow a real inherited method without hiding it from PHPUnit.
            if ($metadata->flags->contains(MetadataFlags::MAGIC_METHOD)) {
                $metadata = self::inheritedRealMethod($codebase, $classes[$index], $method);
                if ($metadata === null) {
                    continue;
                }
            }

            $declared = match (true) {
                $metadata->constructor || in_array(strtolower($method), ['__construct', '__destruct'], strict: true)
                    => 'a constructor or destructor',
                $metadata->final => 'final',
                $metadata->visibility === Visibility::Private => 'private',
                $metadata->visibility === Visibility::Protected
                    && !$metadata->abstract
                    && !self::selectsMethods($context)
                    => 'protected',
                default => null,
            };
            if ($declared === null) {
                return null;
            }
        }

        // On PHPUnit 10 and 11, missing methods can be added with `addMethods()`,
        // `getMockForTrait()` or `getMockForAbstractClass()`.
        if ($declared === null && self::addsMethods($context)) {
            return null;
        }

        // An unknown class, parent or interface counts as having the method.
        // Class metadata is fetched only when needed. File text is checked only when needed.
        $isIteratorMethod = $declared === null && in_array(strtolower($method), self::ITERATOR_METHODS, strict: true);
        foreach ($codebase->getMultipleClassLikes($classes) as $class) {
            if ($class === null || $class->hasIncompleteHierarchy()) {
                return null;
            }

            if ($isIteratorMethod && self::isDirectTraversable($class)) {
                return null;
            }
        }

        $type = implode('&', $classes);

        return $declared === null
            ? "The method `{$method}()` doesn't exist on `{$type}`."
            : "The method `{$method}()` of `{$type}` is {$declared}, so PHPUnit can't replace it in a double.";
    }

    /**
     * The nearest real declared method behind an `@method` tag on the class's
     * traits, parent chain, or parent interfaces, or null.
     */
    private static function inheritedRealMethod(
        Codebase $codebase,
        string $class,
        string $method,
    ): ?FunctionLikeMetadata {
        $metadata = $codebase->getClassLike($class);
        if ($metadata === null) {
            return null;
        }

        // Walk traits and parents nearest-first so a `final` or non-public override isn't bypassed.
        $current = $metadata;
        while ($current !== null) {
            foreach ($current->usedTraits as $trait) {
                $found = $codebase->getDeclaringMethod($trait, $method);
                if ($found !== null && !$found->flags->contains(MetadataFlags::MAGIC_METHOD)) {
                    return $found;
                }
            }

            $parentName = $current->directParentClass;
            if ($parentName === null) {
                break;
            }

            $found = $codebase->getDeclaringMethod($parentName, $method);
            if ($found !== null && !$found->flags->contains(MetadataFlags::MAGIC_METHOD)) {
                return $found;
            }

            $current = $codebase->getClassLike($parentName);
        }

        foreach ($metadata->parentInterfaces as $interface) {
            $found = $codebase->getDeclaringMethod($interface, $method);
            if ($found !== null && !$found->flags->contains(MetadataFlags::MAGIC_METHOD)) {
                return $found;
            }
        }

        return null;
    }

    /**
     * Whether the interface is `Traversable` without implementing `IteratorAggregate`,
     * so PHPUnit synthesizes the `Iterator` methods on its double.
     */
    private static function isDirectTraversable(ClassLikeMetadata $class): bool
    {
        if ($class->kind !== ClassLikeKind::Interface) {
            return false;
        }

        $name = strtolower($class->name);
        if ($name === 'iteratoraggregate') {
            return false;
        }

        $parents = array_map(strtolower(...), $class->parentInterfaces);

        return (
            ($name === 'traversable' || in_array('traversable', $parents, strict: true))
            && !in_array('iteratoraggregate', $parents, strict: true)
        );
    }

    /**
     * Whether a call to a method for selecting protected methods appears in the file.
     */
    private static function selectsMethods(NodeAnalysisContext $context): bool
    {
        // The double may come from a helper in another file. A call anywhere in this file counts.
        $code = CodeMask::code($context->source->contents);
        $calls = 'getMockBuilder|createPartialMock|onlyMethods|getMockForTrait|getMockForAbstractClass';

        return preg_match('/->\s*(?:' . $calls . ')\s*\(/i', $code) === 1;
    }

    /**
     * Whether a call for adding missing methods appears in the file on PHPUnit 10 or 11.
     */
    private static function addsMethods(NodeAnalysisContext $context): bool
    {
        // Missing methods can be added with `addMethods()`. They can also be added with the
        // `$mockedMethods` argument of `getMockForTrait()` or `getMockForAbstractClass()`. Only the
        // method name is checked here.
        return (
            PHPUnitFeatures::addsMockMethods($context->codebase)
            && preg_match(
                '/->\s*(?:addMethods|getMockForTrait|getMockForAbstractClass)\s*\(/i',
                CodeMask::code($context->source->contents),
            ) === 1
        );
    }
}
