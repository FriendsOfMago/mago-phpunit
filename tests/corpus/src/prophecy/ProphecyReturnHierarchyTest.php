<?php

/**
 * @file
 * Values of a class that isn't known, or that has a parent that isn't known.
 * Such a class may still be an instance of the returned class.
 */

declare(strict_types=1);

namespace Corpus;

use Corpus\Missing\Vendor;
use PHPUnit\Framework\TestCase;
use Prophecy\PhpUnit\ProphecyTrait;

interface Vault
{
    public function owner(): ?Owner;

    /**
     * @return list<Owner>
     */
    public function owners(): array;

    /**
     * @return \Generator<int, Owner>
     */
    public function each(): \Generator;

    /**
     * @return class-string<Owner>
     */
    public function type(): string;

    public function size(): int;
}

// @mago-expect analysis:non-existent-class-like
class VendorChild extends Vendor {}

class Stranger {}

final class ProphecyReturnHierarchyTest extends TestCase
{
    use ProphecyTrait;

    // @mago-expect analysis:non-existent-class-like
    /**
     * @param list<Vendor> $vendors
     */
    // @mago-expect analysis:non-existent-class-like(2)
    public function testUnknownClass(Vendor $vendor, VendorChild $child, Vendor|int $either, array $vendors): void
    {
        $vault = $this->prophesize(Vault::class);
        $vault->owner()->willReturn($vendor);
        $vault->owner()->willReturn($child, null);
        $vault->owner()->willReturn($this->prophesize(VendorChild::class));
        $vault->owner()->willReturn($this->prophesize(VendorChild::class)->reveal());
        $vault->owners()->willReturn($vendors);
        $vault->owners()->willReturn([$vendor, $child]);
        $vault->each()->willYield([$child]);
        $vault->type()->willReturn(VendorChild::class);
        // The `int` never fits.
        // @mago-expect analysis:phpunit/prophecy-invalid-return
        $vault->owner()->willReturn($either);
    }

    // @mago-expect analysis:non-existent-class-like
    public function testUnknownInterface(\Countable&Vendor $both): void
    {
        $this->prophesize(Vault::class)->owner()->willReturn($both);
    }

    /**
     * A part that never fits is reported next to an unknown class, and so is
     * an unknown class for a type that no object fits.
     */
    // @mago-expect analysis:non-existent-class-like
    public function testPartsThatNeverFit(VendorChild $child, Vendor $vendor, Stranger $stranger): void
    {
        $vault = $this->prophesize(Vault::class);
        // @mago-expect analysis:phpunit/prophecy-invalid-return
        $vault->owners()->willReturn([$vendor, 5]);
        // @mago-expect analysis:phpunit/prophecy-invalid-return
        $vault->owners()->willReturn([$child, $stranger]);
        // @mago-expect analysis:phpunit/prophecy-invalid-return
        $vault->each()->willYield([$child, 5]);
        // @mago-expect analysis:phpunit/prophecy-invalid-return
        $vault->owner()->willReturn([$vendor]);
        // @mago-expect analysis:phpunit/prophecy-invalid-return
        $vault->owner()->willReturn(VendorChild::class);
        // @mago-expect analysis:phpunit/prophecy-invalid-return
        $vault->size()->willReturn($vendor);
    }

    /**
     * A class that is known with all its parents is still reported.
     */
    public function testKnownClass(Stranger $stranger): void
    {
        $vault = $this->prophesize(Vault::class);
        // @mago-expect analysis:phpunit/prophecy-invalid-return
        $vault->owner()->willReturn($stranger);
        // @mago-expect analysis:phpunit/prophecy-invalid-return
        $vault->owner()->willReturn($this->prophesize(Stranger::class));
        // @mago-expect analysis:phpunit/prophecy-invalid-return
        $vault->owners()->willReturn([$stranger]);
        // @mago-expect analysis:phpunit/prophecy-invalid-return
        $vault->each()->willYield([$stranger]);
    }
}
