<?php

/**
 * @file
 * A double of a class that extends itself through its parent, with an
 * `@method` tag. The parent walk stops at the cycle. The classes stay alone
 * in this file, since Mago reports the cycle on both of them.
 */

declare(strict_types=1);

namespace Corpus;

use PHPUnit\Framework\TestCase;

// @mago-expect analysis:invalid-extend
/**
 * @method string ghost()
 */
class CycleFirst extends CycleSecond {}

// @mago-expect analysis:invalid-extend
class CycleSecond extends CycleFirst {}

final class MockClassCycleTest extends TestCase
{
    /**
     * A tagged method on a class in a cycle is reported once.
     */
    public function testTaggedMethodOnCycle(): void
    {
        $double = $this->createMock(CycleFirst::class);
        // @mago-expect analysis:phpunit/mock-undefined-method
        $double->method('ghost');
    }
}
