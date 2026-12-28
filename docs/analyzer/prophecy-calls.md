---
description: How the PHPUnit extension for Mago checks the arguments, tokens and return values of Prophecy calls.
---

# Prophecy calls

The calls set up on a prophecy are checked against the prophesized class: the arguments, the
argument tokens, the return values and the methods that can be set up.

```php
interface Mailer
{
    public function send(string $address): bool;
}

$mailer = $this->prophesize(Mailer::class);
$mailer->send(['a@example.com']);                   // invalid-argument
$mailer->send();                                    // too-few-arguments
$mailer->send('a@example.com')->willReturn([]);
// phpunit/prophecy-invalid-return: `willReturn()` gets `array`, but `App\Mailer::send()` returns `bool`.
```

## Arguments

The arguments are checked by Mago against the prophesized method's parameters. A parameter also
takes an argument token (any arguments after `Argument::cetera()`), a prophecy of an object accepted
by the parameter, also inside an array, and the values compared loosely with it by Prophecy: a
number or a `Stringable` object for a string, a numeric string or the other kind of number for a
number, a string or a number for an object with `__toString()`, and any `DateTimeInterface` for a
date. A setup with a required argument missing is reported, also with `shouldNotBeCalled()`. It
never matches a call, so such a test only passes through Prophecy's error for an unexpected call. An
extra argument is reported too, though the setup still matches a call that passes it.
`Argument::cetera()` matches any arguments.

## Named arguments

Prophecy matches the arguments by their position and drops the names. A named argument that isn't
at the position of its parameter, such as `send(subject: 'Hi', to: 'a@example.com')` or one after
a skipped optional parameter, is matched against another parameter. The setup then usually doesn't
match the intended calls. It's reported as `phpunit/prophecy-named-argument`. A name collected by a
variadic parameter is matched by position too, so it's reported the same way when it comes before
the variadic parameter.

## Argument tokens

An argument token that can never match its parameter is reported as
`phpunit/prophecy-token-mismatch`, such as `Argument::type('int')` or
`Argument::containingString('x')` for an `int` parameter, `Argument::is(5)` for a `string` one, or
`Argument::that(fn(Foo $foo) => ...)` when the parameter takes a `Bar`. A callback is called
without strict types, so a scalar parameter type that PHP converts to, such as `string` for an
`int` argument, is fine. A token that matches only some of the arguments, such as a callback for a
subclass, isn't reported. The issue is an error when the token can't match the native parameter
type. It's a warning when the token can match the native type but not the docblock type.

## Return values

`willReturn()` values are checked against the return type, also after calls such as
`->shouldBeCalled()` and when the `MethodProphecy` is kept in a local variable first, as in
`$send = $mailer->send('a@example.com'); $send->willReturn(true);`. A value that doesn't fit is
reported as `phpunit/prophecy-invalid-return`. The value is an error when it fails with a
`TypeError`. It's a warning when it only breaks a docblock type, when PHP converts it to the native
type (the double isn't in strict mode, so `'5'` becomes an `int`), when it fits in part, such as
`?int` for an `int`, or when it's wider, such as `object` for a `Foo`.

The parameter returned by `willReturnArgument()` is checked the same way, as a warning when the
parameter type only overlaps the return type, and an index past the method's parameters returns
null unless the call passes an extra argument. A negative index is an error, since Prophecy throws
for it.

The items given to `willYield()` are checked against the type yielded by the method, as a warning.
Prophecy doesn't reveal the prophecies in them.

A class that isn't installed, or that has a parent that isn't installed, may still be of the expected
type, so a returned or yielded object of such a class isn't reported.

## Setups that always fail

These setups are errors, since Prophecy throws for them or the double fails:

- `willReturn()`, `willReturnArgument()` or `willYield()` on a `void` or `never` method, as
  `phpunit/prophecy-invalid-return`.
- `prophesize()` of a final class, an enum or a trait, `willExtend()` of an interface and
  `willImplement()` of a class, as `phpunit/prophecy-invalid-double`. A class marked `@final` only
  in its docblock isn't reported.
- Setting up a final method, or a method with an intersection in its native return type, as
  `phpunit/prophecy-invalid-setup`.
- Setting up a method that isn't replaced in the double, so the setup never takes effect: a private
  method, a protected one that isn't abstract, or a class's method whose name starts with `_`.
  Prophecy does replace `__construct()`, `__destruct()`, `__sleep()`, `__wakeup()`,
  `__toString()`, `__call()` and `__invoke()`, the methods of an interface given to
  `prophesize()` or `willImplement()`, and the methods of `@method` tags. This is reported as
  `phpunit/prophecy-invalid-setup` too.
- Setting up a static method, as `phpunit/prophecy-invalid-setup`. The double's static method fails
  when it's called.
- `willYield()` on a method whose native return type can't hold a `Generator`, as
  `phpunit/prophecy-invalid-return`.
- `Argument::type()` with a name that isn't a class or a type with an `is_*()` function, as
  `phpunit/prophecy-unknown-type`.

See also the [known limitations](../limitations.md#prophecy).
