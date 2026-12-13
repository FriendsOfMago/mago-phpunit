<?php

declare(strict_types=1);

namespace MagoPHPUnit\Tests;

use MagoPHPUnit\Analyzer\Assertion\ClassConstants;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(ClassConstants::class)]
final class ClassConstantsTest extends TestCase
{
    /**
     * The class constants narrowed wrongly by Mago.
     *
     * @return iterable<string, array{string}>
     */
    public static function provideNarrowedWrongly(): iterable
    {
        yield 'variable' => ['$class::LIST'];
        yield 'static' => ['static::LIST'];
        yield 'static in capitals' => ['STATIC::LIST'];
        yield 'dynamic constant of a name' => ['Foo::{$name}'];
        yield 'dynamic constant of self' => ['self::{\'LIST\'}'];
        yield 'this' => ['$this::LIST'];
        yield 'property' => ['$this->holder::LIST'];
        yield 'nullsafe property' => ['$this?->holder::LIST'];
        yield 'nested property' => ['$this->holder->inner::LIST'];
        yield 'static property' => ['Foo::$holder::LIST'];
        yield 'enum case' => ['Suit::Hearts::NAMES'];
        yield 'call' => ['make()::LIST'];
        yield 'instantiation' => ['(new Foo())::LIST'];
        yield 'class from an element' => ['$holders[0]::LIST'];
        yield 'keyword name' => ['$this::list'];
        yield 'class' => ['$this::class'];
        yield 'dynamic' => ['$this::{$name}'];
        yield 'dynamic with braces inside' => ['$this::{$names[\'a\']}'];
        yield 'whitespace' => ["\$this\n    :: LIST"];
        yield 'comments' => ['/* a */ $this::/* b */LIST // c'];
        yield 'parentheses' => ['(($this::LIST))'];
        yield 'element of the constant' => ['$this::LIST[\'a\']'];
        yield 'nested element' => ['$this::LIST[\'a\'][$key[0]]'];
        yield 'element in parentheses' => ['($this::LIST)[\'a\']'];
        yield 'element of a static constant' => ['static::MAP[\'x\']'];
        yield 'element of a dynamic constant' => ['self::{$name}[\'x\']'];
    }

    /**
     * Each class constant narrowed wrongly by Mago is found.
     */
    #[DataProvider('provideNarrowedWrongly')]
    public function testFindsAConstantNarrowedWrongly(string $expression): void
    {
        self::assertTrue(ClassConstants::isNarrowedWrongly($expression));
    }

    /**
     * The expressions that don't end in a class constant narrowed wrongly by Mago.
     *
     * @return iterable<string, array{string}>
     */
    public static function provideOthers(): iterable
    {
        yield 'self' => ['self::LIST'];
        yield 'parent' => ['parent::LIST'];
        yield 'name' => ['Foo::LIST'];
        yield 'qualified name' => ['\Foo\Bar::LIST'];
        yield 'relative name' => ['namespace\Foo::LIST'];
        yield 'name in parentheses' => ['((Foo::LIST))'];
        yield 'variable' => ['$list'];
        yield 'global constant' => ['\LIST'];
        yield 'static property' => ['$this::$list'];
        yield 'element of a constant of a name' => ['self::LIST[\'a\']'];
        yield 'constant as a key' => ['$list[$this::KEY]'];
        yield 'unbalanced element' => ['$this::LIST]'];
        yield 'static call' => ['$this::make()'];
        yield 'property of a constant' => ['$this::CASE->value'];
        yield 'dynamic property' => ['$this->{$name}'];
        yield 'assignment' => ['$x = $this::LIST'];
        yield 'coalescing assignment' => ['$x ??= $this::LIST'];
        yield 'assignment in parentheses' => ['($y = $x ?? $this::LIST)'];
        yield 'empty' => [''];
        yield 'only the operator' => ['::'];
    }

    /**
     * An expression that doesn't end in a class constant narrowed wrongly by Mago isn't found.
     */
    #[DataProvider('provideOthers')]
    public function testFindsNothingElse(string $expression): void
    {
        self::assertFalse(ClassConstants::isNarrowedWrongly($expression));
    }
}
