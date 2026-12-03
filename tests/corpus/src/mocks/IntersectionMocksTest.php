<?php

/**
 * @file
 * Doubles of several interfaces at once.
 */

declare(strict_types=1);

namespace Corpus;

use PHPUnit\Framework\TestCase;

final class IntersectionMocksTest extends TestCase
{
    /**
     * The double has the methods of every interface and of MockObject.
     */
    public function testMock(): void
    {
        $double = $this->createMockForIntersectionOfInterfaces([ThingLabelInterface::class, Clock::class]);
        $double->expects($this->once())->method('now')->willReturn(1);
        $double->label();
        $double->now();
        $this->takesClock($double);
    }

    /**
     * A stub has the methods of every interface.
     */
    public function testStub(): void
    {
        $double = $this->createStubForIntersectionOfInterfaces(['Corpus\ThingLabelInterface', Clock::class]);
        $double->label();
        $double->now();
        // @mago-expect analysis:non-existent-method
        $double->expects($this->once());
    }

    /**
     * A name string can start with a backslash.
     */
    public function testLeadingBackslash(): void
    {
        $double = $this->createStubForIntersectionOfInterfaces(['\\Corpus\\ThingLabelInterface', '\\Corpus\\Clock']);
        $double->label();
        $this->takesClock($double);
    }

    /**
     * A stub of one class doesn't take expectations either.
     */
    public function testStubOfOneClass(): void
    {
        $stub = $this->createStub(Clock::class);
        // @mago-expect analysis:non-existent-method
        $stub->expects($this->once());
    }

    /**
     * A list built at runtime gets the return type declared by PHPUnit.
     *
     * @param list<class-string> $interfaces
     */
    public function testDynamic(array $interfaces): void
    {
        $double = $this->createMockForIntersectionOfInterfaces($interfaces);
        // @mago-expect analysis:non-existent-method
        $double->now();
    }

    /**
     * A list rejected by PHPUnit is reported, and the call gets the return type declared by PHPUnit.
     */
    public function testInvalidInputsFallback(): void
    {
        // @mago-expect analysis:phpunit/mock-invalid-intersection
        $single = $this->createMockForIntersectionOfInterfaces([Clock::class]);
        // @mago-expect analysis:non-existent-method
        $single->now();

        // @mago-expect analysis:phpunit/mock-invalid-intersection
        $duplicate = $this->createMockForIntersectionOfInterfaces([Clock::class, Clock::class]);
        // @mago-expect analysis:non-existent-method
        $duplicate->now();

        // @mago-expect analysis:phpunit/mock-invalid-intersection
        $duplicateCase = $this->createMockForIntersectionOfInterfaces(['Corpus\Clock', 'corpus\clock']);
        // @mago-expect analysis:non-existent-method
        $duplicateCase->now();

        // @mago-expect analysis:phpunit/mock-invalid-intersection
        $concrete = $this->createMockForIntersectionOfInterfaces([Clock::class, \stdClass::class]);
        // @mago-expect analysis:non-existent-method
        $concrete->now();

        // @mago-expect analysis:phpunit/mock-invalid-intersection
        $stubConcrete = $this->createStubForIntersectionOfInterfaces([Clock::class, Thing::class]);
        // @mago-expect analysis:non-existent-method
        $stubConcrete->now();

        // @mago-expect analysis:phpunit/mock-invalid-intersection
        $empty = $this->createMockForIntersectionOfInterfaces([]);
        // @mago-expect analysis:non-existent-method
        $empty->now();
    }

    /**
     * PHPUnit throws when two interfaces have the same method, also one inherited from a shared parent.
     */
    public function testSharedMethod(): void
    {
        // @mago-expect analysis:phpunit/mock-invalid-intersection
        $inherited = $this->createMockForIntersectionOfInterfaces([LabelledClock::class, Clock::class]);
        // @mago-expect analysis:non-existent-method
        $inherited->now();

        // @mago-expect analysis:phpunit/mock-invalid-intersection
        static::createStubForIntersectionOfInterfaces([ThingLabelInterface::class, LabelledClock::class]);

        // @mago-expect analysis:phpunit/mock-invalid-intersection
        $this->createMockForIntersectionOfInterfaces([Clock::class, IntersectionTimer::class]);

        // @mago-expect analysis:phpunit/mock-invalid-intersection
        $this->createMockForIntersectionOfInterfaces([IntersectionLeft::class, IntersectionRight::class]);
    }

    /**
     * PHPUnit doubles these lists, so they aren't reported and get the intersection type.
     *
     * A parent without methods is shared, and methods of `@method` tags aren't found by
     * reflection. Method names are compared case-sensitively, as in PHPUnit. A method declared
     * again in another case keeps only the child's spelling.
     */
    public function testValidLists(): void
    {
        $marked = $this->createMockForIntersectionOfInterfaces([
            IntersectionMarkedA::class,
            IntersectionMarkedB::class,
        ]);
        $marked->first();
        $marked->second();

        $tagged = $this->createStubForIntersectionOfInterfaces([
            IntersectionTaggedA::class,
            IntersectionTaggedB::class,
        ]);
        $tagged->one();
        $tagged->two();

        $cased = $this->createStubForIntersectionOfInterfaces([IntersectionLower::class, IntersectionUpper::class]);
        $cased->bar();

        $redeclared = $this->createStubForIntersectionOfInterfaces([
            IntersectionCaseChild::class,
            IntersectionLowerToo::class,
        ]);
        $redeclared->Foo();
    }

    /**
     * A list with a spread can hold more names, so one known name isn't reported.
     *
     * @param list<class-string> $more
     */
    public function testSpread(array $more): void
    {
        $spread = $this->createMockForIntersectionOfInterfaces([Clock::class, ...$more]);
        // @mago-expect analysis:non-existent-method
        $spread->now();

        $list = [Clock::class];
        foreach ($more as $name) {
            $list[] = $name;
        }

        $this->createMockForIntersectionOfInterfaces($list);
    }

    /**
     * A name string of an unknown interface is reported. Mago reports an unknown `::class` constant.
     */
    public function testUnknownInterface(): void
    {
        // @mago-expect analysis:phpunit/mock-invalid-intersection
        $this->createMockForIntersectionOfInterfaces([Clock::class, 'Corpus\MissingInterface']);
        // @mago-expect analysis:non-existent-class-like
        $this->createMockForIntersectionOfInterfaces([Clock::class, MissingInterface::class]);
    }

    private function takesClock(Clock $clock): void {}
}

interface IntersectionTimer
{
    public function now(): int;
}

interface IntersectionBase
{
    public function base(): void;
}

interface IntersectionLeft extends IntersectionBase {}

interface IntersectionRight extends IntersectionBase {}

interface IntersectionMarker {}

interface IntersectionMarkedA extends IntersectionMarker
{
    public function first(): void;
}

interface IntersectionMarkedB extends IntersectionMarker
{
    public function second(): void;
}

/**
 * @method int magic()
 */
interface IntersectionTaggedA
{
    public function one(): int;
}

/**
 * @method int magic()
 */
interface IntersectionTaggedB
{
    public function two(): int;
}

interface IntersectionLower
{
    public function foo(): int;
}

interface IntersectionUpper
{
    public function FOO(): int;

    public function bar(): int;
}

interface IntersectionCaseChild extends IntersectionLower
{
    public function Foo(): int;
}

interface IntersectionLowerToo
{
    public function foo(): int;
}
