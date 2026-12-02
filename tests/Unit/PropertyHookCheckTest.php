<?php

declare(strict_types=1);

namespace MagoPHPUnit\Tests;

use MagoPHPUnit\Analyzer\Mock\PropertyHookCheck;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(PropertyHookCheck::class)]
final class PropertyHookCheckTest extends TestCase
{
    /**
     * Splits PHPUnit's `$property::get` and `$property::set` hook names.
     */
    public function testParse(): void
    {
        self::assertSame(['$name', 'get'], PropertyHookCheck::parse('$name::get'));
        self::assertSame(['$name', 'set'], PropertyHookCheck::parse('$name::set'));
        self::assertSame(['$NAME', 'get'], PropertyHookCheck::parse('$NAME::GET'));
        self::assertNull(PropertyHookCheck::parse('name::get'));
        self::assertNull(PropertyHookCheck::parse('$name::other'));
        self::assertNull(PropertyHookCheck::parse("\$name::get\n"));
        self::assertNull(PropertyHookCheck::parse('findAll'));
    }
}
