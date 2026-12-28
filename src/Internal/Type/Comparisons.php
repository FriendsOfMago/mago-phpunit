<?php

declare(strict_types=1);

namespace MagoPHPUnit\Internal\Type;

use Mago\Sdk\Analyzer\Codebase;
use Mago\Sdk\Analyzer\Type;
use Mago\Sdk\Analyzer\Type\ArrayItem;
use Mago\Sdk\Analyzer\Type\AtomicType;
use Mago\Sdk\Analyzer\Type\CallableParameter;
use Mago\Sdk\Analyzer\Type\CallableSignature;
use Mago\Sdk\Analyzer\Type\CallableType;
use Mago\Sdk\Analyzer\Type\ClassLikeStringType;
use Mago\Sdk\Analyzer\Type\EnumType;
use Mago\Sdk\Analyzer\Type\GenericParameterType;
use Mago\Sdk\Analyzer\Type\IterableType;
use Mago\Sdk\Analyzer\Type\KeyedArrayType;
use Mago\Sdk\Analyzer\Type\ListElement;
use Mago\Sdk\Analyzer\Type\ListType;
use Mago\Sdk\Analyzer\Type\NamedObjectType;
use Mago\Sdk\Analyzer\Type\ReferenceType;
use Mago\Sdk\Analyzer\Type\ScalarType;
use Mago\Sdk\Analyzer\Type\SimpleAtomicType;
use Mago\Sdk\Analyzer\Type\SimpleAtomicTypeKind;
use Mago\Sdk\Analyzer\Type\Variance;
use Mago\Sdk\Analyzer\TypeComparator;
use Mago\Sdk\Analyzer\TypeComparison;

use function array_chunk;
use function array_filter;
use function array_keys;
use function array_map;
use function array_merge;
use function array_values;
use function count;

/**
 * Compares types, with any type arguments accepted for a class written without them.
 *
 * Mago fills in the missing type arguments of a class with the defaults of
 * its templates. With `@template T of Foo|null = null`, a native `Box` is
 * compared as `Box<null>`, and a `Box<Foo>` doesn't fit it, even though PHP
 * accepts it. So each missing type argument is sent as a placeholder, which
 * fits any type.
 *
 * @internal
 *
 * @mago-expect lint:cyclomatic-complexity
 * @mago-expect lint:kan-defect
 * @mago-expect lint:too-many-methods
 */
final class Comparisons
{
    /**
     * The most comparisons in one request. The SDK throws for more than 65,536.
     */
    private const BATCH = 65_536;

    /**
     * The number of templates by class name.
     *
     * @var array<string, int>
     */
    private array $counts = [];

    /**
     * Whether an unknown class is replaced too, as in `opened()`.
     */
    private bool $opens = false;

    public function __construct(
        private readonly TypeComparator $types,
        private readonly Codebase $codebase,
    ) {}

    /**
     * Whether each comparison holds, in the same order.
     *
     * @param list<TypeComparison> $comparisons
     *
     * @return list<bool>
     */
    public function multiple(array $comparisons): array
    {
        $results = [];
        foreach (array_chunk($comparisons, self::BATCH) as $batch) {
            $results[] = $this->types->compareMultiple(array_map(
                fn(TypeComparison $comparison): TypeComparison => new TypeComparison(
                    $comparison->kind,
                    $this->filled($comparison->left),
                    $this->filled($comparison->right),
                ),
                $batch,
            ));
        }

        return array_merge(...$results);
    }

    /**
     * Whether no value of each input type fits its container type, in the same order.
     *
     * Most inputs are contained by their container. Only the others are
     * compared a second time.
     *
     * @param list<array{Type, Type}> $pairs Each input type with its container type.
     *
     * @return list<bool>
     */
    public function rejected(array $pairs): array
    {
        $comparisons = [];
        foreach ($pairs as [$input, $container]) {
            $comparisons[] = TypeComparison::containedBy($input, $container);
        }

        $rejected = [];
        $others = [];
        foreach ($this->multiple($comparisons) as $index => $contained) {
            $rejected[] = false;
            if (!$contained) {
                $others[$index] = TypeComparison::canBeIdentical(...$pairs[$index]);
            }
        }

        $indexes = array_keys($others);
        foreach ($this->multiple(array_values($others)) as $index => $identical) {
            $rejected[$indexes[$index]] = !$identical;
        }

        return $rejected;
    }

    /**
     * Whether the input type is contained by the container type.
     */
    public function isContainedBy(Type $input, Type $container): bool
    {
        return $this->types->isContainedBy($this->filled($input), $this->filled($container));
    }

    /**
     * Whether a value can have both types.
     */
    public function canBeIdentical(Type $left, Type $right): bool
    {
        return $this->types->canBeIdentical($this->filled($left), $this->filled($right));
    }

    /**
     * The value's type with a placeholder for each unknown class, or the same object when every class is known.
     *
     * An object of a class that isn't installed, or whose class has a parent
     * that isn't installed, may be an instance of any class. The other parts
     * of the type are kept, so they're still compared.
     */
    public function opened(Type $value): Type
    {
        $this->opens = true;
        try {
            return $this->filled($value);
        } finally {
            $this->opens = false;
        }
    }

    /**
     * Whether the type is an object or a class string of a class that isn't known, or whose parents aren't all known.
     */
    public function isUnknown(AtomicType $atomic): bool
    {
        if ($atomic instanceof GenericParameterType) {
            return array_filter($atomic->constraint->atomicTypes, $this->isUnknown(...)) !== [];
        }

        $refinement = $atomic instanceof ScalarType ? $atomic->refinement : null;
        if ($refinement instanceof ClassLikeStringType) {
            $constraint = $refinement->constraint;

            return (
                $constraint !== null
                && $this->isUnknown($constraint)
                || ($refinement->literal ?? '') !== ''
                && !$this->isComplete($refinement->literal)
            );
        }

        if ($atomic instanceof ReferenceType) {
            return true;
        }

        if ($atomic instanceof EnumType) {
            return !$this->isComplete($atomic->name);
        }

        return (
            $atomic instanceof NamedObjectType
            && (
                !$this->isComplete($atomic->name)
                || array_filter($atomic->intersections ?? [], $this->isUnknown(...)) !== []
            )
        );
    }

    /**
     * Whether the class is known with all its parents and interfaces.
     *
     * A type without a name, which the SDK doesn't look up, counts as known.
     */
    private function isComplete(string $class): bool
    {
        return $class === '' || $this->codebase->getClassLike($class)?->hasIncompleteHierarchy() === false;
    }

    /**
     * The type with a placeholder for each missing type argument.
     *
     * The types inside an array, a list, an iterable, a callable signature or
     * another type argument are filled too.
     *
     * Returns the same object when nothing is missing. A type from the
     * analysis is sent as a short reference, and a copy is sent in full.
     */
    private function filled(Type $type): Type
    {
        $atomics = array_map($this->atomic(...), $type->atomicTypes);

        return $atomics === $type->atomicTypes ? $type : Type::fromAtomics(...$atomics)->withFlags($type->flags);
    }

    /**
     * The atomic type with its missing type arguments filled in, or the same object when nothing is missing.
     */
    private function atomic(AtomicType $atomic): AtomicType
    {
        return match (true) {
            $this->opens && $this->isUnknown($atomic) => new SimpleAtomicType(SimpleAtomicTypeKind::Placeholder),
            $atomic instanceof NamedObjectType => $this->object($atomic),
            $atomic instanceof ListType => $this->list($atomic),
            $atomic instanceof KeyedArrayType => $this->keyedArray($atomic),
            $atomic instanceof IterableType => $this->iterable($atomic),
            $atomic instanceof CallableType => $this->callable($atomic),
            default => $atomic,
        };
    }

    /**
     * Fills in the type arguments of an object and of its intersection members.
     */
    private function object(NamedObjectType $object): NamedObjectType
    {
        $given = $object->parameters ?? [];
        $parameters = array_map($this->filled(...), $given);
        $variances = $object->variances;
        for ($index = count($given); $index < $this->templates($object->name); $index++) {
            $parameters[] = Type::fromAtomic(new SimpleAtomicType(SimpleAtomicTypeKind::Placeholder));
            if ($variances !== null) {
                $variances[] = Variance::Invariant;
            }
        }

        $intersections = $object->intersections === null ? null : array_map($this->atomic(...), $object->intersections);
        if ($parameters === $given && $intersections === $object->intersections) {
            return $object;
        }

        return new NamedObjectType(
            $object->name,
            $parameters,
            $variances,
            $object->static,
            $object->isThis,
            $intersections,
            $object->remappedParameters,
        );
    }

    /**
     * How many templates the class has, or 0 for a class that isn't known.
     */
    private function templates(string $class): int
    {
        return $this->counts[$class] ??= count($this->codebase->getClassLike($class)->templates ?? []);
    }

    /**
     * Fills in the type arguments in the parameters and the return type of a callable.
     */
    private function callable(CallableType $callable): CallableType
    {
        $signature = $callable->signature;
        if ($signature === null) {
            return $callable;
        }

        $return = $signature->returnType === null ? null : $this->filled($signature->returnType);
        $parameters = array_map(function (CallableParameter $parameter): CallableParameter {
            $type = $parameter->type === null ? null : $this->filled($parameter->type);

            return $type === $parameter->type
                ? $parameter
                : new CallableParameter(
                    $parameter->name,
                    $type,
                    $parameter->closureThisType,
                    $parameter->byReference,
                    $parameter->variadic,
                    $parameter->hasDefault,
                    $parameter->outType,
                );
        }, $signature->parameters);
        if ($return === $signature->returnType && $parameters === $signature->parameters) {
            return $callable;
        }

        return new CallableType(
            new CallableSignature(
                $signature->pure,
                $signature->closure,
                $parameters,
                $return,
                $signature->source,
                $signature->constraints,
                $signature->static,
                $signature->pureBody,
            ),
            null,
        );
    }

    /**
     * Fills in the type arguments in the elements of a list.
     */
    private function list(ListType $list): ListType
    {
        $element = $this->filled($list->elementType);
        $known = $list->knownElements === null ? null : array_map(function (ListElement $item): ListElement {
            $type = $this->filled($item->type);

            return $type === $item->type ? $item : new ListElement($item->index, $item->optional, $type);
        }, $list->knownElements);

        return $element === $list->elementType && $known === $list->knownElements
            ? $list
            : new ListType($element, $known, $list->knownCount, $list->nonEmpty);
    }

    /**
     * Fills in the type arguments in the values of an array.
     */
    private function keyedArray(KeyedArrayType $array): KeyedArrayType
    {
        $value = $array->valueType === null ? null : $this->filled($array->valueType);
        $known = $array->knownItems === null ? null : array_map(function (ArrayItem $item): ArrayItem {
            $type = $this->filled($item->type);

            return $type === $item->type ? $item : new ArrayItem($item->key, $item->optional, $type);
        }, $array->knownItems);

        return $value === $array->valueType && $known === $array->knownItems
            ? $array
            : new KeyedArrayType($known, $array->keyType, $value, $array->nonEmpty);
    }

    /**
     * Fills in the type arguments in the keys and values of an iterable.
     */
    private function iterable(IterableType $iterable): IterableType
    {
        $key = $this->filled($iterable->keyType);
        $value = $this->filled($iterable->valueType);

        return $key === $iterable->keyType && $value === $iterable->valueType
            ? $iterable
            : new IterableType($key, $value, $iterable->intersections);
    }
}
