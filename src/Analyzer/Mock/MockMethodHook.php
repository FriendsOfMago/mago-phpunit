<?php

declare(strict_types=1);

namespace MagoPHPUnit\Analyzer\Mock;

use Mago\Sdk\Analyzer\Codebase;
use Mago\Sdk\Analyzer\FileAnalysisRequirement;
use Mago\Sdk\Analyzer\Metadata\ClassLikeKind;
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
use MagoPHPUnit\Analyzer\Support\TraversableDouble;
use MagoPHPUnit\Internal\Declaration\NativeModifiers;
use MagoPHPUnit\Internal\PHPUnitFeatures;
use MagoPHPUnit\Internal\Text\CodeMask;
use MagoPHPUnit\Internal\Type\Types;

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
        $hook = PropertyHookCheck::parse($method);
        if ($hook !== null && PHPUnitFeatures::doublesPropertyHooks($context->codebase)) {
            return PropertyHookCheck::problem($context, $classes, ...$hook);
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

            // PHPUnit still doubles a real inherited method when a subclass has an `@method` tag for it.
            // A public alias from a `use` block isn't in Mago's metadata, so only the tag is found for it.
            if ($metadata->flags->contains(MetadataFlags::MAGIC_METHOD)) {
                $metadata = ReflectedMethods::inherited($codebase, $classes[$index], $method);
                if ($metadata === null) {
                    if (self::madePublic($codebase, $classes[$index], $method, $method)) {
                        return null;
                    }

                    continue;
                }
            }

            [$final, $visibility, $abstract] = self::modifiers($codebase, $classes[$index], $metadata, $method);
            $declared = match (true) {
                $metadata->constructor || in_array(strtolower($method), ['__construct', '__destruct'], strict: true)
                    => 'a constructor or destructor',
                $final => 'final',
                $visibility === Visibility::Private => 'private',
                $visibility === Visibility::Protected && !$abstract && !self::selectsMethods($context) => 'protected',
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
        $classLikes = $codebase->getMultipleClassLikes($classes);
        foreach ($classLikes as $class) {
            if ($class === null || $class->hasIncompleteHierarchy()) {
                return null;
            }
        }

        if (
            $declared === null
            && TraversableDouble::isIteratorMethod($method)
            && TraversableDouble::addsIterator($classLikes)
        ) {
            return null;
        }

        $type = implode('&', $classes);

        return $declared === null
            ? "The method `{$method}()` doesn't exist on `{$type}`."
            : "The method `{$method}()` of `{$type}` is {$declared}, so PHPUnit can't replace it in a double.";
    }

    /**
     * Whether the method is final, its visibility, and whether it's abstract.
     *
     * Modifiers missing from Mago's metadata are read from the files. When the class declaring the method
     * also has an `@method` tag for it, Mago keeps the tag's metadata. That metadata doesn't have a name
     * location, so the method's own modifiers are read from the class's text. A trait method can be made
     * public, or get a public alias, in the `use` block of a class of the double. The files are only read
     * for a tag's metadata, or for a trait method that isn't public.
     *
     * @return array{bool, Visibility|null, bool}
     */
    private static function modifiers(
        Codebase $codebase,
        string $class,
        FunctionLikeMetadata $metadata,
        string $method,
    ): array {
        $final = $metadata->final;
        $visibility = $metadata->visibility;
        $abstract = $metadata->abstract;
        $owner = $metadata->identifier->class;
        if ($metadata->nameLocation === null && $owner !== null) {
            $declaring = $codebase->getClassLike($owner);
            $written = $declaring === null ? null : NativeModifiers::ofMethod($declaring, $method);
            if ($written !== null) {
                $final = in_array('final', $written, strict: true);
                $abstract = in_array('abstract', $written, strict: true);
                $visibility = match (true) {
                    in_array('private', $written, strict: true) => Visibility::Private,
                    in_array('protected', $written, strict: true) => Visibility::Protected,
                    default => Visibility::Public,
                };
            }
        }

        if (
            ($visibility === Visibility::Private || $visibility === Visibility::Protected)
            && $owner !== null
            && $codebase->getClassLike($owner)?->kind === ClassLikeKind::Trait
            && self::madePublic($codebase, $class, $metadata->name, $method)
        ) {
            $visibility = Visibility::Public;
        }

        return [$final, $visibility, $abstract];
    }

    /**
     * Whether a `use` block of the class, its parents or its traits makes the trait method public or names a public alias.
     */
    private static function madePublic(Codebase $codebase, string $class, string $traitMethod, string $name): bool
    {
        $metadata = $codebase->getClassLike($class);
        if ($metadata === null) {
            return false;
        }

        foreach ($codebase->getMultipleClassLikes([
            $class,
            ...$metadata->parentClasses,
            ...$metadata->usedTraits,
        ]) as $user) {
            if ($user !== null && NativeModifiers::madePublic($user, $traitMethod, $name)) {
                return true;
            }
        }

        return false;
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
