<?php

/**
 * @file
 * Calls on `expects()` that need the method name before `method()` is called.
 * PHPUnit fails each of these tests.
 */

declare(strict_types=1);

namespace Corpus;

use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\MockObject\Stub\ReturnStub;
use PHPUnit\Framework\TestCase;

/**
 * A mock type of its own.
 */
interface AccountsMock extends Accounts, MockObject {}

final class MockCallOrderTest extends TestCase
{
    private MockObject&Accounts $accounts;

    /**
     * @var Accounts|MockObject
     */
    private $legacy;

    private static MockObject&Accounts $shared;

    private (MockObject&Accounts)|null $missing = null;

    protected function setUp(): void
    {
        $this->accounts = $this->createMock(Accounts::class);
        $this->legacy = $this->createMock(Accounts::class);
        self::$shared = $this->createMock(Accounts::class);
    }

    /**
     * The double can come from a property, a legacy union, a static property, a call, or a type that extends `MockObject`.
     *
     * The double can also be read with `?->`.
     */
    public function testReceivers(AccountsMock $own): void
    {
        // @mago-expect analysis:phpunit/mock-call-order
        $this->accounts->expects($this->once())->with()->method('total');
        // @mago-expect analysis:phpunit/mock-call-order
        $this->legacy->expects($this->once())->willReturn(1);
        // @mago-expect analysis:phpunit/mock-call-order
        self::$shared->expects($this->once())->with()->method('total');
        // @mago-expect analysis:phpunit/mock-call-order
        $this->createMock(Accounts::class)->expects($this->once())->willReturn(1);
        // @mago-expect analysis:phpunit/mock-call-order
        $own->expects($this->once())->with()->method('total');
        // @mago-expect analysis:phpunit/mock-call-order
        $this->missing?->expects($this->once())->with()->method('total');
    }

    public function testWithBeforeMethod(): void
    {
        $mock = $this->createMock(Accounts::class);
        // @mago-expect analysis:phpunit/mock-call-order
        $mock->expects($this->once())->with()->method('total');
        // @mago-expect analysis:phpunit/mock-call-order
        $mock->expects($this->once())->withAnyParameters()->method('total');
        // @mago-expect analysis:phpunit/mock-call-order
        $mock->expects($this->once())->with()->willReturn(1);
    }

    /**
     * The order is checked when the method's name isn't a literal too.
     */
    public function testNameNotLiteral(): void
    {
        $mock = $this->createMock(Accounts::class);
        $name = $this->name();
        // @mago-expect analysis:phpunit/mock-call-order
        $mock->expects($this->once())->with()->method($name);
    }

    public function testWillReturnBeforeMethod(): void
    {
        $mock = $this->createMock(Accounts::class);
        // @mago-expect analysis:phpunit/mock-call-order
        $mock->expects($this->once())->willReturn(1)->method('total');
        // @mago-expect analysis:phpunit/mock-call-order
        $mock->expects($this->once())->willReturnMap([])->method('total');
        // @mago-expect analysis:phpunit/mock-call-order
        $mock->expects($this->once())->willReturn(1);
    }

    /**
     * `id()` and `after()` don't set the method name.
     */
    public function testAfterId(): void
    {
        $mock = $this->createMock(Accounts::class);
        // @mago-expect analysis:phpunit/mock-call-order
        $mock->expects($this->once())->id('first')->with()->method('total');
        // @mago-expect analysis:phpunit/mock-call-order
        $mock->expects($this->once())->after('first')->willReturn(1)->method('total');
    }

    /**
     * PHPUnit stops at the first call, so the second one isn't reported.
     */
    public function testFirstCallOnly(): void
    {
        $mock = $this->createMock(Accounts::class);
        // @mago-expect analysis:phpunit/mock-call-order(1)
        $mock->expects($this->once())->with()->willReturn(1)->method('total');
        // @mago-expect analysis:phpunit/mock-call-order(1)
        $mock
            ->expects($this->once())
            ->with()
            ->willReturnCallback(static fn(): int => 1)
            ->willReturn(1);
    }

    /**
     * These calls work before `method()`, and so does the usual order.
     */
    public function testWorks(): void
    {
        $mock = $this->createMock(Accounts::class);
        $mock->expects($this->once())->method('total')->with()->willReturn(1);
        $mock->expects($this->once())->id('second')->method('total')->with()->willReturn(1);
        $mock
            ->expects($this->once())
            ->willReturnCallback(static fn(): int => 1)
            ->method('total');
        $mock->expects($this->once())->will(new ReturnStub(1))->method('total');
        $mock->expects($this->once())->willReturnSelf()->method('total');
        $name = $this->name();
        $mock->expects($this->once())->method($name)->willReturn(1);
    }
}

// Corpus: PHPUnit 13 and later.
final class MockCallOrderParameterSetsTest extends TestCase
{
    public function testParameterSetsBeforeMethod(): void
    {
        $mock = $this->createMock(Accounts::class);
        // @mago-expect analysis:phpunit/mock-call-order
        $mock->expects($this->once())->withParameterSetsInOrder([])->method('total');
        // @mago-expect analysis:phpunit/mock-call-order
        $mock->expects($this->once())->withParameterSetsInAnyOrder([])->method('total');
        // @mago-expect analysis:phpunit/mock-call-order
        $mock->expects($this->once())->withParameterSetsInPartialOrder([])->method('total');
        // @mago-expect analysis:phpunit/mock-call-order
        $mock->expects($this->once())->willReturnStrictMap([])->method('total');
    }
}

// Corpus: PHPUnit 12 and later.
/**
 * A helper of another class that is named `expects()` and names the method itself.
 */
final class AccountsExpectation
{
    public function __construct(
        private readonly \PHPUnit\Framework\MockObject\MockObject&Accounts $mock,
    ) {}

    /**
     * Expects calls of the method.
     *
     * @param non-empty-string $name
     */
    public function expects(
        string $name,
        \PHPUnit\Framework\MockObject\Rule\InvocationOrder $order,
    ): \PHPUnit\Framework\MockObject\InvocationStubber {
        return $this->mock->expects($order)->method($name);
    }
}

// Corpus: PHPUnit 12 and later.
final class MockCallOrderHelperTest extends TestCase
{
    /**
     * The chain starts at the helper's `expects()`, not at the double's.
     */
    public function testHelperNamedExpects(): void
    {
        $expectation = new AccountsExpectation($this->createMock(Accounts::class));
        $expectation->expects('total', $this->once())->willReturn(1);
    }
}
