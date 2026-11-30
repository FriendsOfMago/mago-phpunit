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
     * The ways of writing a class constant.
     *
     * @return iterable<string, array{string}>
     */
    public static function provideConstants(): iterable
    {
        yield 'self' => ['self::LIST'];
        yield 'static' => ['static::LIST'];
        yield 'parent' => ['parent::LIST'];
        yield 'qualified' => ['\Foo\Bar::LIST'];
        yield 'variable' => ['$class::LIST'];
        yield 'property' => ['$this->holder::LIST'];
        yield 'nested property' => ['$this->holder->inner::LIST'];
        yield 'static property' => ['Foo::$holder::LIST'];
        yield 'enum case' => ['Suit::Hearts::NAMES'];
        yield 'keyword name' => ['Foo::list'];
        yield 'class' => ['Foo::class'];
        yield 'dynamic' => ['Foo::{$name}'];
        yield 'dynamic with braces inside' => ['Foo::{$names[\'a\']}'];
        yield 'whitespace' => ["Foo\n    :: LIST"];
        yield 'comments' => ['/* a */ Foo::/* b */LIST // c'];
        yield 'parentheses' => ['((Foo::LIST))'];
    }

    /**
     * Each way of writing a class constant is found.
     */
    #[DataProvider('provideConstants')]
    public function testFindsAClassConstant(string $expression): void
    {
        self::assertTrue(ClassConstants::endsWithOne($expression));
    }

    /**
     * The expressions that don't end in a class constant.
     *
     * @return iterable<string, array{string}>
     */
    public static function provideOthers(): iterable
    {
        yield 'variable' => ['$list'];
        yield 'global constant' => ['\LIST'];
        yield 'static property' => ['Foo::$list'];
        yield 'element of a constant' => ["Foo::LIST['a']"];
        yield 'static call' => ['Foo::make()'];
        yield 'property of a constant' => ['Foo::CASE->value'];
        yield 'dynamic property' => ['$this->{$name}'];
        yield 'assignment' => ['$x = Foo::LIST'];
        yield 'coalescing assignment' => ['$x ??= Foo::LIST'];
        yield 'assignment in parentheses' => ['($y = $x ?? Foo::LIST)'];
        yield 'empty' => [''];
        yield 'only the operator' => ['::'];
    }

    /**
     * An expression that doesn't end in a class constant isn't found.
     */
    #[DataProvider('provideOthers')]
    public function testFindsNothingElse(string $expression): void
    {
        self::assertFalse(ClassConstants::endsWithOne($expression));
    }
}
