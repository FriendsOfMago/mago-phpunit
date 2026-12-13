<?php

/**
 * @file
 * Assertions whose effect depends on the value of an argument.
 */

declare(strict_types=1);

namespace Corpus;

use PHPUnit\Framework\Assert;
use PHPUnit\Framework\TestCase;

use function PHPUnit\Framework\assertArrayHasKey;
use function PHPUnit\Framework\assertNotEmpty;

final class KeyAndCountAssertionsTest extends TestCase
{
    private const LIST = ['a', 'b'];

    /**
     * @var list<string>
     */
    private const NAMES = ['a'];

    private const GROUPS = ['x' => ['a']];

    /**
     * @return array{primary?: array{canUpload?: bool}, 3?: string}
     */
    private function build(): array
    {
        return ['primary' => ['canUpload' => true]];
    }

    /**
     * The key is present after `assertArrayHasKey()` (mago#2383).
     */
    public function testArrayHasKey(): bool
    {
        $result = $this->build();
        $this->assertArrayHasKey('primary', $result);
        $primary = $result['primary'];
        self::assertArrayHasKey('canUpload', $primary);

        return $primary['canUpload'];
    }

    /**
     * An integer key, through `Assert::` and the function.
     */
    public function testIntegerKey(): string
    {
        $result = $this->build();
        Assert::assertArrayHasKey(3, $result);
        $copy = $this->build();
        assertArrayHasKey(3, $copy);

        return $result[3] . $copy[3];
    }

    /**
     * A key that's only known at runtime doesn't narrow the type.
     */
    public function testDynamicKey(string $key): bool
    {
        $result = $this->build();
        $this->assertArrayHasKey($key, $result);
        // @mago-expect analysis:possibly-undefined-string-array-index
        $primary = $result['primary'];

        return $primary['canUpload'] ?? false;
    }

    /**
     * The key is gone after `assertArrayNotHasKey()`.
     */
    public function testArrayNotHasKey(): void
    {
        $result = $this->build();
        $this->assertArrayNotHasKey('primary', $result);
        // @mago-expect analysis:undefined-string-array-index
        echo $result['primary'];
    }

    /**
     * The property is there after `assertObjectHasProperty()`.
     */
    public function testObjectHasProperty(object $object): mixed
    {
        $this->assertObjectHasProperty('label', $object);

        return $object->label;
    }

    /**
     * A value of a class type isn't narrowed, so it keeps its class. Mago
     * treats a class type combined with a property type as impossible.
     */
    public function testObjectHasPropertyOnClass(Thing $thing, \stdClass $bag): void
    {
        $this->assertObjectHasProperty('label', $thing);
        $this->assertObjectHasProperty('label', $bag);
        $thing->onlyOnThing();
    }

    /**
     * A list has that many items after `assertCount()`.
     *
     * @param list<string> $items
     */
    public function testCount(array $items): void
    {
        $this->assertCount(2, $items);
        $this->takesNonEmpty($items);
    }

    /**
     * Without the assertion, the list may be empty.
     *
     * @param list<string> $items
     */
    public function testWithoutCount(array $items): void
    {
        // @mago-expect analysis:possibly-invalid-argument
        $this->takesNonEmpty($items);
    }

    /**
     * After `assertCount(0, ...)`, a list is empty and doesn't fit `non-empty-list`.
     *
     * @param list<string> $items
     * @return non-empty-list<string>
     */
    public function testCountZeroOnList(array $items): array
    {
        $this->assertCount(0, $items);

        // @mago-expect analysis:invalid-return-statement
        return $items;
    }

    /**
     * After `assertCount(0, ...)`, an associative array doesn't fit `non-empty-array`.
     *
     * @param array<string, int> $values
     * @return non-empty-array<string, int>
     */
    public function testCountZeroOnArray(array $values): array
    {
        $this->assertCount(0, $values);

        // @mago-expect analysis:invalid-return-statement
        return $values;
    }

    /**
     * `assertCount(0, ...)` keeps a `Countable` object alive.
     */
    public function testCountZeroOnCountable(\Countable $countable): int
    {
        $this->assertCount(0, $countable);

        return $countable->count();
    }

    /**
     * A `mixed` value keeps its type, so a later array access gets Mago's report for `mixed`.
     */
    public function testCountOnMixed(mixed $value): void
    {
        // @mago-expect analysis:mixed-argument
        $this->assertCount(0, $value);
        // @mago-expect analysis:mixed-argument
        $this->assertCount(1, $value);
        // @mago-expect analysis:mixed-array-access
        $value[0];
    }

    /**
     * After `assertCount(0, ...)`, a `mixed` value can still be an iterator that isn't `Countable`.
     *
     * `NoItems` is a final `EmptyIterator`. PHPUnit counts it.
     */
    public function testCountZeroOnMixed(mixed $value): void
    {
        // @mago-expect analysis:mixed-argument
        $this->assertCount(0, $value);
        if ($value instanceof NoItems) {
            $value->current();
        }
    }

    /**
     * Each part accepted by PHPUnit is kept, and the `null` part is dropped.
     *
     * @param list<string>|\Countable|null $items
     * @return list<string>|\Countable
     */
    public function testCountZeroKeepsEachPart(array|\Countable|null $items): array|\Countable
    {
        // @mago-expect analysis:possibly-null-argument
        $this->assertCount(0, $items);
        if ($items instanceof \Countable) {
            return $items;
        }

        $this->takesEmpty($items);

        return $items;
    }

    /**
     * A `false` part is dropped, as for the result of `file()`.
     *
     * @param list<string>|false $lines
     */
    public function testCountOnFalse(array|false $lines): string
    {
        // @mago-expect analysis:possibly-false-argument
        $this->assertCount(1, $lines);

        return $lines[0];
    }

    /**
     * A scalar part is dropped too.
     *
     * @param list<string>|int $items
     * @return list<string>
     */
    public function testNotCountOnScalar(array|int $items): array
    {
        // @mago-expect analysis:possibly-invalid-argument
        $this->assertNotCount(0, $items);

        return $items;
    }

    /**
     * After `assertCount(0, ...)`, a nullable list isn't null, since PHPUnit throws a TypeError for null.
     *
     * @param ?list<string> $items
     * @return list<string>
     */
    public function testCountZeroOnNullable(?array $items): array
    {
        // @mago-expect analysis:possibly-null-argument
        $this->assertCount(0, $items);

        return $items;
    }

    /**
     * After `assertNotCount()`, a nullable list isn't null either.
     *
     * @param ?list<string> $items
     * @return list<string>
     */
    public function testNotCountOnNullable(?array $items): array
    {
        // @mago-expect analysis:possibly-null-argument
        $this->assertNotCount(1, $items);

        return $items;
    }

    /**
     * After `assertNotCount()`, the list may still be empty.
     *
     * @param list<string> $items
     */
    public function testNotCount(array $items): void
    {
        $this->assertNotCount(2, $items);
        // @mago-expect analysis:possibly-invalid-argument
        $this->takesNonEmpty($items);
    }

    /**
     * A class constant read by its class name keeps its type after it's narrowed.
     */
    public function testClassConstant(): void
    {
        $this->assertCount(2, self::LIST);
        $this->assertArrayHasKey(1, KeyAndCountAssertionsTest::LIST);
        $this->assertArrayNotHasKey(2, \Corpus\KeyAndCountAssertionsTest::LIST);
        $this->assertNotCount(4, self::LIST);
        $this->takesNonEmpty(self::LIST);
        $this->takesNonEmpty(KeyAndCountAssertionsTest::LIST);
        $this->takesNonEmpty(\Corpus\KeyAndCountAssertionsTest::LIST);
        $this->assertCount(1, self::NAMES);
        $this->takesNonEmpty(self::NAMES);
    }

    /**
     * A class constant with its class read from a value isn't narrowed, so it
     * keeps its type. Mago turns such a constant into `mixed` after it's
     * narrowed by a provider, and an element of it too.
     */
    public function testClassConstantThroughObject(): void
    {
        $that = $this;
        $this->assertArrayNotHasKey(2, $this::LIST);
        $this->assertNotCount(3, $that::LIST);
        $this->assertNotCount(4, $this::LIST);
        $this->takesNonEmpty($this::LIST);
        $this->takesNonEmpty($that::LIST);
        $this->assertNotCount(0, $this::GROUPS['x']);
        $this->takesNonEmpty($this::GROUPS['x']);
    }

    /**
     * A dynamic class constant isn't narrowed, so it keeps its type. Mago
     * turns it into `mixed` after it's narrowed by a provider.
     */
    public function testDynamicClassConstant(): void
    {
        $name = 'NAMES';
        $this->assertNotCount(0, self::{$name});
        // @mago-expect analysis:possibly-invalid-argument
        $this->takesNonEmpty(self::{$name});
    }

    /**
     * The variable of an assignment from a class constant is narrowed.
     */
    public function testAssignedClassConstant(): void
    {
        $this->assertNotCount(0, $items = self::LIST);
        $this->takesNonEmpty($items);
    }

    /**
     * An `iterable` isn't narrowed by a key assertion. Mago turns it into `never`.
     *
     * @param iterable<string, int> $values
     */
    public function testIterableKey(iterable $values): int
    {
        // @mago-expect analysis:possibly-invalid-argument
        $this->assertArrayHasKey('a', $values);
        // @mago-expect analysis:possibly-invalid-argument
        $this->assertArrayNotHasKey('b', $values);
        $sum = 0;
        foreach ($values as $value) {
            $sum += $value;
        }

        return $sum;
    }

    /**
     * A template bounded by `iterable` isn't narrowed by a key assertion either.
     *
     * @template T of iterable<string, int>
     * @param T $values
     */
    public function testIterableTemplateKey(iterable $values): int
    {
        // @mago-expect analysis:possibly-invalid-argument
        $this->assertArrayHasKey('a', $values);
        $sum = 0;
        foreach ($values as $value) {
            $sum += $value;
        }

        return $sum;
    }

    /**
     * An `iterable` with a scalar isn't narrowed by a key assertion either.
     *
     * @param iterable<string, int>|false $values
     */
    public function testIterableOrFalseKey(iterable|false $values): int
    {
        // @mago-expect analysis:possibly-false-argument
        // @mago-expect analysis:possibly-invalid-argument
        $this->assertArrayHasKey('a', $values);

        return $values === false ? 0 : 1;
    }

    /**
     * An `object` isn't narrowed by a key assertion. It may be an `ArrayAccess`.
     */
    public function testObjectKey(object $value): bool
    {
        // @mago-expect analysis:less-specific-argument
        $this->assertArrayHasKey('a', $value);

        return $value instanceof \ArrayAccess;
    }

    /**
     * @param non-empty-list<string> $items
     */
    private function takesNonEmpty(array $items): void {}

    /**
     * @param list<never> $items
     */
    private function takesEmpty(array $items): void {}

    /**
     * The emptiness assertions work as functions too.
     */
    public function testEmptinessFunction(?Thing $thing): void
    {
        assertNotEmpty($thing);
        $thing->onlyOnThing();
    }
}

/**
 * A `static::` constant isn't narrowed. In a class that isn't final, Mago
 * narrows it from the value in the class that holds the code, and the
 * values of subclasses are lost.
 */
abstract class StaticConstantTestCase extends TestCase
{
    protected const NAMES = [];

    public function testStaticConstant(): void
    {
        $this->assertNotCount(0, static::NAMES);
        // @mago-expect analysis:possibly-invalid-argument
        $this->takesNonEmpty(static::NAMES);
    }

    /**
     * @param non-empty-list<string> $items
     */
    private function takesNonEmpty(array $items): void {}
}

final class StaticConstantOverrideTest extends StaticConstantTestCase
{
    protected const NAMES = ['a'];
}
