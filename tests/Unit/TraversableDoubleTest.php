<?php

declare(strict_types=1);

namespace MagoPHPUnit\Tests;

use Mago\Sdk\Analyzer\Metadata\ClassLikeKind;
use Mago\Sdk\Analyzer\Metadata\ClassLikeMetadata;
use Mago\Sdk\Analyzer\Metadata\MetadataFlags;
use Mago\Sdk\SourceLocation;
use Mago\Sdk\Span;
use MagoPHPUnit\Analyzer\Support\TraversableDouble;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(TraversableDouble::class)]
final class TraversableDoubleTest extends TestCase
{
    /**
     * Matches the five `Iterator` methods case-insensitively.
     */
    public function testIsIteratorMethod(): void
    {
        foreach (['current', 'key', 'next', 'rewind', 'valid', 'CURRENT', 'Rewind'] as $method) {
            self::assertTrue(TraversableDouble::isIteratorMethod($method));
        }

        self::assertFalse(TraversableDouble::isIteratorMethod('getIterator'));
        self::assertFalse(TraversableDouble::isIteratorMethod('count'));
    }

    /**
     * Adds `Iterator` methods only when the combined doubled types are
     * `Traversable` through an interface and none implements `IteratorAggregate`.
     */
    public function testAddsIterator(): void
    {
        $traversable = self::interfaceMeta('Traversable');
        $items = self::interfaceMeta('App\Items', ['Traversable']);
        $nestedItems = self::interfaceMeta('App\NestedItems', ['App\Items', 'Traversable']);
        $countable = self::interfaceMeta('Countable');
        $aggregate = self::interfaceMeta('IteratorAggregate', ['Traversable']);
        $aggregateItems = self::interfaceMeta('App\AggregateItems', ['IteratorAggregate', 'Traversable']);
        $aggregateClass = self::classMeta('App\Collection', ['IteratorAggregate', 'Traversable']);
        $plainClass = self::classMeta('App\Plain');

        self::assertTrue(TraversableDouble::addsIterator([$traversable]));
        self::assertTrue(TraversableDouble::addsIterator([$items]));
        self::assertTrue(TraversableDouble::addsIterator([$nestedItems]));
        self::assertTrue(TraversableDouble::addsIterator([$items, $countable]));
        self::assertTrue(TraversableDouble::addsIterator([$plainClass, $items]));
        self::assertTrue(TraversableDouble::addsIterator([null, $items]));

        self::assertFalse(TraversableDouble::addsIterator([]));
        self::assertFalse(TraversableDouble::addsIterator([$countable]));
        self::assertFalse(TraversableDouble::addsIterator([$aggregate]));
        self::assertFalse(TraversableDouble::addsIterator([$aggregateItems]));
        self::assertFalse(TraversableDouble::addsIterator([$items, $aggregateItems]));
        self::assertFalse(TraversableDouble::addsIterator([$aggregateItems, $items]));
        self::assertFalse(TraversableDouble::addsIterator([$aggregateClass, $items]));
    }

    /**
     * Builds an interface metadata fixture.
     *
     * @param list<string> $parentInterfaces
     */
    private static function interfaceMeta(string $name, array $parentInterfaces = []): ClassLikeMetadata
    {
        return self::classLike($name, ClassLikeKind::Interface, $parentInterfaces);
    }

    /**
     * Builds a class metadata fixture.
     *
     * @param list<string> $parentInterfaces
     */
    private static function classMeta(string $name, array $parentInterfaces = []): ClassLikeMetadata
    {
        return self::classLike($name, ClassLikeKind::Class_, $parentInterfaces);
    }

    /**
     * Builds a class-like metadata fixture.
     *
     * @param list<string> $parentInterfaces
     */
    private static function classLike(string $name, ClassLikeKind $kind, array $parentInterfaces): ClassLikeMetadata
    {
        return new ClassLikeMetadata(
            name: $name,
            originalName: $name,
            kind: $kind,
            location: new SourceLocation('test.php', new Span(0, 1)),
            nameLocation: null,
            flags: new MetadataFlags(0),
            directParentClass: null,
            directParentInterfaces: $parentInterfaces,
            parentInterfaces: $parentInterfaces,
            parentClasses: [],
            requiredExtends: [],
            requiredImplements: [],
            usedTraits: [],
            unresolvedHierarchyDependencies: [],
            methods: [],
            pseudoMethods: [],
            staticPseudoMethods: [],
            properties: [],
            magicProperties: [],
            constants: [],
            enumCases: [],
            children: null,
            permittedInheritors: null,
            templates: [],
            attributes: [],
            typeAliases: [],
            mixins: [],
            enumType: null,
            sealedMethods: null,
            sealedProperties: null,
            availableVersions: [],
        );
    }
}
