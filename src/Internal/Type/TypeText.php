<?php

declare(strict_types=1);

namespace MagoPHPUnit\Internal\Type;

use Mago\Sdk\Analyzer\Type;
use Mago\Sdk\Analyzer\Type\ArrayItem;
use Mago\Sdk\Analyzer\Type\ArrayKeyKind;
use Mago\Sdk\Analyzer\Type\AtomicType;
use Mago\Sdk\Analyzer\Type\ClassLikeStringKind;
use Mago\Sdk\Analyzer\Type\ClassLikeStringType;
use Mago\Sdk\Analyzer\Type\EnumType;
use Mago\Sdk\Analyzer\Type\GenericParameterType;
use Mago\Sdk\Analyzer\Type\IntegerType;
use Mago\Sdk\Analyzer\Type\IterableType;
use Mago\Sdk\Analyzer\Type\KeyedArrayType;
use Mago\Sdk\Analyzer\Type\ListElement;
use Mago\Sdk\Analyzer\Type\ListType;
use Mago\Sdk\Analyzer\Type\NamedObjectType;
use Mago\Sdk\Analyzer\Type\ObjectProperty;
use Mago\Sdk\Analyzer\Type\ObjectShapeType;
use Mago\Sdk\Analyzer\Type\ScalarType;
use Mago\Sdk\Analyzer\Type\ScalarTypeKind;
use Mago\Sdk\Analyzer\Type\StringCasing;
use Mago\Sdk\Analyzer\Type\StringLiteralKind;
use Mago\Sdk\Analyzer\Type\StringType;
use WeakMap;

use function array_filter;
use function array_flip;
use function array_key_exists;
use function array_map;
use function array_unique;
use function count;
use function implode;
use function in_array;
use function is_bool;
use function is_int;
use function strlen;
use function strpbrk;

/**
 * Prints a type for an issue message, with the parts of arrays and generics.
 *
 * The SDK prints an array or a list atomic type as `array` or `list` alone.
 *
 * @internal
 *
 * @mago-expect lint:cyclomatic-complexity
 * @mago-expect lint:kan-defect
 * @mago-expect lint:too-many-methods
 */
final class TypeText
{
    /**
     * The longest string literal printed as it is.
     */
    private const LITERAL_LENGTH = 40;

    /**
     * The longest type printed with all its literals and shapes.
     */
    private const TYPE_LENGTH = 150;

    /**
     * The longest shape printed as a shape in the short form.
     */
    private const SHAPE_LENGTH = 100;

    /**
     * The scalar kinds printed as `array-key` in a key with both `int` and `string`.
     */
    private const KEY_KINDS = [
        ScalarTypeKind::ArrayKey,
        ScalarTypeKind::Integer,
        ScalarTypeKind::String,
        ScalarTypeKind::ClassLikeString,
    ];

    /**
     * The parts of each type printed so far. The merge of arrays reads the parts of their values again.
     *
     * @var WeakMap<Type, list<array{AtomicType, string}>>
     */
    private readonly WeakMap $printed;

    /**
     * @param bool $short Whether literals are printed as their base types and long shapes as generic arrays.
     */
    private function __construct(
        private readonly bool $short,
    ) {
        $this->printed = new WeakMap();
    }

    /**
     * The type as written in a docblock, such as `array<string, Foo>`.
     */
    public static function of(Type $type): string
    {
        return (new self(short: false))->text($type);
    }

    /**
     * The type of a value as written in a docblock, in a shorter form when it's long.
     *
     * A type longer than TYPE_LENGTH is printed again in a shorter form.
     * String and int literals are printed as `string` and `int`. An enum
     * case is printed as its enum, and a class name literal as
     * `class-string`. A union member covered by another member is left out,
     * such as `non-empty-string` next to `string`. A union with `mixed` is
     * `mixed`, `true|false` is `bool`, and `int|string` in a key is
     * `array-key`.
     *
     * A shape that's still longer than SHAPE_LENGTH is printed as a list or
     * an array of the union of its values. When a union is still longer than
     * SHAPE_LENGTH, its arrays are merged into one array of the union of
     * their keys and values. That's done for every union, such as the whole
     * value, the values of a list or an array, an iterable's values and a
     * generic parameter.
     *
     * The shorter form is a wider type than the full text, so a value that
     * doesn't fit a type still doesn't fit it in the shorter form. The type
     * that the value is compared with is printed with of(), since its shorter
     * form could take the value. The full text is kept when the shorter form
     * isn't shorter.
     */
    public static function value(Type $type): string
    {
        $text = (new self(short: false))->text($type);
        if (strlen($text) <= self::TYPE_LENGTH) {
            return $text;
        }

        $short = (new self(short: true))->text($type);

        return strlen($short) < strlen($text) ? $short : $text;
    }

    /**
     * The type as written in a docblock, in the form set by `$short`.
     *
     * A long union of arrays is merged into one array in the short form, as in values().
     */
    private function text(Type $type): string
    {
        return $this->short ? $this->values([$this->parts($type)]) : $this->joined($this->parts($type));
    }

    /**
     * Each atomic type of the type with its text.
     *
     * The shape code joins these texts again for the union of its values,
     * and the merge of arrays reads them again for the values of each array.
     * The parts are kept for each type, so each type is printed once.
     *
     * @return list<array{AtomicType, string}>
     */
    private function parts(Type $type): array
    {
        $parts = $this->printed[$type] ?? null;
        if ($parts !== null) {
            return $parts;
        }

        $parts = array_map(fn(AtomicType $atomic): array => [$atomic, $this->atomic($atomic)], $type->atomicTypes);
        $this->printed[$type] = $parts;

        return $parts;
    }

    /**
     * The texts of atomic types joined as a union, with an intersection in parentheses.
     *
     * @param list<array{AtomicType, string}> $parts
     * @param bool $key Whether the union is the key type of an array.
     */
    private function joined(array $parts, bool $key = false): string
    {
        if ($this->short) {
            $parts = self::widened($parts, $key);
        }

        $union = count($parts) > 1;

        return implode(
            '|',
            array_unique(array_map(static fn(array $part): string => $union
                && ($part[0] instanceof NamedObjectType || $part[0] instanceof GenericParameterType)
                && ($part[0]->intersections ?? []) !== []
                    ? "({$part[1]})"
                    : $part[1], $parts)),
        );
    }

    /**
     * The atomic type as written in a docblock.
     */
    private function atomic(AtomicType $atomic): string
    {
        return match (true) {
            $atomic instanceof ListType => $this->list($atomic),
            $atomic instanceof KeyedArrayType => $this->keyedArray($atomic),
            $atomic instanceof IterableType => 'iterable<'
                . $this->text($atomic->keyType)
                . ', '
                . $this->text($atomic->valueType)
                . '>',
            $atomic instanceof NamedObjectType => $this->object($atomic),
            $atomic instanceof ObjectShapeType => $this->shape($atomic),
            Closures::isClosure($atomic) => 'Closure',
            $atomic instanceof ScalarType && $atomic->kind === ScalarTypeKind::Boolean && is_bool($atomic->refinement)
                => $atomic->refinement ? 'true' : 'false',
            $atomic instanceof ScalarType && $atomic->refinement instanceof IntegerType
                => $this->integer($atomic->refinement),
            $atomic instanceof ScalarType
                && $atomic->refinement instanceof StringType
                && $atomic->refinement->literalKind === StringLiteralKind::Value
                && $atomic->refinement->literalValue !== null
                => $this->literal($atomic->refinement->literalValue),
            $atomic instanceof ScalarType
                && $atomic->kind === ScalarTypeKind::String
                && $atomic->refinement instanceof StringType
                => $this->string($atomic->refinement),
            $atomic instanceof ScalarType && $atomic->refinement instanceof ClassLikeStringType
                => $this->classString($atomic->refinement),
            $atomic instanceof EnumType && $this->short => $atomic->name,
            $atomic instanceof GenericParameterType => implode('&', [
                $atomic->name,
                ...array_map($this->atomic(...), $atomic->intersections ?? []),
            ]),
            default => (string) $atomic,
        };
    }

    /**
     * A string type that isn't a literal, such as `non-empty-string` or
     * `lowercase-string`.
     */
    private function string(StringType $refinement): string
    {
        if ($refinement->callable || $refinement->numeric) {
            return $refinement->callable ? 'callable-string' : 'numeric-string';
        }

        $empty = match (true) {
            $refinement->truthy => 'non-falsy-',
            $refinement->nonEmpty => 'non-empty-',
            default => '',
        };
        $casing = match ($refinement->casing) {
            StringCasing::Lowercase => 'lowercase-',
            StringCasing::Uppercase => 'uppercase-',
            StringCasing::Unspecified => '',
        };
        $literal = $refinement->literalKind === StringLiteralKind::Unspecified ? 'literal-' : '';

        return "{$empty}{$literal}{$casing}string";
    }

    /**
     * An object shape, such as `object{name: string, age?: int}`.
     */
    private function shape(ObjectShapeType $atomic): string
    {
        $properties = array_map(
            fn(ObjectProperty $property): string => (
                $property->name . ($property->optional ? '?' : '') . ': ' . $this->text($property->type)
            ),
            $atomic->properties,
        );
        if (!$atomic->sealed) {
            $properties[] = '...';
        }

        return 'object{' . implode(', ', $properties) . '}';
    }

    /**
     * A class string, such as `class-string<Foo>` or `Foo::class`.
     *
     * A class name literal is `class-string` in the short form.
     */
    private function classString(ClassLikeStringType $refinement): string
    {
        $kind = $refinement->kind ?? ClassLikeStringKind::Class_;

        return match (true) {
            $refinement->literal !== null => $this->short ? $kind->value : "{$refinement->literal}::class",
            $refinement->constraint !== null => "{$kind->value}<" . $this->atomic($refinement->constraint) . '>',
            default => $kind->value,
        };
    }

    /**
     * A string literal in quotes, or `string` when it's long or has a
     * backtick, a quote or a line break, which would break the message.
     * It's `string` in the short form too.
     */
    private function literal(string $value): string
    {
        return $this->short
        || strlen($value) > self::LITERAL_LENGTH
        || strpbrk($value, characters: "`'\\\r\n") !== false
            ? 'string'
            : "'{$value}'";
    }

    /**
     * An integer type as written in a docblock, such as `5`,
     * `positive-int` or `int<1, 10>`.
     */
    private function integer(IntegerType $refinement): string
    {
        $literal = $refinement->getLiteralValue();
        $minimum = $refinement->minimum;
        $maximum = $refinement->maximum;

        return match (true) {
            $literal !== null => $this->short ? 'int' : (string) $literal,
            $minimum === null && $maximum === null => 'int',
            $minimum === 1 && $maximum === null => 'positive-int',
            $minimum === 0 && $maximum === null => 'non-negative-int',
            $minimum === null && $maximum === -1 => 'negative-int',
            $minimum === null && $maximum === 0 => 'non-positive-int',
            default => 'int<' . ($minimum ?? 'min') . ', ' . ($maximum ?? 'max') . '>',
        };
    }

    /**
     * A list as `list<T>` or as a shape such as `list{int, string}` or `list{int, ...<string>}`.
     */
    private function list(ListType $atomic): string
    {
        if ($atomic->knownElements !== null) {
            $parts = array_map(fn(ListElement $element): array => $this->parts($element->type), $atomic->knownElements);
            $values = array_map($this->joined(...), $parts);
            $elements = array_map(
                static fn(ListElement $element, string $value): string => $element->optional
                    ? "{$element->index}?: {$value}"
                    : $value,
                $atomic->knownElements,
                $values,
            );
            $rest = $this->parts($atomic->elementType);
            $restText = $this->union([$rest]);
            if ($restText !== 'never') {
                $elements[] = "...<{$restText}>";
            }

            $text = 'list{' . implode(', ', $elements) . '}';
            if (!$this->short || strlen($text) <= self::SHAPE_LENGTH) {
                return $text;
            }

            return (
                (self::listRequired($atomic) ? 'non-empty-list<' : 'list<') . $this->values([...$parts, $rest]) . '>'
            );
        }

        return (
            ($atomic->nonEmpty ? 'non-empty-list<' : 'list<')
            . $this->values([$this->parts($atomic->elementType)])
            . '>'
        );
    }

    /**
     * Whether a list is non-empty in the way it's printed.
     *
     * A list shape is non-empty when it has a required element. A list
     * printed as `list<T>` uses its own flag.
     */
    private static function listRequired(ListType $atomic): bool
    {
        if ($atomic->knownElements === null) {
            return $atomic->nonEmpty;
        }

        return (
            array_filter($atomic->knownElements, static fn(ListElement $element): bool => !$element->optional) !== []
        );
    }

    /**
     * Whether an array is non-empty in the way it's printed.
     *
     * An array shape is non-empty when it has a required item. An array
     * printed as `array<K, V>` uses its own flag. An array printed as `array`
     * can be empty.
     */
    private static function arrayRequired(KeyedArrayType $atomic): bool
    {
        if ($atomic->knownItems === null) {
            return $atomic->nonEmpty && $atomic->keyType !== null;
        }

        return array_filter($atomic->knownItems, static fn(ArrayItem $item): bool => !$item->optional) !== [];
    }

    /**
     * An array as `array<K, V>` or as a shape such as `array{'id': int}` or `array{'id': int, ...<string, mixed>}`.
     */
    private function keyedArray(KeyedArrayType $atomic): string
    {
        if ($atomic->knownItems !== null) {
            $parts = array_map(fn(ArrayItem $item): array => $this->parts($item->type), $atomic->knownItems);
            $values = array_map($this->joined(...), $parts);
            $items = array_map(
                fn(ArrayItem $item, string $value): string => (
                    $this->key($item) . ($item->optional ? '?: ' : ': ') . $value
                ),
                $atomic->knownItems,
                $values,
            );
            $restKeys = $atomic->keyType === null ? [] : $this->parts($atomic->keyType);
            $restValues = $atomic->valueType === null ? [] : $this->parts($atomic->valueType);
            if ($atomic->keyType !== null) {
                $items[] = $this->rest($restKeys, $restValues);
            }

            $text = 'array{' . implode(', ', $items) . '}';
            if (!$this->short || strlen($text) <= self::SHAPE_LENGTH) {
                return $text;
            }

            $keys = array_map(fn(ArrayItem $item): array => $this->parts(self::keyType($item)), $atomic->knownItems);

            return (
                (self::arrayRequired($atomic) ? 'non-empty-array<' : 'array<')
                . $this->union([...$keys, $restKeys], key: true)
                . ', '
                . $this->values([...$parts, $restValues])
                . '>'
            );
        }

        if ($atomic->keyType === null || $atomic->valueType === null) {
            return 'array';
        }

        return (
            ($atomic->nonEmpty ? 'non-empty-array<' : 'array<')
            . $this->union([$this->parts($atomic->keyType)], key: true)
            . ', '
            . $this->values([$this->parts($atomic->valueType)])
            . '>'
        );
    }

    /**
     * The other items of an unsealed array shape, as `...` or `...<K, V>`.
     *
     * Mago prints `...` alone when the other keys are `array-key` and their values `mixed`.
     *
     * @param list<array{AtomicType, string}> $keys
     * @param list<array{AtomicType, string}> $values
     */
    private function rest(array $keys, array $values): string
    {
        $key = $this->joined($keys, key: true);
        $value = $this->joined($values);

        return $key === 'array-key' && $value === 'mixed' ? '...' : "...<{$key}, {$value}>";
    }

    /**
     * The type of the key of a shape item. A class constant key can be an int or a string.
     */
    private static function keyType(ArrayItem $item): Type
    {
        return match ($item->key->kind) {
            ArrayKeyKind::Integer => Type::int(),
            ArrayKeyKind::String => Type::string(),
            ArrayKeyKind::ClassLikeConstant => Type::union(Type::int(), Type::string()),
        };
    }

    /**
     * The union of the printed types, with its arrays merged when it's long in the short form.
     *
     * The arrays are merged into one `array<K, V>` of the union of their keys
     * and values, or one `list<V>` when they're all lists. The merged array
     * is non-empty only when every array is.
     *
     * @param list<list<array{AtomicType, string}>> $types
     */
    private function values(array $types): string
    {
        $text = $this->union($types);
        if (!$this->short || strlen($text) <= self::SHAPE_LENGTH) {
            return $text;
        }

        $arrays = [];
        $others = [];
        foreach ($types as $type) {
            foreach ($type as $part) {
                if ($part[0] instanceof ListType || $part[0] instanceof KeyedArrayType) {
                    $arrays[] = $part[0];
                    continue;
                }

                $others[] = $part;
            }
        }

        if (count($arrays) < 2) {
            return $text;
        }

        $merged = $this->union([[[$arrays[0], $this->merged($arrays)]], $others]);

        return strlen($merged) < strlen($text) ? $merged : $text;
    }

    /**
     * Lists and arrays merged into one `array<K, V>`, or one `list<V>` when they're all lists.
     *
     * @param non-empty-list<ListType|KeyedArrayType> $arrays
     */
    private function merged(array $arrays): string
    {
        $keys = [];
        $values = [];
        $lists = true;
        $nonEmpty = true;
        foreach ($arrays as $array) {
            if ($array instanceof ListType) {
                $keys[] = $this->parts(Type::int());
                foreach ($array->knownElements ?? [] as $element) {
                    $values[] = $this->parts($element->type);
                }

                $values[] = $this->parts($array->elementType);
                $nonEmpty = $nonEmpty && self::listRequired($array);
                continue;
            }

            $lists = false;
            foreach ($array->knownItems ?? [] as $item) {
                $keys[] = $this->parts(self::keyType($item));
                $values[] = $this->parts($item->type);
            }

            if ($array->keyType !== null && $array->valueType !== null) {
                $keys[] = $this->parts($array->keyType);
                $values[] = $this->parts($array->valueType);
            }

            if ($array->knownItems === null && $array->keyType === null) {
                // A fallback for an array type without known items or a key type. It takes any key and value.
                $keys[] = $this->parts(Type::union(Type::int(), Type::string()));
                $values[] = $this->parts(Type::mixed());
            }

            $nonEmpty = $nonEmpty && self::arrayRequired($array);
        }

        $prefix = $nonEmpty ? 'non-empty-' : '';

        return $lists
            ? "{$prefix}list<" . $this->values($values) . '>'
            : "{$prefix}array<" . $this->union($keys, key: true) . ', ' . $this->values($values) . '>';
    }

    /**
     * The union of the printed types, without `never`, such as the values of a shape and the type of its other values.
     *
     * @param list<list<array{AtomicType, string}>> $types
     * @param bool $key Whether the union is the key type of an array.
     */
    private function union(array $types, bool $key = false): string
    {
        $parts = [];
        foreach ($types as $type) {
            foreach ($type as $part) {
                if ($part[1] === 'never') {
                    continue;
                }

                $parts[] = $part;
            }
        }

        return $parts === [] ? 'never' : $this->joined($parts, $key);
    }

    /**
     * The parts with each member printed as the wider member that covers it.
     *
     * A union with `mixed` is `mixed`. `true` and `false` together are
     * `bool`. A refined string or int next to `string` or `int` is printed as
     * that base type. `int` and `string` together in a key are `array-key`.
     * The joined texts have each type once, so the wider member is printed
     * once.
     *
     * @param list<array{AtomicType, string}> $parts
     *
     * @return list<array{AtomicType, string}>
     */
    private static function widened(array $parts, bool $key): array
    {
        $texts = array_map(static fn(array $part): string => $part[1], $parts);
        foreach ($parts as $part) {
            if ($part[1] === 'mixed') {
                return [$part];
            }
        }

        // Each text is looked up in a set, so a long union isn't scanned once per member.
        $set = array_flip($texts);
        $has = static fn(string $text): bool => array_key_exists($text, $set);
        $bool = $has('bool') || $has('true') && $has('false');
        $string = $has('string');
        $int = $has('int');
        $arrayKey = $key && ($has('array-key') || $int && $string);

        return array_map(static function (array $part) use ($bool, $string, $int, $arrayKey): array {
            $kind = $part[0] instanceof ScalarType ? $part[0]->kind : null;
            $wider = match (true) {
                $arrayKey && in_array($kind, self::KEY_KINDS, strict: true) => 'array-key',
                $bool && $kind === ScalarTypeKind::Boolean => 'bool',
                $string && ($kind === ScalarTypeKind::String || $kind === ScalarTypeKind::ClassLikeString) => 'string',
                $int && $kind === ScalarTypeKind::Integer => 'int',
                default => $part[1],
            };

            return [$part[0], $wider];
        }, $parts);
    }

    /**
     * The key of a shape item, quoted when it's a string.
     */
    private function key(ArrayItem $item): string
    {
        $key = $item->key;

        return match (true) {
            is_int($key->value) => (string) $key->value,
            $key->kind === ArrayKeyKind::String => "'{$key->value}'",
            default => (string) ($key->constant ?? $key->value),
        };
    }

    /**
     * A class with its type parameters and the classes it's intersected with.
     */
    private function object(NamedObjectType $atomic): string
    {
        $text = $atomic->name;
        if (($atomic->parameters ?? []) !== []) {
            $text .= '<' . implode(', ', array_map($this->text(...), $atomic->parameters ?? [])) . '>';
        }

        foreach ($atomic->intersections ?? [] as $member) {
            $text .= '&' . $this->atomic($member);
        }

        return $text;
    }
}
