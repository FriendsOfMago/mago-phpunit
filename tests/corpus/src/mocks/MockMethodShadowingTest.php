<?php

/**
 * @file
 * Inherited methods shadowed by `@method` tags.
 */

declare(strict_types=1);

namespace Corpus;

use PHPUnit\Framework\TestCase;

class ShadowedBase
{
    public function findAll(): object
    {
        return new Thing();
    }

    final public function sealed(): object
    {
        return new Thing();
    }

    protected function inner(): object
    {
        return new Thing();
    }

    // @mago-expect analysis:unused-method
    private function hidden(): object
    {
        return new Thing();
    }
}

/**
 * @method SpecialThing findAll()
 * @method SpecialThing sealed()
 * @method SpecialThing inner()
 * @method SpecialThing hidden()
 * @method SpecialThing onlyTagged()
 */
class ShadowedChild extends ShadowedBase
{
    /**
     * @param list<mixed> $arguments
     */
    public function __call(string $name, array $arguments): mixed
    {
        return null;
    }
}

class ShadowedMidFinal extends ShadowedBase
{
    final public function findAll(): object
    {
        return new SpecialThing();
    }
}

/**
 * @method SpecialThing findAll()
 */
class ShadowedGrandChild extends ShadowedMidFinal {}

interface ShadowedBaseInterface
{
    public function label(): string;
}

/**
 * @method non-empty-string label()
 * @method string onlyTagged()
 */
interface ShadowedSubInterface extends ShadowedBaseInterface {}

/**
 * @method string greet()
 */
class ShadowedTraitUser
{
    use Greets;
}

/**
 * @method string sealed()
 * @method string hidden()
 * @method string secret()
 * @method string open()
 */
class ShadowedOwn
{
    final public function sealed(): string
    {
        return 'a';
    }

    protected function hidden(): string
    {
        return 'a';
    }

    private function secret(): string
    {
        return 'a';
    }

    public function open(): string
    {
        return $this->secret();
    }
}

class ShadowedOwnChild extends ShadowedOwn {}

/**
 * @method string abs()
 */
abstract class ShadowedAbstract
{
    abstract protected function abs(): string;
}

/**
 * @method string afterBrace()
 */
class ShadowedAfterBrace
{
    public string $text = 'a';

    public function brace(): string
    {
        return "{$this->text}{";
    }

    final public function afterBrace(): string
    {
        return 'a';
    }
}

trait ShyMethods
{
    protected function shy(): string
    {
        return 'a';
    }

    protected function renamed(): string
    {
        return 'a';
    }

    public function loud(): string
    {
        return 'a';
    }
}

class ShyMethodsUser
{
    use ShyMethods {
        shy as public;
        renamed as public alias;
        loud as protected;
    }
}

/**
 * @method string alias()
 */
class ShyMethodsTagged
{
    use ShyMethods {
        renamed as public alias;
    }
}

class ShyMethodsChild extends ShyMethodsUser {}

final class MockMethodShadowingTest extends TestCase
{
    /**
     * PHPUnit doubles a real inherited method that has an `@method` tag on a subclass.
     */
    public function testShadowedMethods(): void
    {
        $child = $this->createMock(ShadowedChild::class);
        $child->method('findAll')->willReturn(new Thing());
        // @mago-expect analysis:phpunit/mock-invalid-return
        $child->method('findAll')->willReturn('x');
        // @mago-expect analysis:phpunit/mock-undefined-method
        $child->method('sealed');
        // @mago-expect analysis:phpunit/mock-undefined-method
        $child->method('inner');
        // @mago-expect analysis:phpunit/mock-undefined-method
        $child->method('hidden');
        // @mago-expect analysis:phpunit/mock-undefined-method
        $child->method('onlyTagged');
        // @mago-expect analysis:phpunit/mock-undefined-method
        $child->method('dynamicOnly');

        // A `final` override in an intermediate parent still blocks mocking.
        $grandChild = $this->createMock(ShadowedGrandChild::class);
        // @mago-expect analysis:phpunit/mock-undefined-method
        $grandChild->method('findAll');

        $iface = $this->createMock(ShadowedSubInterface::class);
        $iface->method('label')->willReturn('ok');
        // @mago-expect analysis:phpunit/mock-invalid-return
        $iface->method('label')->willReturn(123);
        // @mago-expect analysis:phpunit/mock-undefined-method
        $iface->method('onlyTagged');

        $traitUser = $this->createMock(ShadowedTraitUser::class);
        $traitUser->method('greet');
    }

    /**
     * A method declared next to an `@method` tag of the same name on its own class keeps its modifiers.
     */
    public function testTaggedOwnMethods(): void
    {
        $own = $this->createMock(ShadowedOwn::class);
        $own->method('open');
        // @mago-expect analysis:phpunit/mock-undefined-method
        $own->method('sealed');
        // @mago-expect analysis:phpunit/mock-undefined-method
        $own->method('hidden');
        // @mago-expect analysis:phpunit/mock-undefined-method
        $own->method('secret');

        $child = $this->createMock(ShadowedOwnChild::class);
        $child->method('open');
        // @mago-expect analysis:phpunit/mock-undefined-method
        $child->method('sealed');
        // @mago-expect analysis:phpunit/mock-undefined-method
        $child->method('hidden');

        // PHPUnit doubles an abstract protected method.
        $abstract = $this->createMock(ShadowedAbstract::class);
        $abstract->method('abs');

        // A `{` in a string before the method doesn't hide its `final`.
        $brace = $this->createMock(ShadowedAfterBrace::class);
        // @mago-expect analysis:phpunit/mock-undefined-method
        $brace->method('afterBrace');
    }

    /**
     * A trait method made public in a `use` block, or given a public alias there, can be replaced.
     */
    public function testTraitMethodsMadePublic(): void
    {
        $user = $this->createMock(ShyMethodsUser::class);
        $user->method('shy');
        $user->method('alias');
        // @mago-expect analysis:phpunit/mock-undefined-method
        $user->method('renamed');
        // A method made protected in the `use` block isn't reported. PHPUnit throws.
        $user->method('loud');

        $tagged = $this->createMock(ShyMethodsTagged::class);
        $tagged->method('alias');

        $child = $this->createMock(ShyMethodsChild::class);
        $child->method('shy');
        $child->method('alias');
    }
}
