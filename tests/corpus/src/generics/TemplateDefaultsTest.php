<?php

declare(strict_types=1);

namespace Corpus;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Depends;
use PHPUnit\Framework\TestCase;
use Prophecy\Argument;
use Prophecy\PhpUnit\ProphecyTrait;

/**
 * A class with a template default that is narrower than its bound.
 *
 * @template T of Thing|null = null
 */
class Crate
{
    /**
     * @param T $content
     */
    public function __construct(
        public ?Thing $content,
    ) {}
}

/**
 * A subclass with another type argument than the default.
 *
 * @extends Crate<Thing>
 */
class ThingCrate extends Crate
{
    public function __construct()
    {
        parent::__construct(new Thing());
    }
}

/**
 * A class with a default for its second template.
 *
 * @template K of array-key
 * @template V of Thing|null = null
 */
class CratePair
{
    /**
     * @param K $key
     * @param V $value
     */
    public function __construct(
        public int|string $key,
        public ?Thing $value,
    ) {}
}

/**
 * Declares the class without type arguments, as native types do.
 */
interface CrateStore
{
    /**
     * @return CratePair<int>
     */
    public function pair(): CratePair;

    /**
     * @return \Closure(): Crate
     */
    public function loader(): \Closure;

    public function load(): Crate;

    public function find(): ?Crate;

    public function save(Crate $crate): bool;

    /**
     * @param Crate<Thing> $crate
     */
    public function saveThing(Crate $crate): bool;
}

/**
 * Uses a `Crate<Thing>` where a `Crate` without type arguments is declared. PHP accepts each of them.
 */
final class TemplateDefaultsTest extends TestCase
{
    use ProphecyTrait;

    /**
     * A double can return a value with other type arguments than the defaults.
     *
     * @param Crate<Thing> $crate
     *   A crate.
     */
    public function testMockReturn(Crate $crate): void
    {
        $store = $this->createStub(CrateStore::class);
        $store->method('load')->willReturn($crate);
        $store->method('load')->willReturn(new ThingCrate());
        $store->method('find')->willReturn(new ThingCrate());
        $store->method('load')->willReturnOnConsecutiveCalls($crate, new ThingCrate());
        // @mago-expect analysis:phpunit/mock-invalid-return
        $store->method('load')->willReturn(new Thing());
    }

    /**
     * So can a prophecy.
     *
     * @param Crate<Thing> $crate
     *   A crate.
     */
    public function testProphecyReturn(Crate $crate): void
    {
        $store = $this->prophesize(CrateStore::class);
        $store->load()->willReturn($crate);
        $store->load()->willReturn(new ThingCrate());
        $store->find()->willReturn(new ThingCrate());
        // @mago-expect analysis:phpunit/prophecy-invalid-return
        $store->load()->willReturn(new Thing());
    }

    /**
     * A type argument left out of a docblock type is accepted too, also in the return type of a closure.
     *
     * @param CratePair<int, Thing> $pair
     *   A pair.
     * @param CratePair<string, Thing> $wrong
     *   A pair with another key type.
     */
    public function testPartialArguments(CratePair $pair, CratePair $wrong): void
    {
        $store = $this->prophesize(CrateStore::class);
        $store->pair()->willReturn($pair);
        // @mago-expect analysis:phpunit/prophecy-invalid-return
        $store->pair()->willReturn($wrong);
        $store->loader()->willReturn(static fn(): ThingCrate => new ThingCrate());
        // @mago-expect analysis:phpunit/prophecy-invalid-return
        $store->loader()->willReturn(static fn(): Thing => new Thing());
    }

    /**
     * A token for the class or a subclass can match.
     *
     * @param Crate<Thing> $crate
     *   A crate.
     */
    public function testTokens(Crate $crate): void
    {
        $store = $this->prophesize(CrateStore::class);
        $store->save(Argument::type(ThingCrate::class))->willReturn(true);
        $store->saveThing(Argument::type(Crate::class))->willReturn(true);
        $store->save(Argument::exact($crate))->willReturn(true);
        $store->save(Argument::is($crate))->willReturn(true);
        $store->save(Argument::that(static fn(ThingCrate $given): bool => $given === $crate))->willReturn(true);
        // @mago-expect analysis:phpunit/prophecy-token-mismatch
        $store->save(Argument::type(Thing::class))->willReturn(true);
    }

    /**
     * An assertion on the class always passes. Mago compares the value with `Crate<null>` and says it never does.
     *
     * @param Crate<Thing> $crate
     *   A crate.
     */
    public function testInstance(Crate $crate): void
    {
        // @mago-expect analysis:phpunit/redundant-assertion
        // @mago-expect analysis:docblock-type-contradiction
        $this->assertInstanceOf(Crate::class, $crate);
    }

    /**
     * Provides crates with other type arguments than the defaults.
     *
     * @return iterable<string, array{Crate<Thing>}>
     */
    public static function crates(): iterable
    {
        yield 'crate' => [new Crate(new Thing())];
        yield 'subclass' => [new ThingCrate()];
    }

    /**
     * Provides an object of another class.
     *
     * @return iterable<string, array{Thing}>
     */
    public static function things(): iterable
    {
        // @mago-expect analysis:phpunit/data-provider-mismatch
        yield 'thing' => [new Thing()];
    }

    /**
     * A data set can have a crate with other type arguments.
     */
    #[DataProvider('crates')]
    public function testProvided(Crate $crate): void
    {
        $this->assertNotSame($this, $crate);
    }

    /**
     * An object of another class is reported.
     */
    #[DataProvider('things')]
    public function testProvidedThing(Crate $crate): void
    {
        $this->assertNotSame($this, $crate);
    }

    /**
     * Returns a subclass to a dependent test.
     */
    public function testGives(): ThingCrate
    {
        $crate = new ThingCrate();
        $this->assertNotSame($this, $crate);

        return $crate;
    }

    /**
     * A result can have other type arguments too.
     */
    #[Depends('testGives')]
    public function testTakes(Crate $crate): void
    {
        $this->assertNotSame($this, $crate);
    }
}
