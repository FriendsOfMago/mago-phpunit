<?php

declare(strict_types=1);

namespace MagoPHPUnit\Tests;

use MagoPHPUnit\Internal\Text\PhpTokens;
use MagoPHPUnit\Internal\Text\VariableWrites;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

use function str_repeat;
use function strlen;

#[CoversClass(VariableWrites::class)]
final class VariableWritesTest extends TestCase
{
    /**
     * Code that writes `$v`, or declares another `$v`.
     *
     * @return iterable<string, array{string}>
     */
    public static function writes(): iterable
    {
        yield 'assignment' => ['$v = 1;'];
        yield 'assignment after a comment' => ['$v /* a */ = 1;'];
        yield 'null coalescing assignment' => ['$v ??= 1;'];
        yield 'array' => ['[$a, $v] = f();'];
        yield 'keyed array' => ["['a' => \$v] = f();"];
        yield 'nested array' => ['[$a, [$b, [$v]], $c] = f();'];
        yield 'list' => ['list($a, $v) = f();'];
        yield 'nested list' => ['list($a, list($v)) = f();'];
        yield 'array after a block' => ['if ($a) {} [$v] = f();'];
        yield 'array with a dynamic property' => ["[\$o->{'p'}, \$v] = f();"];
        yield 'array with a closure in a key' => ['[(function () { return 0; })() => $v] = f();'];
        yield 'reference' => ['$a = &$v;'];
        yield 'reference in a use clause' => ['function () use (&$v) {};'];
        yield 'foreach value' => ['foreach (f() as $v) {}'];
        yield 'foreach key' => ['foreach (f() as $v => $a) {}'];
        yield 'foreach array' => ['foreach (f() as $k => [$a, $v]) {}'];
        yield 'catch' => ['try {} catch (A|B $v) {}'];
        yield 'closure parameter' => ['function ($a, $v) {};'];
        yield 'arrow function parameter' => ['fn (A|B $v) => 1;'];
        yield 'parameter of a closure returning a reference' => ['function &($v) {};'];
        yield 'parameter after an attribute' => ['fn (#[A()] $a, $v) => 1;'];
        yield 'parameter after an intersection' => ['function ((A&B)|null $a, $v) {};'];
        yield 'parameter after an array default' => ['function ($a = array(), $v = null) {};'];
        yield 'method of an anonymous class' => ['new class { function m($v) {} };'];
        yield 'method named with a keyword' => ['new class { function list($v) {} };'];
        yield 'method named foreach' => ['new class { function &foreach($v) {} };'];
        yield 'foreach over a call with a bracket in a string' => ['foreach (f("a IN ($a)") as $v) {}'];
        yield 'array with a bracket in a string' => ['[$a["($a) b"], $v] = f();'];
        yield 'after a large array' => ['$a = [' . str_repeat("['k', [0, 'x'], \$v],\n", times: 2000) . ']; $v = 1;'];
    }

    /**
     * Code that only reads `$v`, or doesn't use it.
     *
     * @return iterable<string, array{string}>
     */
    public static function reads(): iterable
    {
        yield 'no code' => [''];
        yield 'argument' => ['f($v); f($v, $a = 1);'];
        yield 'named argument' => ['f(a: $v);'];
        yield 'comparison' => ['$v == 1; $v === 1; [$v] === $a;'];
        yield 'method call' => ['$v->m()->n = 1;'];
        yield 'value of an array' => ["\$a = [\$v, [\$v]]; \$a['x'] = ['v' => \$v];"];
        yield 'array element' => ['$a[f($v)] = 1; $a[1][$v->id()] = 1; $this->a[$v->id()] = true;'];
        yield 'foreach over it' => ['foreach ($v as $a) { f($v); }'];
        yield 'after a foreach and a catch' => ['foreach ($a as $b) {} try {} catch (A $c) {} f($v);'];
        yield 'use clause' => ['function () use ($v) { f($v); };'];
        yield 'body of a closure' => ['fn ($a) => f($v); function ($a) { f($v); };'];
        yield 'variables named as keywords' => ['$fn($v); $function($v); $as > 1 ? $v : 1; $a->fn($v); f(as: $v);'];
        yield 'other variables' => ['$V = 1; $vv = 1; A::$v = 1; $this->v = 1;'];
        yield 'boolean and' => ['$a && $v;'];
        yield 'operators in a string' => ['$a = "$v=$a"; $a = "&$v";'];
        yield 'comment and strings' => ['/* $v = 1 */ $a = \'$v = 1\'; $b = "{$v} = 1 $a[0]";'];
    }

    /**
     * Each kind of write is found.
     */
    #[DataProvider('writes')]
    public function testWrites(string $code): void
    {
        self::assertTrue(self::isWritten($code));
    }

    /**
     * A read isn't taken for a write.
     */
    #[DataProvider('reads')]
    public function testReads(string $code): void
    {
        self::assertFalse(self::isWritten($code));
    }

    /**
     * A write outside the offsets isn't found.
     */
    public function testOffsets(): void
    {
        $code = '<?php $v = 1; f($v); $v = 1;';

        self::assertFalse(VariableWrites::has(PhpTokens::of($code), start: 13, end: 20, name: '$v'));
        self::assertTrue(VariableWrites::has(PhpTokens::of($code), start: 13, end: strlen($code), name: '$v'));
    }

    /**
     * Whether the code writes `$v`.
     */
    private static function isWritten(string $code): bool
    {
        $contents = "<?php {$code}";

        return VariableWrites::has(PhpTokens::of($contents), start: 6, end: strlen($contents), name: '$v');
    }
}
