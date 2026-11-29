<?php

/**
 * @file
 * Dependencies on tests that PHPUnit can't find. PHPUnit fails a test whose
 * dependency doesn't exist, and skips one whose dependency never runs under
 * the name as written.
 */

declare(strict_types=1);

namespace Corpus;

use PHPUnit\Framework\Attributes\Depends;
use PHPUnit\Framework\Attributes\DependsExternal;
use PHPUnit\Framework\Attributes\DependsOnClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Tests from a trait count as tests of the class that uses it.
 */
trait MissingDependenciesTests
{
    public function testFromTrait(): void {}
}

abstract class MissingDependenciesBase extends TestCase
{
    public function testInBase(): void
    {
        $this->addToAssertionCount(1);
    }

    public function baseHelper(): void
    {
        $this->addToAssertionCount(1);
    }

    /**
     * A dependency on the same class is looked up in the subclass that runs the test.
     */
    #[Depends('testInSubclass')]
    public function testLate(): void
    {
        $this->addToAssertionCount(1);
    }

    /**
     * A subclass that overrides the test reads its own attributes.
     */
    #[Depends('testInNoClass')]
    public function testOverridden(): void
    {
        $this->addToAssertionCount(1);
    }

    /**
     * The dependency is checked in each subclass like a dependency of its own.
     */
    // @mago-expect analysis:phpunit/invalid-dependency
    #[Depends('helperInSubclass')]
    public function testLateHelper(): void
    {
        $this->addToAssertionCount(1);
    }

    /**
     * A test that no subclass has fails in each subclass.
     */
    // @mago-expect analysis:phpunit/invalid-dependency
    #[Depends('testInNoSubclass')]
    public function testLateMissing(): void
    {
        $this->addToAssertionCount(1);
    }
}

final class MissingDependenciesTest extends MissingDependenciesBase
{
    use MissingDependenciesTests;

    #[\Override]
    public function testOverridden(): void
    {
        $this->addToAssertionCount(1);
    }

    public function helperInSubclass(): void
    {
        $this->addToAssertionCount(1);
    }

    #[Test]
    public function checksWithoutPrefix(): void
    {
        $this->addToAssertionCount(1);
    }

    // @mago-expect analysis:phpunit/invalid-dependency
    #[Depends('baseHelper')]
    public function testInheritedHelper(): void
    {
        $this->addToAssertionCount(1);
    }

    // @mago-expect analysis:phpunit/invalid-dependency
    #[DependsOnClass('Corpus\missingDependenciesOther')]
    public function testOnClassInAnotherCase(): void
    {
        $this->addToAssertionCount(1);
    }

    // @mago-expect analysis:phpunit/invalid-dependency
    #[DependsOnClass('\Corpus\MissingDependenciesOther')]
    public function testOnClassWithBackslash(): void
    {
        $this->addToAssertionCount(1);
    }

    // @mago-expect analysis:phpunit/invalid-dependency
    #[DependsOnClass(\Countable::class)]
    public function testOnInterface(): void
    {
        $this->addToAssertionCount(1);
    }

    // @mago-expect analysis:phpunit/invalid-dependency
    #[DependsOnClass(self::class)]
    public function testOnOwnClass(): void
    {
        $this->addToAssertionCount(1);
    }

    /**
     * PHPUnit reads a method named `class` as a dependency on the whole class.
     */
    // @mago-expect analysis:phpunit/invalid-dependency
    #[Depends('class')]
    public function testOnOwnClassByName(): void
    {
        $this->addToAssertionCount(1);
    }

    public function testInSubclass(): void
    {
        $this->addToAssertionCount(1);
    }

    public function testFirst(): void
    {
        $this->addToAssertionCount(1);
    }

    // @mago-expect analysis:phpunit/invalid-dependency
    #[Depends('missing')]
    public function testMissingMethod(): void
    {
        $this->addToAssertionCount(1);
    }

    // @mago-expect analysis:phpunit/invalid-dependency
    #[Depends('testPrivate')]
    public function testPrivateTarget(): void
    {
        $this->addToAssertionCount(1);
    }

    // @mago-expect analysis:phpunit/invalid-dependency
    #[DependsExternal('Corpus\MissingDependencyTargets', 'testThere')]
    public function testMissingClass(): void
    {
        $this->addToAssertionCount(1);
    }

    // @mago-expect analysis:phpunit/invalid-dependency
    // @mago-expect analysis:possibly-invalid-argument
    #[DependsExternal('\\', 'testThere')]
    public function testOnlyBackslash(): void
    {
        $this->addToAssertionCount(1);
    }

    // @mago-expect analysis:phpunit/invalid-dependency
    #[DependsExternal(Thing::class, 'testThere')]
    public function testNotATestCase(): void
    {
        $this->addToAssertionCount(1);
    }

    // @mago-expect analysis:phpunit/invalid-dependency
    #[DependsExternal(MissingDependenciesBase::class, 'testInBase')]
    public function testAbstractClass(): void
    {
        $this->addToAssertionCount(1);
    }

    // @mago-expect analysis:phpunit/invalid-dependency
    #[DependsExternal('Corpus\missingDependenciesOther', 'testThere')]
    public function testClassInAnotherCase(): void
    {
        $this->addToAssertionCount(1);
    }

    // @mago-expect analysis:phpunit/invalid-dependency
    #[DependsOnClass('Corpus\MissingDependencyTargets')]
    public function testOnMissingClass(): void
    {
        $this->addToAssertionCount(1);
    }

    // @mago-expect analysis:phpunit/invalid-dependency
    #[DependsOnClass(MissingDependenciesBase::class)]
    public function testOnAbstractClass(): void
    {
        $this->addToAssertionCount(1);
    }

    // @mago-expect analysis:phpunit/invalid-dependency
    #[DependsOnClass(Thing::class)]
    public function testOnClassNotATestCase(): void
    {
        $this->addToAssertionCount(1);
    }

    /**
     * Dependencies that PHPUnit can find aren't reported, also one inherited from the parent.
     */
    #[Depends('testFirst')]
    #[Depends('testInBase')]
    #[Depends('testFromTrait')]
    #[Depends('checksWithoutPrefix')]
    #[DependsExternal(MissingDependenciesOther::class, 'testThere')]
    #[DependsOnClass(MissingDependenciesOther::class)]
    public function testFound(): void
    {
        $this->addToAssertionCount(1);
    }

    /**
     * A private test isn't run by PHPUnit.
     */
    // @mago-expect analysis:unused-method
    private function testPrivate(): void
    {
        $this->addToAssertionCount(1);
    }
}

final class MissingDependenciesOther extends TestCase
{
    public function testThere(): void
    {
        $this->addToAssertionCount(1);
    }
}

// Corpus: PHPUnit 11 and earlier.

final class MissingDependencyTagsTest extends TestCase
{
    public function testFirst(): void
    {
        $this->addToAssertionCount(1);
    }

    // @mago-expect analysis:phpunit/invalid-dependency
    /**
     * Parentheses are part of the name for PHPUnit.
     *
     * @depends testFirst()
     */
    public function testParentheses(): void
    {
        $this->addToAssertionCount(1);
    }

    // @mago-expect analysis:phpunit/invalid-dependency
    /**
     * A class dependency needs a class that exists.
     *
     * @depends Corpus\MissingDependencyTargets::class
     */
    public function testMissingClass(): void
    {
        $this->addToAssertionCount(1);
    }

    /**
     * A dependency with a clone option is found.
     *
     * @depends clone testFirst
     * @depends !clone testFirst
     * @depends shallowClone Corpus\MissingDependenciesOther::testThere
     */
    public function testClone(): void
    {
        $this->addToAssertionCount(1);
    }

    // @mago-expect analysis:phpunit/invalid-dependency
    /**
     * The rest of the line after the prefix is the name, so a second word makes another name.
     *
     * @depends testFirst testClone
     */
    public function testTwoWords(): void
    {
        $this->addToAssertionCount(1);
    }
}
