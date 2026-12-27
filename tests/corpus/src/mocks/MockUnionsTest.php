<?php

/**
 * @file
 * Mocks documented as a union of the mocked type and MockObject.
 */

declare(strict_types=1);

namespace Corpus;

use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Stand-in for an external mocking library's expectation builder.
 */
interface ThirdPartyExpectation
{
    public function andReturn(mixed $value): void;
}

/**
 * Stand-in for an external mocking library whose `expects()` takes a method name.
 */
interface ThirdPartyExpects
{
    public function expects(string $method): ThirdPartyExpectation;
}

/**
 * Configures doubles documented with union types, as in older tests.
 */
final class MockUnionsTest extends TestCase
{
    /**
     * A mock, documented as a union.
     *
     * @var \Corpus\Thing|\PHPUnit\Framework\MockObject\MockObject
     */
    protected $thing;

    /**
     * A stub, which doesn't take expectations.
     *
     * @var \Corpus\Thing|\PHPUnit\Framework\MockObject\Stub
     */
    protected $stub;

    /**
     * A mock documented as the mocked type alone.
     *
     * @var \Corpus\Thing
     */
    protected $plain;

    /**
     * A mock of a subclass, documented as a union.
     *
     * @var \Corpus\SpecialThing|\PHPUnit\Framework\MockObject\MockObject
     */
    protected $special;

    /**
     * A mock that may be missing, documented as a union.
     *
     * @var \Corpus\Thing|\PHPUnit\Framework\MockObject\MockObject|null
     */
    protected $maybe;

    /**
     * A mock that may be of an unrelated class, documented as a union.
     *
     * @var \Corpus\Thing|\Corpus\Other|\PHPUnit\Framework\MockObject\MockObject
     */
    protected $either;

    /**
     * Builds the doubles.
     */
    protected function setUp(): void
    {
        $this->thing = $this->createMock(Thing::class);
        $this->stub = $this->createStub(Thing::class);
        $this->plain = $this->createMock(Thing::class);
    }

    /**
     * The MockObject methods work on the mocked half, so the chain keeps its type.
     */
    public function testConfigured(): void
    {
        $this->thing->expects($this->once())->method('onlyOnThing');
        $this->thing->method('onlyOnThing');
    }

    /**
     * A method missing from the mocked type is still reported as missing.
     */
    public function testUnknownMethod(): void
    {
        // @mago-expect analysis:non-existent-method
        $this->thing->method('notOnThing');
    }

    /**
     * A mock typed as the mocked class alone is reported once per call.
     */
    public function testPlainType(): void
    {
        // @mago-expect analysis:phpunit/mock-call-on-plain-type
        $this->plain
            ->expects($this->once())
            ->method('onlyOnThing')
            ->willReturnCallback(static function (): void {});
        // @mago-expect analysis:phpunit/mock-call-on-plain-type
        $this
            ->plainHelper()
            ->method('onlyOnThing')
            ->willReturnCallback(static function (): void {});
        // @mago-expect analysis:non-existent-method
        $this->plain->method('notOnThing');
    }

    /**
     * A static call isn't a mock call, since a double is an object. Mago reports the missing method.
     */
    public function testStaticCall(): void
    {
        // @mago-expect analysis:non-existent-method
        Thing::expects($this->once());
        // @mago-expect analysis:non-existent-method
        Thing::method('onlyOnThing');
        // @mago-expect analysis:non-existent-method
        static::expects($this->once());
    }

    /**
     * A first-class callable isn't a mock call. Mago reports the missing method, on a union too.
     * On a plain type the callable is `never`, so the argument gets `no-value`.
     */
    public function testFirstClassCallable(): void
    {
        // @mago-expect analysis:non-existent-method
        // @mago-expect analysis:no-value
        self::keep($this->plain->expects(...));
        // @mago-expect analysis:non-existent-method
        // @mago-expect analysis:no-value
        self::keep($this->plain->method(...));
        // @mago-expect analysis:non-existent-method
        self::keep($this->thing->expects(...));
    }

    /**
     * Takes a first-class callable, so the call isn't an unused statement.
     */
    private static function keep(\Closure $closure): void
    {
        unset($closure);
    }

    /**
     * A wrong object argument to `expects()` on a union is reported once, by
     * Mago, against `MockObject::expects()`. The rest of the chain keeps its
     * type, so `method()` isn't reported. A quoted method name is reported
     * twice: `invalid-argument` against `MockObject::expects()` and
     * `non-existent-method` on `Thing`.
     */
    public function testUnionWrongInvocationRule(): void
    {
        // @mago-expect analysis:invalid-argument(1)
        $this->thing->expects(new \stdClass())->method('onlyOnThing');
        // @mago-expect analysis:invalid-argument(1)
        // @mago-expect analysis:non-existent-method(1)
        $this->thing->expects('onlyOnThing');
    }

    /**
     * On a plain type, `expects()` with a quoted method name is reported by
     * Mago as `non-existent-method`. With any other single positional
     * argument, the call is reported as `mock-call-on-plain-type`.
     */
    public function testPlainExpectsArgumentGuard(
        \PHPUnit\Framework\MockObject\Rule\InvocationOrder $matcher,
        mixed $mixedMatcher,
        object $objectMatcher,
    ): void {
        // @mago-expect analysis:phpunit/mock-call-on-plain-type
        $this->plain->expects($matcher);
        // @mago-expect analysis:phpunit/mock-call-on-plain-type
        $this->plain->expects($mixedMatcher);
        // @mago-expect analysis:phpunit/mock-call-on-plain-type
        $this->plain->expects($objectMatcher);
        // @mago-expect analysis:phpunit/mock-call-on-plain-type
        $this->plain->expects(new \stdClass());

        // @mago-expect analysis:non-existent-method
        $this->plain->expects('store');
    }

    /**
     * `expects('method')` from another mocking library isn't typed as a
     * PHPUnit expectation. On a union with a class that doesn't declare
     * `expects()`, Mago reports the missing method.
     */
    public function testThirdPartyExpectsWithMethodName(
        ThirdPartyExpects $thirdParty,
        Thing|ThirdPartyExpects $unionThirdParty,
    ): void {
        $thirdParty->expects('store')->andReturn(1);

        // @mago-expect analysis:non-existent-method
        $unionThirdParty->expects('store');
    }

    /**
     * An object that isn't a mock is reported the same way, since its type
     * looks the same.
     */
    public function testRealObject(): void
    {
        $thing = new Thing();
        // @mago-expect analysis:phpunit/mock-call-on-plain-type
        $thing->method('onlyOnThing');
    }

    /**
     * A mock that keeps its intersection type is fine.
     */
    public function testIntersection(): void
    {
        $mock = $this->createMock(Thing::class);
        $mock->expects($this->once())->method('onlyOnThing');
        $this->takesThing($mock);
    }

    /**
     * Returns a mock under the mocked class's type.
     */
    private function plainHelper(): Thing
    {
        return $this->createMock(Thing::class);
    }

    /**
     * A mock of an unrelated class also satisfies this native union.
     */
    public function testNativeUnionPassedAsArgument(Thing|MockObject $value): void
    {
        // @mago-expect analysis:possibly-invalid-argument
        $this->takesThing($value);
    }

    /**
     * A union in a docblock also allows a mock of an unrelated class, even
     * when the other member is a subclass of the expected type.
     */
    public function testPassedAsArgument(): void
    {
        // @mago-expect analysis:possibly-invalid-argument
        $this->takesThing($this->thing);
        // @mago-expect analysis:possibly-invalid-argument
        $this->takesThing($this->special);
    }

    /**
     * A nullable union can hold either null or an unrelated mock.
     */
    public function testNullablePassedAsArgument(): void
    {
        // @mago-expect analysis:possibly-null-argument
        // @mago-expect analysis:possibly-invalid-argument
        $this->takesThing($this->maybe);
    }

    /**
     * A union with an unrelated class is still reported.
     */
    public function testUnrelatedPassedAsArgument(): void
    {
        // @mago-expect analysis:possibly-invalid-argument
        $this->takesThing($this->either);
    }

    /**
     * A union with a scalar next to the mock half is still reported too.
     *
     * @param \Corpus\Thing|\PHPUnit\Framework\MockObject\MockObject|int $value
     *   A mock, or a number.
     */
    public function testScalarPassedAsArgument(Thing|MockObject|int $value): void
    {
        // @mago-expect analysis:possibly-invalid-argument
        $this->takesThing($value);
    }

    /**
     * Stands in for code that takes the mocked type.
     */
    private function takesThing(Thing $thing): void {}

    /**
     * The stub half of the union doesn't have `expects()`.
     */
    public function testExpectationOnStub(): void
    {
        // @mago-expect analysis:non-existent-method
        $this->stub->expects($this->once());
    }
}

// Corpus: PHPUnit 12 only.
/**
 * Configures a stub documented as a union with the stub interface.
 */
final class StubUnionCallbackTest extends TestCase
{
    /**
     * A stub, documented as a union.
     *
     * @var \Corpus\Thing|\PHPUnit\Framework\MockObject\Stub
     */
    protected $stub;

    /**
     * Builds the stub.
     */
    protected function setUp(): void
    {
        $this->stub = $this->createStub(Thing::class);
    }

    /**
     * On PHPUnit 12.1 to 12.5, both halves of the union get the same builder, so the closure is analyzed once.
     */
    public function testCallbackAnalyzedOnce(): void
    {
        $this->stub
            ->method('onlyOnThing')
            ->willReturnCallback(static function (): void {
                // @mago-expect analysis:non-existent-function(1)
                corpus_missing_function();
            });
    }
}
