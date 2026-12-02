<?php

declare(strict_types=1);

namespace MagoPHPUnit\Analyzer\Mock;

use Mago\Sdk\Analyzer\Metadata\FunctionLikeMetadata;
use Mago\Sdk\Analyzer\Metadata\MemberIdentifier;
use Mago\Sdk\Analyzer\Metadata\MetadataFlags;
use Mago\Sdk\Analyzer\MethodTarget;
use Mago\Sdk\Analyzer\NodeAnalysisContext;
use Mago\Sdk\Analyzer\Type;
use Mago\Sdk\Analyzer\Type\NamedObjectType;
use Mago\Sdk\Analyzer\Type\Visibility;
use Mago\Sdk\Syntax\CallExpression;
use Mago\Sdk\Syntax\Node;
use Mago\Sdk\Syntax\SourceFile;
use MagoPHPUnit\Internal\Type\Bottom;
use MagoPHPUnit\Internal\Type\Types;

use function array_map;
use function array_values;
use function count;
use function strtolower;

/**
 * Finds the double method configured by a call on PHPUnit's invocation
 * builder, such as `willReturn()`.
 *
 * `$double->expects($this->once())->method('save')->with(1)->willReturn(true)`
 * is followed back through `with()` to `method('save')`, and from there
 * through `expects()` to the double.
 *
 * @internal
 *
 * @mago-expect lint:cyclomatic-complexity
 * @mago-expect lint:kan-defect
 * @mago-expect lint:too-many-methods
 */
final class ConfiguredMethod
{
    /**
     * PHPUnit's invocation builders. PHPUnit 10, 11 and 12.0 return the
     * `Builder\` types, and later versions the other ones.
     */
    private const BUILDERS = [
        'PHPUnit\Framework\MockObject\Builder\InvocationStubber',
        'PHPUnit\Framework\MockObject\Builder\InvocationMocker',
        'PHPUnit\Framework\MockObject\InvocationStubber',
        'PHPUnit\Framework\MockObject\InvocationMocker',
    ];

    /**
     * @param FunctionLikeMetadata $metadata The method.
     * @param string $name The method as `Class::method()`.
     * @param Type $double The type of the double.
     * @param Type $returnType The native return type of the method, with
     *   `parent` resolved.
     * @param Node|null $doubleNode The expression of the double, such as
     *   `$stub`, or null when the builder is kept in a variable.
     */
    private function __construct(
        public readonly FunctionLikeMetadata $metadata,
        public readonly string $name,
        public readonly Type $double,
        public readonly Type $returnType,
        public readonly ?Node $doubleNode,
    ) {}

    /**
     * Targets the builder method of the given name.
     *
     * @return non-empty-list<MethodTarget>
     */
    public static function targets(string $method): array
    {
        return array_map(static fn(string $class): MethodTarget => MethodTarget::exact(
            $class,
            $method,
        ), self::BUILDERS);
    }

    /**
     * Whether the class is one of PHPUnit's invocation builders.
     */
    public static function isBuilder(string $class): bool
    {
        foreach (self::BUILDERS as $builder) {
            if (strtolower($builder) === strtolower($class)) {
                return true;
            }
        }

        return false;
    }

    /**
     * The method configured by the call, when the call doesn't have named
     * arguments and the method has a native return type, or null.
     */
    public static function of(NodeAnalysisContext $context, CallExpression $call): ?self
    {
        foreach ($call->arguments as $argument) {
            if ($argument->name !== null) {
                return null;
            }
        }

        $expression = $call->receiver;
        while ($expression !== null) {
            $inner = CallExpression::fromExpression($context->source, $expression);
            if ($inner === null || !$inner->isMethod() || $inner->receiver === null) {
                break;
            }

            // The receiver of `method()` can be a builder kept in a variable, as in
            // `$expectation->method('send')->willReturn(1);`. The double is then read from the type.
            if (strtolower($inner->getName($context->source) ?? '') === 'method') {
                return self::method($context, $inner) ?? self::tagged($context, $call);
            }

            $expression = $inner->receiver;
        }

        return self::tagged($context, $call);
    }

    /**
     * The method named in the type of the call's receiver, set by
     * MockerTypeProvider, or null.
     *
     * The chain doesn't start at the double here, as in
     * `$send = $double->expects(...)->method('send'); $send->willReturn(1);`.
     */
    private static function tagged(NodeAnalysisContext $context, CallExpression $call): ?self
    {
        $receiver = $call->receiver === null ? null : $context->analysis->getExpressionType($call->receiver);
        $tagged = MockerTypeProvider::tagged($receiver);
        $names = Types::literalStrings($tagged[1] ?? null);
        if ($tagged === null || $names === null || count($names) !== 1 || $names[0] === '') {
            return null;
        }

        $classes = Doubles::classes($tagged[0]);

        return $classes === [] ? null : self::configured($context, $classes, $names[0], $tagged[0], null);
    }

    /**
     * The `expects()` call of `$double->expects(...)->method()`, given the
     * receiver of `method()`. Null when the receiver isn't such a chain.
     *
     * The `id()` and `after()` calls between `expects()` and `method()` are
     * skipped.
     */
    private static function expects(SourceFile $source, Node $receiver): ?CallExpression
    {
        $expression = $receiver;
        while (true) {
            $call = CallExpression::fromExpression($source, $expression);
            if ($call === null || !$call->isMethod() || $call->receiver === null) {
                return null;
            }

            $name = strtolower($call->getName($source) ?? '');
            if ($name === 'expects') {
                return $call;
            }

            if ($name !== 'id' && $name !== 'after') {
                return null;
            }

            $expression = $call->receiver;
        }
    }

    /**
     * `void` or `never` when the native return type is one of them, or null.
     *
     * @return 'void'|'never'|null
     */
    public function bottom(): ?string
    {
        return Bottom::of($this->returnType);
    }

    /**
     * The method named by `method('name')` on a double, when its return
     * values are checked, or null.
     */
    private static function method(NodeAnalysisContext $context, CallExpression $setUp): ?self
    {
        // The parameter is named `$constraint` where `method()` declares one.
        $argument = $setUp->arguments[0] ?? null;
        $double = $setUp->receiver;
        if (
            $argument === null
            || $double === null
            || $argument->unpacked
            || count($setUp->arguments) !== 1
            || $argument->name !== null && strtolower($argument->name) !== 'constraint'
        ) {
            return null;
        }

        $double = self::expects($context->source, $double)->receiver ?? $double;

        [$nameType, $doubleType] = $context->analysis->getMultipleExpressionTypes([$argument->value, $double]);
        $names = Types::literalStrings($nameType);
        $classes = Doubles::classes($doubleType);
        if ($names === null || count($names) !== 1 || $names[0] === '' || $doubleType === null || $classes === []) {
            return null;
        }

        return self::configured($context, $classes, $names[0], $doubleType, $double);
    }

    /**
     * The method of the double's classes with the name, when its return values are checked, or null.
     *
     * @param non-empty-list<non-empty-string> $classes
     */
    private static function configured(
        NodeAnalysisContext $context,
        array $classes,
        string $name,
        Type $doubleType,
        ?Node $double,
    ): ?self {
        $method = self::declaring($context, $classes, $name);
        $class = $method?->identifier->class;
        $returnType = $method?->declaredReturnType?->type;
        $returnType = $returnType === null || $class === null ? null : self::withParent($context, $returnType, $class);

        return $method === null || $returnType === null
            ? null
            : new self($method, "{$class}::{$method->originalName}()", $doubleType, $returnType, $double);
    }

    /**
     * The method of the double's classes with the name, when PHPUnit can
     * configure it, or null.
     *
     * PHPUnit doesn't create a double of interfaces that declare the same
     * method, so only a method declared once is checked.
     *
     * @param non-empty-list<non-empty-string> $classes
     */
    private static function declaring(NodeAnalysisContext $context, array $classes, string $name): ?FunctionLikeMetadata
    {
        $codebase = $context->codebase;
        $identifiers = [];
        foreach ($classes as $class) {
            $identifiers[] = new MemberIdentifier($class, $name);
        }

        $declaring = [];
        foreach ($codebase->getMultipleDeclaringMethods($identifiers) as $index => $metadata) {
            if ($metadata === null) {
                continue;
            }

            if ($metadata->flags->contains(MetadataFlags::MAGIC_METHOD)) {
                $metadata = ReflectedMethods::inherited($codebase, $classes[$index], $name);
                if ($metadata === null) {
                    continue;
                }
            }

            $class = $metadata->identifier->class;
            if ($class === null) {
                continue;
            }

            $declaring[strtolower($class)] = $metadata;
        }

        $method = count($declaring) === 1 ? array_values($declaring)[0] : null;

        // `method()` itself fails for these methods. MockMethodHook reports them.
        if (
            $method === null
            || $method->final
            || $method->static
            || $method->constructor
            || $method->visibility === Visibility::Private
        ) {
            return null;
        }

        return $method;
    }

    /**
     * The return type with a native `parent` replaced by the parent class of
     * the declaring class, or null when that class isn't known.
     */
    private static function withParent(NodeAnalysisContext $context, Type $returnType, string $class): ?Type
    {
        $atomics = [];
        $parent = null;
        foreach ($returnType->atomicTypes as $atomic) {
            if (!$atomic instanceof NamedObjectType || strtolower($atomic->name) !== 'parent') {
                $atomics[] = $atomic;
                continue;
            }

            // The parent's name is read from its own metadata, since the child's has it lowercased.
            $parentName = $context->codebase->getClassLike($class)?->directParentClass;
            $parent ??= $parentName === null ? null : $context->codebase->getClassLike($parentName)?->originalName;
            if ($parent === null) {
                return null;
            }

            $atomics = [...$atomics, ...Type::namedObject($parent)->atomicTypes];
        }

        return $parent === null ? $returnType : Type::fromAtomics(...$atomics);
    }
}
