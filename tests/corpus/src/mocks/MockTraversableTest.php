<?php

/**
 * @file
 * `Iterator` methods on doubles of `Traversable` interfaces.
 */

declare(strict_types=1);

namespace Corpus;

use IteratorAggregate;
use PHPUnit\Framework\TestCase;
use Traversable;

/**
 * @extends Traversable<int, string>
 */
interface DirectItems extends Traversable {}

interface NestedItems extends DirectItems {}

/**
 * @extends IteratorAggregate<int, string>
 */
interface AggregateItems extends IteratorAggregate {}

final class MockTraversableTest extends TestCase
{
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
