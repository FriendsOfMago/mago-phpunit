<?php

declare(strict_types=1);

namespace MagoPHPUnit\Tests;

use Mago\Sdk\Analyzer\Type;
use Mago\Sdk\Analyzer\Type\ArrayItem;
use Mago\Sdk\Analyzer\Type\ArrayKey;
use Mago\Sdk\Analyzer\Type\ArrayKeyKind;
use Mago\Sdk\Analyzer\Type\ClassLikeStringKind;
use Mago\Sdk\Analyzer\Type\ClassLikeStringType;
use Mago\Sdk\Analyzer\Type\ClassLikeStringVariant;
use Mago\Sdk\Analyzer\Type\EnumType;
use Mago\Sdk\Analyzer\Type\GenericParameterType;
use Mago\Sdk\Analyzer\Type\GenericParent;
use Mago\Sdk\Analyzer\Type\GenericParentKind;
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
use MagoPHPUnit\Internal\Type\GenericParts;
use MagoPHPUnit\Internal\Type\TypeText;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

use function array_fill;
use function array_keys;
use function array_map;
use function array_slice;
use function count;
use function range;
use function str_repeat;
use function strlen;

/**
 * @mago-expect lint:too-many-methods
 */
#[CoversClass(TypeText::class)]
#[CoversClass(GenericParts::class)]
final class TypeTextTest extends TestCase
{
    /**
     * A string type prints its refinements in docblock syntax.
     */
    public function testPrintsStringRefinements(): void
    {
        $cases = [
            'string' => [],
            'non-empty-string' => ['nonEmpty' => true],
            'non-falsy-string' => ['truthy' => true, 'nonEmpty' => true],
            'non-empty-lowercase-string' => ['nonEmpty' => true, 'casing' => StringCasing::Lowercase],
            'uppercase-string' => ['casing' => StringCasing::Uppercase],
            'literal-string' => ['literalKind' => StringLiteralKind::Unspecified],
            'numeric-string' => ['numeric' => true],
            'callable-string' => ['callable' => true],
        ];
        foreach ($cases as $expected => $flags) {
            self::assertSame($expected, TypeText::of(self::string($flags)));
        }

        self::assertSame("'abc'", TypeText::of(Type::literalString('abc')));
    }

    /**
     * A class string prints its class or its constraint.
     */
    public function testPrintsClassStrings(): void
    {
        $foo = self::object('Foo');
        self::assertSame('class-string', TypeText::of(self::classString(ClassLikeStringVariant::Any, null, null)));
        self::assertSame('Foo::class', TypeText::of(self::classString(ClassLikeStringVariant::Literal, 'Foo', null)));
        self::assertSame(
            'class-string<Foo>',
            TypeText::of(self::classString(ClassLikeStringVariant::OfType, null, $foo)),
        );
        self::assertSame(
            'interface-string<Foo>',
            TypeText::of(Type::fromAtomic(
                new ScalarType(
                    ScalarTypeKind::ClassLikeString,
                    new ClassLikeStringType(
                        ClassLikeStringVariant::OfType,
                        ClassLikeStringKind::Interface,
                        constraint: $foo,
                    ),
                ),
            )),
        );
    }

    /**
     * An object shape prints its properties.
     */
    public function testPrintsObjectShapes(): void
    {
        $shape = new ObjectShapeType([
            new ObjectProperty('name', optional: false, type: Type::string()),
            new ObjectProperty('age', optional: true, type: Type::int()),
        ], sealed: false);
        self::assertSame('object{name: string, age?: int, ...}', TypeText::of(Type::fromAtomic($shape)));
    }

    /**
     * A template prints its intersections, in parentheses inside a union.
     */
    public function testPrintsTemplateIntersections(): void
    {
        $template = new GenericParameterType(
            'T',
            Type::object(),
            new GenericParent(GenericParentKind::ClassLike, 'Repository'),
            [new NamedObjectType('Marker', null, null, false, false, null, false)],
        );

        self::assertSame('T&Marker', TypeText::of(Type::fromAtomic($template)));
        self::assertSame('(T&Marker)|null', TypeText::of(Type::fromAtomics($template, ...Type::null()->atomicTypes)));
    }

    /**
     * A long value type is printed with its literals as base types and its long shapes as lists or arrays.
     */
    public function testShortensLongValueTypes(): void
    {
        $rows = array_map(
            static fn(string $name): Type => self::shape([
                Type::literalString($name),
                Type::literalString("icons/group/{$name}.svg"),
                Type::literalString('group'),
            ]),
            ['foo', 'bar', 'baz', 'qux', 'quux', 'corge'],
        );

        self::assertSame(
            "list{'foo', 1}",
            TypeText::value(self::shape([Type::literalString('foo'), Type::literalInt(1)])),
        );
        self::assertSame('non-empty-list<list{string, string, string}>', TypeText::value(self::shape($rows)));
        self::assertStringStartsWith(
            "list{list{'foo', 'icons/group/foo.svg', 'group'}",
            TypeText::of(self::shape($rows)),
        );

        $pairs = array_map(
            static fn(string $name): Type => self::shape([
                Type::literalString("icons/{$name}.svg"),
                Type::literalString("icons/{$name}.png"),
            ]),
            ['foo', 'bar', 'baz', 'qux'],
        );

        self::assertSame(
            'list{list{string, string}, list{string, string}, list{string, string}, list{string, string}}',
            TypeText::value(self::shape($pairs)),
        );

        $literals = array_map(
            static fn(int $number): Type => Type::literalString("value_{$number}"),
            range(start: 1, end: 20),
        );

        self::assertSame('string', TypeText::value(Type::union(...$literals)));

        // `int` is longer than a digit, so an object shape of digits keeps its full text.
        $digits = Type::fromAtomic(
            new ObjectShapeType(
                array_map(
                    static fn(int $number): ObjectProperty => new ObjectProperty(
                        "p{$number}",
                        optional: false,
                        type: Type::literalInt($number % 10),
                    ),
                    range(start: 1, end: 30),
                ),
                sealed: true,
            ),
        );
        self::assertGreaterThan(150, strlen(TypeText::of($digits)));
        self::assertSame(TypeText::of($digits), TypeText::value($digits));
    }

    /**
     * The short form of a shape has each member of the union of its values once, and the keys a class constant can have.
     */
    public function testShortensShapesToUnions(): void
    {
        $mock = new NamedObjectType(
            'Foo',
            parameters: null,
            variances: null,
            static: false,
            isThis: false,
            intersections: [self::object('MockObject')],
            remappedParameters: false,
        );
        $elements = [];
        foreach (range(start: 1, end: 8) as $number) {
            $elements[] = Type::union(Type::literalString("value_{$number}"), Type::null());
            $elements[] = Type::union(Type::literalString("other_{$number}"), Type::fromAtomic($mock));
        }

        self::assertSame('non-empty-list<string|null|(Foo&MockObject)>', TypeText::value(self::shape($elements)));

        $items = [];
        foreach (['first', 'second', 'third', 'fourth', 'fifth', 'sixth', 'seventh', 'eighth'] as $index => $key) {
            $items[] = new ArrayItem(
                $index === 0
                    ? new ArrayKey(ArrayKeyKind::ClassLikeConstant, 'Settings::FIRST', constant: 'Settings::FIRST')
                    : new ArrayKey(ArrayKeyKind::String, "{$key}_setting"),
                optional: $index > 0,
                type: Type::literalInt($index),
            );
        }

        self::assertSame(
            'non-empty-array<array-key, int>',
            TypeText::value(Type::fromAtomic(
                new KeyedArrayType($items, keyType: null, valueType: null, nonEmpty: true),
            )),
        );
    }

    /**
     * The short form merges a long union of differently shaped rows into one array of their keys and values.
     */
    public function testMergesRowsOfDifferentShapes(): void
    {
        $rows = array_map(
            static fn(int $number): Type => self::keyed([
                "label_{$number}" => Type::literalString("Label {$number}"),
                'weight' => Type::literalInt($number),
            ]),
            range(start: 1, end: 12),
        );

        self::assertGreaterThan(400, strlen(TypeText::of(self::shape($rows))));
        self::assertSame('non-empty-list<non-empty-array<string, string|int>>', TypeText::value(self::shape($rows)));

        // A row that can be empty makes the merged array possibly empty.
        $rows[] = Type::fromAtomic(
            new KeyedArrayType(
                [
                    new ArrayItem(new ArrayKey(ArrayKeyKind::String, 'note'), optional: true, type: Type::null()),
                ],
                keyType: null,
                valueType: null,
                nonEmpty: false,
            ),
        );
        self::assertSame('non-empty-list<array<string, string|int|null>>', TypeText::value(self::shape($rows)));

        // Lists are merged into a list, and lists with arrays into an array with `int` keys too.
        $lists = array_map(
            static fn(int $number): Type => self::shape(array_map(
                static fn(int $index): Type => Type::literalString("item_{$number}_{$index}"),
                range(start: 0, end: $number % 6),
            )),
            range(start: 1, end: 12),
        );
        self::assertSame('non-empty-list<non-empty-list<string>>', TypeText::value(self::shape($lists)));
        self::assertSame(
            'non-empty-list<non-empty-array<array-key, string|int>|null>',
            TypeText::value(self::shape([
                ...array_slice($lists, offset: 0, length: 6),
                ...array_slice($rows, offset: 0, length: 6),
                Type::null(),
            ])),
        );
    }

    /**
     * The short form merges a long union of rows at the top, as the value of an iterable, and as a type parameter.
     */
    public function testMergesRowsOutsideArrays(): void
    {
        $rows = Type::union(...array_map(
            static fn(int $number): Type => self::keyed([
                "label_{$number}" => Type::literalString("Label {$number}"),
                'weight' => Type::literalInt($number),
            ]),
            range(start: 1, end: 12),
        ));

        self::assertStringStartsWith("array{'label_1': 'Label 1', 'weight': 1}|", TypeText::of($rows));
        self::assertSame('non-empty-array<string, string|int>', TypeText::value($rows));
        self::assertSame(
            'iterable<string, non-empty-array<string, string|int>>',
            TypeText::value(Type::fromAtomic(new IterableType(Type::string(), $rows, intersections: null))),
        );
        self::assertSame(
            'Collection<int, non-empty-array<string, string|int>>',
            TypeText::value(Type::namedObject('Collection', Type::int(), $rows)),
        );
    }

    /**
     * The short form prints each nested row once, so deeply nested rows are printed quickly.
     */
    public function testMergesDeeplyNestedRows(): void
    {
        /**
         * Each level is a list of three rows. The first rows hold the level below, the others an int.
         *
         * @param positive-int $depth
         * @param int<1, 3> $rowsWithLists
         */
        $nested = static function (int $depth, int $rowsWithLists): Type {
            $type = Type::literalString('leaf');
            foreach (range(start: 1, end: $depth) as $level) {
                $values = [
                    ...array_fill(start_index: 0, count: $rowsWithLists, value: $type),
                    ...array_fill(start_index: 0, count: 3 - $rowsWithLists, value: Type::literalInt($level)),
                ];
                $type = self::shape(array_map(
                    static fn(int $row, Type $value): Type => self::keyed([
                        "row_{$row}_level_{$level}" => $value,
                        "padding_{$row}" => Type::literalString("padding value {$row}"),
                    ]),
                    array_keys($values),
                    $values,
                ));
            }

            return $type;
        };

        /**
         * Each level is a list of arrays of string keys and the values of the rows of the level below.
         *
         * @param positive-int $depth
         */
        $expected = static fn(int $depth, string $values): string => (
            str_repeat('non-empty-list<non-empty-array<string, ', $depth)
            . "{$values}>>"
            . str_repeat("|{$values}>>", $depth - 1)
        );
        self::assertSame(
            $expected(depth: 14, values: 'string|int'),
            TypeText::value($nested(depth: 14, rowsWithLists: 1)),
        );
        self::assertSame($expected(depth: 7, values: 'string'), TypeText::value($nested(depth: 7, rowsWithLists: 3)));
    }

    /**
     * The short form prints enum cases as their enum and class name literals as `class-string`.
     */
    public function testShortensEnumCasesAndClassStrings(): void
    {
        $suits = ['Hearts', 'Spades', 'Diamonds', 'Clubs', 'Joker', 'Trump', 'Nothing'];
        $cases = array_map(static fn(string $case): Type => Type::fromAtomic(new EnumType(
            'App\\Cards\\Suit',
            $case,
        )), $suits);
        $union = Type::union(...$cases);
        self::assertStringStartsWith('App\\Cards\\Suit::Hearts|App\\Cards\\Suit::Spades|', TypeText::of($union));
        self::assertSame('App\\Cards\\Suit', TypeText::value($union));

        $classes = array_map(static fn(string $name): Type => self::classString(
            ClassLikeStringVariant::Literal,
            "App\\Cards\\{$name}Handler",
            null,
        ), $suits);
        $union = Type::union(...$classes);
        self::assertStringStartsWith('App\\Cards\\HeartsHandler::class|', TypeText::of($union));
        self::assertSame('class-string', TypeText::value($union));
    }

    /**
     * The short form prints a union with its members covered by another member as the wider member.
     */
    public function testWidensUnionsInTheShortForm(): void
    {
        $long = static fn(Type $type): Type => self::shape(array_map(
            static fn(int $number): Type => $type,
            range(start: 1, end: 20),
        ));
        $booleans = self::shape(array_map(
            static fn(int $number): Type => ($number % 2) === 0 ? Type::true() : Type::false(),
            range(start: 1, end: 30),
        ));
        self::assertSame('non-empty-list<bool>', TypeText::value($booleans));
        self::assertSame(
            'non-empty-list<mixed>',
            TypeText::value($long(Type::union(Type::literalString('foo'), Type::mixed(), Type::null()))),
        );
        self::assertSame(
            'non-empty-list<string>',
            TypeText::value($long(Type::union(Type::nonEmptyString(), Type::literalString('foo'), Type::string()))),
        );
        self::assertSame(
            'non-empty-list<int>',
            TypeText::value($long(Type::union(Type::nonNegativeInt(), Type::literalInt(5), Type::int()))),
        );
        self::assertSame(
            'list{non-empty-string|string, non-empty-string|string}',
            TypeText::of(self::shape([
                Type::union(Type::nonEmptyString(), Type::string()),
                Type::union(Type::nonEmptyString(), Type::string()),
            ])),
        );

        // A shape with an unsealed `array-key` fallback has keys of any type.
        $items = array_map(
            static fn(int $number): ArrayItem => new ArrayItem(
                new ArrayKey(ArrayKeyKind::String, "setting_{$number}"),
                optional: false,
                type: Type::literalInt($number),
            ),
            range(start: 1, end: 12),
        );
        self::assertSame(
            'non-empty-array<array-key, int|string>',
            TypeText::value(Type::fromAtomic(
                new KeyedArrayType($items, self::arrayKey(), Type::string(), nonEmpty: true),
            )),
        );
    }

    /**
     * An unsealed shape prints its other elements or items after `...`, as Mago does.
     */
    public function testPrintsUnsealedShapes(): void
    {
        $list = Type::fromAtomic(
            new ListType(
                Type::string(),
                [
                    new ListElement(0, optional: false, type: Type::int()),
                ],
                knownCount: 1,
                nonEmpty: true,
            ),
        );
        self::assertSame('list{int, ...<string>}', TypeText::of($list));
        self::assertSame('list{int, ...<string>}', TypeText::value($list));

        $item = new ArrayItem(new ArrayKey(ArrayKeyKind::String, 'id'), optional: false, type: Type::int());
        self::assertSame(
            "array{'id': int, ...<string, mixed>}",
            TypeText::of(Type::fromAtomic(new KeyedArrayType([$item], Type::string(), Type::mixed(), nonEmpty: true))),
        );
        self::assertSame(
            "array{'id': int, ...}",
            TypeText::of(Type::fromAtomic(
                new KeyedArrayType([$item], self::arrayKey(), Type::mixed(), nonEmpty: true),
            )),
        );
        self::assertSame(
            'list{...<int>}',
            TypeText::of(Type::fromAtomic(new ListType(Type::int(), [], knownCount: 0, nonEmpty: false))),
        );

        // The short form of a long unsealed shape takes the other elements and items too.
        $literals = array_map(
            static fn(int $number): ListElement => new ListElement(
                $number,
                optional: false,
                type: Type::literalString("value_{$number}"),
            ),
            range(start: 0, end: 15),
        );
        $long = Type::fromAtomic(new ListType(Type::null(), $literals, knownCount: 16, nonEmpty: true));
        self::assertStringEndsWith("'value_15', ...<null>}", TypeText::of($long));
        self::assertSame('non-empty-list<string|null>', TypeText::value($long));

        $items = array_map(
            static fn(int $number): ArrayItem => new ArrayItem(
                new ArrayKey(ArrayKeyKind::Integer, $number),
                optional: false,
                type: Type::literalString("value_{$number}"),
            ),
            range(start: 0, end: 15),
        );
        $long = Type::fromAtomic(new KeyedArrayType($items, Type::string(), Type::float(), nonEmpty: true));
        self::assertStringEndsWith("15: 'value_15', ...<string, float>}", TypeText::of($long));
        self::assertSame('non-empty-array<array-key, string|float>', TypeText::value($long));
    }

    /**
     * The short form of a list shape is non-empty only when the shape has a required element.
     */
    public function testShortensOptionalListElements(): void
    {
        $elements = static fn(int $required): array => array_map(
            static fn(int $number): ListElement => new ListElement(
                $number,
                optional: $number >= $required,
                type: Type::literalString("value_{$number}"),
            ),
            range(start: 0, end: 15),
        );
        self::assertSame(
            'list<string>',
            TypeText::value(Type::fromAtomic(new ListType(Type::never(), $elements(0), 16, nonEmpty: false))),
        );
        self::assertSame(
            'non-empty-list<string>',
            TypeText::value(Type::fromAtomic(new ListType(Type::never(), $elements(1), 16, nonEmpty: true))),
        );
    }

    /**
     * The short form of a shape with integer keys is an array with `int` keys.
     */
    public function testShortensIntegerKeys(): void
    {
        $items = array_map(
            static fn(int $number): ArrayItem => new ArrayItem(
                new ArrayKey(ArrayKeyKind::Integer, $number * 10),
                optional: false,
                type: Type::literalString("value_{$number}"),
            ),
            range(start: 1, end: 12),
        );
        $type = Type::fromAtomic(new KeyedArrayType($items, keyType: null, valueType: null, nonEmpty: true));
        self::assertStringStartsWith("array{10: 'value_1', 20: 'value_2'", TypeText::of($type));
        self::assertSame('non-empty-array<int, string>', TypeText::value($type));
    }

    /**
     * The short form collapses a long shape inside a short shape or a generic object and keeps the outer type.
     */
    public function testShortensNestedShapes(): void
    {
        $long = self::shape(array_map(
            static fn(int $number): Type => Type::literalString("value_{$number}"),
            range(start: 1, end: 16),
        ));
        $outer = self::keyed(['rows' => $long, 'count' => Type::literalInt(16)]);
        self::assertStringStartsWith("array{'rows': list{'value_1'", TypeText::of($outer));
        self::assertSame("array{'rows': non-empty-list<string>, 'count': int}", TypeText::value($outer));

        $collection = Type::namedObject('Collection', Type::int(), $long);
        self::assertStringStartsWith("Collection<int, list{'value_1'", TypeText::of($collection));
        self::assertSame('Collection<int, non-empty-list<string>>', TypeText::value($collection));
    }

    /**
     * Generic objects are found inside arrays, intersections and object shapes.
     */
    public function testFindsGenericParts(): void
    {
        $box = Type::namedObject('Box', Type::int());
        self::assertTrue(GenericParts::in($box));
        self::assertTrue(GenericParts::in(Type::list($box)));
        self::assertTrue(GenericParts::in(Type::array(Type::string(), $box)));
        self::assertTrue(GenericParts::in(Type::fromAtomic(new ObjectShapeType([
            new ObjectProperty('box', optional: false, type: $box),
        ], sealed: true))));
        self::assertTrue(GenericParts::in(Type::fromAtomic(
            new NamedObjectType(
                'Marker',
                parameters: null,
                variances: null,
                static: false,
                isThis: false,
                intersections: $box->atomicTypes,
                remappedParameters: false,
            ),
        )));

        self::assertFalse(GenericParts::in(Type::namedObject('Box')));
        self::assertFalse(GenericParts::in(Type::list(Type::string())));
        self::assertFalse(GenericParts::in(Type::union(Type::string(), Type::null())));
    }

    /**
     * A sealed list shape with the given elements.
     *
     * @param list<Type> $elements
     */
    private static function shape(array $elements): Type
    {
        $known = [];
        foreach ($elements as $index => $element) {
            $known[] = new ListElement($index, optional: false, type: $element);
        }

        return Type::fromAtomic(new ListType(Type::never(), $known, count($known), nonEmpty: true));
    }

    /**
     * A sealed array shape with the given required string keys.
     *
     * @param array<string, Type> $items
     */
    private static function keyed(array $items): Type
    {
        $known = [];
        foreach ($items as $key => $type) {
            $known[] = new ArrayItem(new ArrayKey(ArrayKeyKind::String, $key), optional: false, type: $type);
        }

        return Type::fromAtomic(new KeyedArrayType($known, keyType: null, valueType: null, nonEmpty: true));
    }

    /**
     * The `array-key` type.
     */
    private static function arrayKey(): Type
    {
        return Type::fromAtomic(new ScalarType(ScalarTypeKind::ArrayKey));
    }

    /**
     * A string type with the given refinements.
     *
     * @param array{literalKind?: StringLiteralKind, nonEmpty?: bool, truthy?: bool, numeric?: bool, callable?: bool, casing?: StringCasing} $flags
     */
    private static function string(array $flags): Type
    {
        return Type::fromAtomic(
            new ScalarType(
                ScalarTypeKind::String,
                new StringType(
                    $flags['literalKind'] ?? StringLiteralKind::General,
                    literalValue: null,
                    numeric: $flags['numeric'] ?? false,
                    truthy: $flags['truthy'] ?? false,
                    nonEmpty: $flags['nonEmpty'] ?? false,
                    callable: $flags['callable'] ?? false,
                    casing: $flags['casing'] ?? StringCasing::Unspecified,
                ),
            ),
        );
    }

    /**
     * A class string of the given variant.
     */
    private static function classString(
        ClassLikeStringVariant $variant,
        ?string $literal,
        ?NamedObjectType $constraint,
    ): Type {
        return Type::fromAtomic(
            new ScalarType(
                ScalarTypeKind::ClassLikeString,
                new ClassLikeStringType($variant, ClassLikeStringKind::Class_, $literal, constraint: $constraint),
            ),
        );
    }

    /**
     * A plain object type of the class.
     */
    private static function object(string $class): NamedObjectType
    {
        return new NamedObjectType(
            $class,
            parameters: null,
            variances: null,
            static: false,
            isThis: false,
            intersections: null,
            remappedParameters: false,
        );
    }
}
