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
     * A union mock in a docblock is accepted where the mocked type is expected.
     *
     * So is the union mock of a subclass.
     */
    public function testPassedAsArgument(): void
    {
        $this->takesThing($this->thing);
        $this->takesThing($this->special);
    }

    /**
     * A union that may hold null is still reported for the null.
     */
    public function testNullablePassedAsArgument(): void
    {
        // @mago-expect analysis:possibly-null-argument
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

/**
 * Declares the mocks used by its subclass.
 */
abstract class NativeMockUnionBase extends TestCase
{
    protected Thing|MockObject|null $inherited = null;

    /**
     * A mock documented as a union in the parent class.
     *
     * @var \Corpus\Thing|\PHPUnit\Framework\MockObject\MockObject
     */
    protected $documented;

    /**
     * Returns a mock with a native union type.
     */
    protected function inheritedHelper(): Thing|MockObject
    {
        return $this->createMock(Thing::class);
    }

    /**
     * Returns a mock documented as a union.
     *
     * @return \Corpus\Thing|\PHPUnit\Framework\MockObject\MockObject
     */
    abstract protected function abstractHelper(): object;
}

/**
 * Passes mocks with a native union type, which also takes a mock of an unrelated class.
 */
final class NativeMockUnionsTest extends NativeMockUnionBase
{
    private Thing|MockObject $native;

    private static Thing|MockObject $static;

    /**
     * A mock with the same union in the native type and in the docblock.
     *
     * @var \Corpus\Thing|\PHPUnit\Framework\MockObject\MockObject
     */
    private Thing|MockObject $both;

    /**
     * A mock with a union only in the docblock.
     *
     * @var \Corpus\Thing|\PHPUnit\Framework\MockObject\MockObject
     */
    private object $mock;

    /**
     * Builds the mocks.
     */
    protected function setUp(): void
    {
        $this->native = $this->createMock(Thing::class);
        self::$static = $this->createMock(Thing::class);
        $this->both = $this->createMock(Thing::class);
        $this->mock = $this->createMock(Thing::class);
    }

    /**
     * A property with a native union is reported, also one from the parent class.
     */
    public function testProperty(): void
    {
        // @mago-expect analysis:possibly-invalid-argument
        $this->takesThing($this->native);
        // @mago-expect analysis:possibly-null-argument
        // @mago-expect analysis:possibly-invalid-argument
        $this->takesThing($this->inherited);
        // @mago-expect analysis:possibly-invalid-argument
        $this->takesThing(self::$static);
    }

    /**
     * A property with a union in its docblock isn't reported, also one from the parent class.
     */
    public function testDocumentedProperty(): void
    {
        $this->takesThing($this->mock);
        $this->takesThing($this->both);
        $this->takesThing($this->documented);
    }

    /**
     * A parameter with a native union is reported, also after a call on it. A documented one isn't.
     *
     * @param \Corpus\Thing|\PHPUnit\Framework\MockObject\MockObject $documented
     *   A mock.
     */
    public function testParameter(Thing|MockObject $native, object $documented): void
    {
        $native->method('onlyOnThing');
        // @mago-expect analysis:possibly-invalid-argument
        $this->takesThing($native);
        $this->takesThing($documented);
    }

    /**
     * A parameter with a native union is reported when a comment before the call mentions it.
     */
    public function testMentionedParameter(Thing|MockObject $value): void
    {
        // $value may be a mock of another class.
        // @mago-expect analysis:possibly-invalid-argument
        $this->takesThing($value);
    }

    /**
     * A parameter with a native union is reported after it's read, and each time it's passed.
     */
    public function testReadParameter(Thing|MockObject $value): void
    {
        echo get_debug_type($value);
        // @mago-expect analysis:possibly-invalid-argument
        $this->takesThing($value);
        // @mago-expect analysis:possibly-invalid-argument
        $this->takesThing($value);
    }

    /**
     * A documented parameter isn't reported after a comment, a read or an earlier call with it.
     *
     * @param \Corpus\Thing|\PHPUnit\Framework\MockObject\MockObject $value
     *   A mock.
     */
    public function testReadDocumentedParameter(object $value): object
    {
        // $value = the documented mock.
        echo get_debug_type($value);
        $this->takesThing($value);
        $seen = [];
        $seen[spl_object_id($value)] = true;
        $this->takesThing($value);
        unset($seen);

        return $value;
    }

    /**
     * A documented parameter is reported when the method assigns another value to it.
     *
     * @param \Corpus\Thing|\PHPUnit\Framework\MockObject\MockObject $first
     *   A mock.
     * @param \Corpus\Thing|\PHPUnit\Framework\MockObject\MockObject $second
     *   A mock.
     * @param \Corpus\Thing|\PHPUnit\Framework\MockObject\MockObject $third
     *   A mock.
     */
    public function testAssignedParameter(object $first, object $second, object $third): void
    {
        $first = $this->nativeHelper(1);
        // @mago-expect analysis:possibly-invalid-argument
        $this->takesThing($first);
        foreach ([$this->nativeHelper(1)] as $second) {
            // @mago-expect analysis:possibly-invalid-argument
            $this->takesThing($second);
        }

        [$third] = [$this->nativeHelper(1)];
        // @mago-expect analysis:possibly-invalid-argument
        $this->takesThing($third);
    }

    /**
     * A closure's parameter is reported, also with the name of a documented parameter.
     *
     * @param \Corpus\Thing|\PHPUnit\Framework\MockObject\MockObject $value
     *   A mock.
     */
    public function testClosureParameter(object $value): \Closure
    {
        unset($value);

        return function (#[\SensitiveParameter] int $count, Thing|MockObject $value): void {
            unset($count);
            // @mago-expect analysis:possibly-invalid-argument
            $this->takesThing($value);
        };
    }

    /**
     * An inline tag isn't looked up, so the parameter's native union is reported.
     */
    public function testInlineTag(Thing|MockObject $value): void
    {
        // @mago-expect analysis:redundant-docblock-type
        /** @var \Corpus\Thing|\PHPUnit\Framework\MockObject\MockObject $value */
        // @mago-expect analysis:possibly-invalid-argument
        $this->takesThing($value);
    }

    /**
     * A call to a method with a native union return type is reported, and a documented one isn't.
     */
    public function testReturn(): void
    {
        // @mago-expect analysis:possibly-invalid-argument
        $this->takesThing($this->nativeHelper(max(1, 2)));
        // @mago-expect analysis:possibly-invalid-argument
        $this->takesThing(self::staticHelper());
        // @mago-expect analysis:possibly-invalid-argument
        $this->takesThing($this->nativeHelper(count([')'])));
        // @mago-expect analysis:possibly-invalid-argument
        $this->takesThing(parent::inheritedHelper());
        $this->takesThing($this->inheritedHelper());
        $this->takesThing($this->abstractHelper());
        $this->takesThing($this->documentedHelper());
    }

    /**
     * The declaration behind a local variable isn't looked up, so it's reported for both kinds of union.
     */
    public function testLocalVariable(): void
    {
        $native = $this->nativeHelper(1);
        // @mago-expect analysis:possibly-invalid-argument
        $this->takesThing($native);
        $documented = $this->documentedHelper();
        // @mago-expect analysis:possibly-invalid-argument
        $this->takesThing($documented);
    }

    /**
     * Returns a mock with a native union type.
     */
    private function nativeHelper(int $count): Thing|MockObject
    {
        unset($count);

        return $this->native;
    }

    /**
     * Returns an object with a native union type.
     */
    private static function staticHelper(): Thing|MockObject
    {
        return new Thing();
    }

    /**
     * Returns a mock documented as a union.
     *
     * @return \Corpus\Thing|\PHPUnit\Framework\MockObject\MockObject
     */
    private function documentedHelper(): object
    {
        return $this->mock;
    }

    /**
     * Overrides the parent's native union with a documented one.
     *
     * @return \Corpus\Thing|\PHPUnit\Framework\MockObject\MockObject
     */
    protected function inheritedHelper(): Thing|MockObject
    {
        return $this->mock;
    }

    /**
     * Implements a method with the docblock type only in the parent class.
     */
    protected function abstractHelper(): Thing|MockObject
    {
        return $this->mock;
    }

    /**
     * Stands in for code that takes the mocked type.
     */
    private function takesThing(Thing $thing): void {}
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
