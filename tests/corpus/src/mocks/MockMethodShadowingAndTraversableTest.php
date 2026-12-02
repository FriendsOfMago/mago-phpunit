<?php

/**
 * @file
 * Inherited methods shadowed by `@method` tags, and `Iterator` methods on
 * `Traversable` doubles.
 */

declare(strict_types=1);

namespace Corpus;

use IteratorAggregate;
use PHPUnit\Framework\TestCase;
use Traversable;

class ShadowedBase
{
    public function findAll(): object
    {
        return new Thing();
    }

    final public function sealed(): object
    {
        return new Thing();
    }

    protected function inner(): object
    {
        return new Thing();
    }

    // @mago-expect analysis:unused-method
    private function hidden(): object
    {
        return new Thing();
    }
}

/**
 * @method SpecialThing findAll()
 * @method SpecialThing sealed()
 * @method SpecialThing inner()
 * @method SpecialThing hidden()
 * @method SpecialThing onlyTagged()
 */
class ShadowedChild extends ShadowedBase
{
    /**
     * @param list<mixed> $arguments
     */
    public function __call(string $name, array $arguments): mixed
    {
        return null;
    }
}

class ShadowedMidFinal extends ShadowedBase
{
    final public function findAll(): object
    {
        return new SpecialThing();
    }
}

/**
 * @method SpecialThing findAll()
 */
class ShadowedGrandChild extends ShadowedMidFinal {}

interface ShadowedBaseInterface
{
    public function label(): string;
}

/**
 * @method non-empty-string label()
 * @method string onlyTagged()
 */
interface ShadowedSubInterface extends ShadowedBaseInterface {}

/**
 * @method string greet()
 */
class ShadowedTraitUser
{
    use Greets;
}

/**
 * @extends Traversable<int, string>
 */
interface DirectItems extends Traversable {}

interface NestedItems extends DirectItems {}

/**
 * @extends IteratorAggregate<int, string>
 */
interface AggregateItems extends IteratorAggregate {}

final class MockMethodShadowingAndTraversableTest extends TestCase
{
    /**
     * A `@method` tag narrowing an inherited real method doesn't hide it from PHPUnit.
     */
    public function testShadowedMethods(): void
    {
        $child = $this->createMock(ShadowedChild::class);
        $child->method('findAll')->willReturn(new Thing());
        // @mago-expect analysis:phpunit/mock-invalid-return
        $child->method('findAll')->willReturn('x');
        // @mago-expect analysis:phpunit/mock-undefined-method
        $child->method('sealed');
        // @mago-expect analysis:phpunit/mock-undefined-method
        $child->method('inner');
        // @mago-expect analysis:phpunit/mock-undefined-method
        $child->method('hidden');
        // @mago-expect analysis:phpunit/mock-undefined-method
        $child->method('onlyTagged');
        // @mago-expect analysis:phpunit/mock-undefined-method
        $child->method('dynamicOnly');

        // A `final` override in an intermediate parent still blocks mocking.
        $grandChild = $this->createMock(ShadowedGrandChild::class);
        // @mago-expect analysis:phpunit/mock-undefined-method
        $grandChild->method('findAll');

        $iface = $this->createMock(ShadowedSubInterface::class);
        $iface->method('label')->willReturn('ok');
        // @mago-expect analysis:phpunit/mock-invalid-return
        $iface->method('label')->willReturn(123);
        // @mago-expect analysis:phpunit/mock-undefined-method
        $iface->method('onlyTagged');

        $traitUser = $this->createMock(ShadowedTraitUser::class);
        $traitUser->method('greet');
    }

    /**
     * PHPUnit adds the `Iterator` methods when doubling `Traversable` or an
     * interface that extends it without `IteratorAggregate`.
     */
    public function testTraversable(): void
    {
        $direct = $this->createStub(DirectItems::class);
        $direct->method('current');
        $direct->method('key');
        $direct->method('next');
        $direct->method('rewind');
        $direct->method('valid');
        // @mago-expect analysis:phpunit/mock-undefined-method
        $direct->method('missing');

        $nested = $this->createStub(NestedItems::class);
        $nested->method('current');

        $raw = $this->createStub(Traversable::class);
        $raw->method('current');
        $raw->method('rewind');
        // @mago-expect analysis:phpunit/mock-undefined-method
        $raw->method('missing');

        $aggregate = $this->createStub(AggregateItems::class);
        $aggregate->method('getIterator');
        // @mago-expect analysis:phpunit/mock-undefined-method
        $aggregate->method('current');

        $rawAggregate = $this->createStub(IteratorAggregate::class);
        $rawAggregate->method('getIterator');
        // @mago-expect analysis:phpunit/mock-undefined-method
        $rawAggregate->method('current');

        $intersection = $this->createStubForIntersectionOfInterfaces([DirectItems::class, AggregateItems::class]);
        $intersection->method('getIterator');
        // @mago-expect analysis:phpunit/mock-undefined-method
        $intersection->method('current');
    }
}
