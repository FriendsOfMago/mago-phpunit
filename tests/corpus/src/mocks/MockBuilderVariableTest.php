<?php

/**
 * @file
 * The method and the return values are checked when the builder from
 * `expects()` or `method()` is kept in a variable first. The call order
 * isn't checked there.
 */

declare(strict_types=1);

namespace Corpus;

use PHPUnit\Framework\MockObject\Stub\ReturnStub;
use PHPUnit\Framework\TestCase;

final class MockBuilderVariableTest extends TestCase
{
    public function testMethod(): void
    {
        $mock = $this->createMock(Accounts::class);
        $expectation = $mock->expects($this->once());
        // @mago-expect analysis:phpunit/mock-undefined-method
        $expectation->method('missing');
        $other = $mock->expects($this->once());
        $other->method('total');
    }

    public function testReturn(): void
    {
        $mock = $this->createMock(Accounts::class);
        $expectation = $mock->expects($this->once());
        $total = $expectation->method('total');
        // @mago-expect analysis:phpunit/mock-invalid-return
        $total->willReturn('5');
        $total->willReturn(5);

        $name = $mock->expects($this->once());
        $name->method('name');
        // @mago-expect analysis:phpunit/mock-invalid-return
        $name->willReturn(5);

        $stub = $this->createStub(Accounts::class);
        $rate = $stub->method('rate');
        // @mago-expect analysis:phpunit/mock-invalid-return
        $rate->willReturn('1.5');
    }

    /**
     * `method()` and the call after it are checked in one chain on the variable too.
     */
    public function testReturnInChain(): void
    {
        $mock = $this->createMock(Accounts::class);
        $expectation = $mock->expects($this->once());
        // @mago-expect analysis:phpunit/mock-invalid-return
        $expectation->method('total')->willReturn('5');
        $with = $mock->expects($this->once());
        // @mago-expect analysis:phpunit/mock-invalid-return
        $with->method('total')->with()->willReturn('5');
        $will = $mock->expects($this->once());
        // @mago-expect analysis:phpunit/mock-invalid-return
        $will->method('total')->will(new ReturnStub('5'));
        $valid = $mock->expects($this->once());
        $valid->method('total')->willReturn(5);
    }

    /**
     * The method name can be set through another reference to the same
     * builder, so a call on the variable isn't checked for the call order.
     */
    public function testCallOrder(): void
    {
        $mock = $this->createMock(Accounts::class);
        $expectation = $mock->expects($this->once());
        $expectation->with()->method('total');
        $expectation->withAnyParameters();

        $alias = $mock->expects($this->once());
        $other = $alias;
        $other->method('total');
        $alias->with();

        $closure = $mock->expects($this->once());
        $configure = static function () use ($closure): void {
            $closure->method('total');
        };
        $configure();
        $closure->with();

        $configured = $mock->expects($this->once());
        $configured->method('total');
        $configured->with()->willReturn(1);
    }

    /**
     * A chain that ends with the failing call is reported too.
     */
    public function testChainEndsEarly(): void
    {
        $mock = $this->createMock(Accounts::class);
        // @mago-expect analysis:phpunit/mock-call-order
        $mock->expects($this->once())->with();
        // @mago-expect analysis:phpunit/mock-call-order
        $mock
            ->expects($this->once())
            ->willReturnCallback(static fn(): int => 1)
            ->with();
    }

    /**
     * A builder that has the method on one branch only isn't checked.
     */
    public function testBranch(bool $flag): void
    {
        $mock = $this->createMock(Accounts::class);
        $expectation = $mock->expects($this->once());
        if ($flag) {
            $expectation->method('total');
        }

        $expectation->with();
    }
}
