<?php

/**
 * @file
 * The method and the return value are checked when `id()` or `after()` comes
 * between `expects()` and `method()`. PHPUnit 13 deprecates both calls. The
 * deprecation is ignored here by the corpus's config.
 */

declare(strict_types=1);

namespace Corpus;

use PHPUnit\Framework\TestCase;

final class MockExpectationIdTest extends TestCase
{
    public function testMethod(): void
    {
        $mock = $this->createMock(Thing::class);
        $mock->expects($this->once())->id('first')->method('onlyOnThing');
        // @mago-expect analysis:phpunit/mock-undefined-method
        $mock->expects($this->once())->id('second')->method('notOnThing');
        // @mago-expect analysis:phpunit/mock-undefined-method
        $mock->expects($this->once())->after('first')->method('notOnThing');
        // @mago-expect analysis:phpunit/mock-undefined-method
        $mock->expects($this->once())->after('first')->id('third')->method('notOnThing');
    }

    public function testReturn(): void
    {
        $mock = $this->createMock(Accounts::class);
        $mock->expects($this->never())->id('name')->method('name')->willReturn('name');
        // @mago-expect analysis:phpunit/mock-invalid-return
        $mock->expects($this->never())->id('total')->method('total')->willReturn('5');
        $mock->expects($this->never())->after('name')->method('total')->willReturn(5);
        // @mago-expect analysis:phpunit/mock-invalid-return
        $mock->expects($this->never())->after('name')->method('total')->with()->willReturn('5');
    }
}
