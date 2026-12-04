<?php

/**
 * @file
 * A data provider closure that returns an object whose class has a parent
 * that isn't known, and may be iterable. The extension doesn't report it.
 */

declare(strict_types=1);

// Corpus: PHPUnit 13 and later.
namespace Corpus;

use PHPUnit\Framework\Attributes\DataProviderClosure;
use PHPUnit\Framework\TestCase;

// @mago-expect analysis:non-existent-class-like
final class LooseSets extends \Corpus\Missing\Sets {}

// Corpus: PHPUnit 13.4 and earlier.
final class ClosureProviderHierarchyTest extends TestCase
{
    #[DataProviderClosure(static function (): LooseSets {
        return new LooseSets();
    })]
    public function testLoose(int $number): void
    {
        $this->assertGreaterThan(0, $number);
    }
}

// Corpus: PHPUnit 13.5 and later.
/**
 * Mago reports the closure against the type documented by PHPUnit 13.5.
 */
final class ClosureProviderTypedHierarchyTest extends TestCase
{
    // @mago-expect analysis:invalid-argument
    #[DataProviderClosure(static function (): LooseSets {
        return new LooseSets();
    })]
    public function testLoose(int $number): void
    {
        $this->assertGreaterThan(0, $number);
    }
}
