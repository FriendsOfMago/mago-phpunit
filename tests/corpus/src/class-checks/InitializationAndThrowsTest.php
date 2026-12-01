<?php

/**
 * @file
 * Properties set by the methods run before each test, hook methods that count
 * as used, and the exceptions of failed assertions.
 */

declare(strict_types=1);

namespace Corpus;

use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\Before;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\PostCondition;
use PHPUnit\Framework\Attributes\PreCondition;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class InitializationAndThrowsTest extends TestCase
{
    private Thing $thing;

    protected function setUp(): void
    {
        $this->thing = new Thing();
    }

    /**
     * An assertion throws when it fails. The exception is caught by PHPUnit.
     */
    public function testAssertions(): void
    {
        $this->assertSame('a', strtolower('A'));
        $this->thing->onlyOnThing();
        $this->fail('Stops here.');
    }

    /**
     * Any other exception is still reported.
     */
    public function testOtherException(): void
    {
        // @mago-expect analysis:unhandled-thrown-type
        throw new RuntimeException('Not a test failure.');
    }
}

final class NotInitializedTest extends TestCase
{
    // @mago-expect analysis:uninitialized-property
    private Thing $thing;

    protected function setUp(): void {}

    public function testThing(): void
    {
        $this->thing->onlyOnThing();
        $this->addToAssertionCount(1);
    }
}

trait PreparesThing
{
    #[Before]
    protected function prepareFromTrait(): void
    {
        // @mago-expect analysis:non-existent-property
        $this->fromTrait = new Thing();
    }
}

final class BeforeInitializationTest extends TestCase
{
    use PreparesThing;

    private Thing $thing;

    private Thing $fromTrait;

    private readonly Thing $readonly;

    private Thing $checked;

    private Thing $fromPreCondition;

    public function testThing(): void
    {
        $this->thing->onlyOnThing();
        $this->fromTrait->onlyOnThing();
        $this->readonly->onlyOnThing();
        $this->checked->onlyOnThing();
        $this->fromPreCondition->onlyOnThing();
        $this->addToAssertionCount(1);
    }

    #[Before]
    protected function prepare(): void
    {
        $this->thing = new Thing();
        $this->readonly = new Thing();
    }

    protected function assertPreConditions(): void
    {
        $this->checked = new Thing();
    }

    #[PreCondition]
    protected function prepareChecks(): void
    {
        $this->fromPreCondition = new Thing();
    }
}

final class ReadonlySetUpTest extends TestCase
{
    private readonly Thing $thing;

    protected function setUp(): void
    {
        $this->thing = new Thing();
    }

    public function testThing(): void
    {
        $this->thing->onlyOnThing();
        $this->addToAssertionCount(1);
    }
}

/**
 * Hook methods are called by PHPUnit, so they aren't reported as unused.
 */
final class HookMethodsTest extends TestCase
{
    public function testNothing(): void
    {
        $this->addToAssertionCount(1);
    }

    #[Before]
    protected function before(): void {}

    #[After]
    protected function after(): void {}

    #[PreCondition]
    protected function preCondition(): void {}

    #[PostCondition]
    protected function postCondition(): void {}

    // @mago-expect analysis:unused-method
    protected function notAHook(): void {}
}

// Corpus: PHPUnit 13 and later.

/**
 * PHPUnit 13.2 and later also call private hook methods.
 */
final class PrivateHookMethodsTest extends TestCase
{
    private Thing $thing;

    public function testThing(): void
    {
        $this->thing->onlyOnThing();
        $this->addToAssertionCount(1);
    }

    #[Before]
    private function before(): void
    {
        $this->thing = new Thing();
    }

    #[After]
    private function after(): void {}

    #[PreCondition]
    private function preCondition(): void {}

    #[PostCondition]
    private function postCondition(): void {}
}

// Corpus: PHPUnit 11 and earlier.

/**
 * The lifecycle tags of PHPUnit 10 and 11 work like the attributes.
 */
final class AnnotatedHooksTest extends TestCase
{
    private Thing $thing;

    private readonly Thing $frozen;

    private Thing $checked;

    // @mago-expect analysis:uninitialized-property
    private Thing $neverSet;

    public function testThing(): void
    {
        $this->assertSame([$this->thing, $this->frozen], [$this->thing, $this->frozen]);
        $this->assertSame([$this->checked, $this->neverSet], [$this->checked, $this->neverSet]);
    }

    /**
     * @before
     */
    protected function prepare(): void
    {
        $this->thing = new Thing();
        $this->frozen = new Thing();
    }

    /**
     * @preCondition
     */
    protected function check(): void
    {
        $this->checked = new Thing();
    }

    /**
     * @after
     */
    protected function cleanUp(): void {}

    /**
     * @postCondition
     */
    protected function verify(): void {}

    /**
     * PHPUnit ignores the tags of a method with a PHPUnit attribute.
     *
     * @before
     */
    #[Group('hooks')]
    // @mago-expect analysis:unused-method
    protected function grouped(): void {}

    // @mago-expect analysis:unused-method
    protected function unrelated(): void {}
}

// Corpus: PHPUnit 11 and earlier.

/**
 * An assignment in the tagged method's own code counts, and one in a method of the class called by it.
 */
final class AnnotatedAssignmentsTest extends TestCase
{
    private ?Thing $onBranch;

    // @mago-expect analysis:uninitialized-property
    private Thing $inComment;

    // @mago-expect analysis:uninitialized-property
    private Thing $inString;

    // @mago-expect analysis:uninitialized-property
    private Thing $inClosure;

    private Thing $inHelper;

    private Thing $inChain;

    // @mago-expect analysis:uninitialized-property
    private Thing $inTestHelper;

    // @mago-expect analysis:uninitialized-property
    private Thing $inCallable;

    private int $cleanUps = 0;

    public function testThing(): void
    {
        $this->assertSame([$this->onBranch, $this->inComment], [$this->onBranch, $this->inComment]);
        $this->assertSame([$this->inString, $this->inClosure], [$this->inString, $this->inClosure]);
        $this->assertSame([$this->inHelper, $this->inChain], [$this->inHelper, $this->inChain]);
        $this->setInTest();
        $this->assertSame([$this->inTestHelper, $this->inCallable], [$this->inTestHelper, $this->inCallable]);
    }

    /**
     * @before
     */
    protected function prepare(): void
    {
        if (getenv('MAGO_CORPUS') !== false) {
            $this->onBranch = new Thing();
        }

        // $this->inComment = new Thing();
        $this->assertSame('$this->inString = 1', '$this->inString = 1');
        $set = function (): void {
            $this->inClosure = new Thing();
        };
        $set();
        $this->setHelper();
        $this->chain();
        $later = $this->setInCallable(...);
        $this->assertIsCallable($later);
    }

    /**
     * @after
     */
    protected function cleanUp(): void
    {
        $this->cleanUps++;
    }

    /**
     * Only used by a tagged method, which counts as used.
     */
    private function setHelper(): void
    {
        $this->inHelper = new Thing();
    }

    /**
     * Calls the method that sets the property, with a spread argument.
     */
    private function chain(): void
    {
        $this->setInChain(...[new Thing()]);
    }

    /**
     * Reached from the tagged method through another method.
     */
    private function setInChain(Thing ...$things): void
    {
        $this->inChain = $things[0] ?? new Thing();
    }

    /**
     * Only taken as a first-class callable, so it isn't called by the tagged method.
     */
    private function setInCallable(): void
    {
        $this->inCallable = new Thing();
    }

    /**
     * Only called by a test.
     */
    private function setInTest(): void
    {
        $this->inTestHelper = new Thing();
    }
}

// Corpus: PHPUnit 11 and earlier.

/**
 * Destructurings and element writes count. A write in a closure or an arrow function doesn't.
 */
final class AnnotatedWritesTest extends TestCase
{
    private Thing $first;

    private Thing $second;

    private Thing $listed;

    /** @var array<int, int> */
    private array $elements;

    private Thing $afterArgument;

    // @mago-expect analysis:uninitialized-property
    private Thing $inArrow;

    // @mago-expect analysis:uninitialized-property
    private int $asKey;

    // @mago-expect analysis:uninitialized-property
    private readonly Thing $inClosure;

    public function testThing(): void
    {
        $this->assertSame([$this->first, $this->second], [$this->first, $this->second]);
        $this->assertSame([$this->listed, $this->elements], [$this->listed, $this->elements]);
        $this->assertSame([$this->afterArgument, $this->inArrow], [$this->afterArgument, $this->inArrow]);
        $this->assertSame([$this->asKey, $this->inClosure], [$this->asKey, $this->inClosure]);
    }

    /**
     * @before
     */
    protected function prepare(): void
    {
        [$this->first, $this->second] = [new Thing(), new Thing()];
        list($this->listed) = [new Thing()];
        $this->elements[0] = 1;
        $this->assertSame('x', self::named(function: 'x'));
        $this->afterArgument = new Thing();
        $make = fn(#[\SensitiveParameter] string $secret): Thing => $this->inArrow = new Thing();
        $make('secret');
        $keys = [];
        $keys[$this->asKey] = 1;
        $this->assertSame([1], array_values($keys));
        $set = function (): void {
            // @mago-expect analysis:possibly-invalid-property-write
            $this->inClosure = new Thing();
        };
        $set();
    }

    public static function named(string $function): string
    {
        return $function;
    }
}

// Corpus: PHPUnit 11 and earlier.

/**
 * A tag outside a test class doesn't make a method used.
 */
final class TaggedHelper
{
    /**
     * @before
     */
    // @mago-expect analysis:unused-method
    private function prepare(): void {}
}

// Corpus: PHPUnit 12 and later.

/**
 * PHPUnit 12 and later ignore the lifecycle tags.
 */
final class IgnoredTagsTest extends TestCase
{
    // @mago-expect analysis:uninitialized-property
    private Thing $thing;

    public function testThing(): void
    {
        $this->assertSame($this->thing, $this->thing);
    }

    /**
     * @before
     */
    // @mago-expect analysis:unused-method
    protected function prepare(): void
    {
        $this->thing = new Thing();
    }
}
