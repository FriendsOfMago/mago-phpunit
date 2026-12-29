---
description: The types added by the PHPUnit extension for Mago, for assertions, mocks, Prophecy and lifecycle methods.
---

# Types and narrowing

Mago tracks the type of every value through the code. After `assertNotNull($user)`, for example,
`$user` has a type without `null`, so a later `$user->getName()` isn't reported. This is called
narrowing. PHPUnit 10 and later describe most of their types in docblocks already used by Mago:
`createMock(Foo::class)` returns `MockObject&Foo`, and assertions such as `assertNotNull()`,
`assertInstanceOf()` and `assertIsString()` narrow their value. The types that can't be written
in a docblock are added by the extension.

## Assertions

These assertions narrow their value in a way that depends on another argument:

| Assertion | The value afterwards |
| --- | --- |
| `assertArrayHasKey('key', $array)` | has the key, when the key is a literal |
| `assertArrayNotHasKey('key', $array)` | doesn't have the key, when the key is a literal |
| `assertObjectHasProperty('name', $object)` | has the property, when the value is typed `object` or `mixed` |
| `assertCount(2, $list)` | has two items, when the count is an int literal. A `null`, scalar or resource part is dropped, since PHPUnit throws a TypeError for it. A `mixed` value keeps its type |
| `assertNotCount(2, $list)` | doesn't have two items, when the count is an int literal. A `null`, scalar or resource part is dropped too |
| `assertNotEmpty($value)` | isn't empty |
| `assertNotSame(null, $value)` | isn't that value, when it's `null`, a bool, int or string literal, or an enum case |
| `assertGreaterThan(0, $n)`, `assertLessThan()` and their `OrEqual` forms | is in that range, when the bound is an int literal, so `assertGreaterThan(0, $n)` narrows `$n` to `positive-int` |
| `assertContains($needle, $array)` | the needle has one of the array's value types |
| `assertNotContains($needle, $array)` | the needle isn't any literal value always held by the array, such as the values of `['a', 'b']` |
| `assertContainsOnly('string', $values)` (PHPUnit 10 to 12) | holds only values of the named type. On PHPUnit 10 the name can also be a class; later versions have `assertContainsOnlyInstancesOf()` for that. |
| `assertEmpty($value)` | is empty, unless it may be a `Countable` object, a `GMP` or a `BcMath\Number` |
| `assertStringContainsString('x', $text)`, `assertStringContainsStringIgnoringCase()`, `assertStringStartsWith()` and `assertStringEndsWith()` | is a non-empty string, when the needle is a non-empty string and the value is typed as a string, `mixed`, `null` or `false` |
| `assertJson($text)` | is a non-empty string, when the value is typed as a string, `mixed`, `null` or `false` |

A value of another type, such as `int|string`, isn't narrowed, since PHP converts it to a string in
a file without strict types. A `mixed` value is narrowed as if the file had strict types. The
`strict_types` setting of the file isn't available to the extension.

PHPUnit 12.5.49, 13.5.3 and later have their own `@phpstan-assert` tags for `assertEmpty()`,
`assertNotEmpty()`, `assertJson()` and the string assertions. Mago applies those tags too, so an
`int|string` value is narrowed to a non-empty string there. A `GMP` or `BcMath\Number` value is
narrowed by `assertEmpty()` there too. See also the [known limitations](../limitations.md#phpunit).

On PHPUnit 10, `assertContainsOnlyInstancesOf(Foo::class, $values)` and `assertIsList($value)`
narrow too. Later versions have their own `@phpstan-assert` tags for them, and Mago reads those.

All of these narrow through `$this->`, `self::`, `static::`, `Assert::` and PHPUnit's global
functions.

```php
$result = $this->build();                    // array{primary?: string}
$this->assertArrayHasKey('primary', $result);
return $result['primary'];
// Without the extension: possibly-undefined-string-array-index
```

## Mocks

Mocks and stubs are called doubles in PHPUnit. The extension types them in these cases.

**Intersection mocks.** PHPUnit declares `createMockForIntersectionOfInterfaces()` as returning a
plain `MockObject`, since a docblock can't build a type from a list of class names. The methods of
the interfaces then look missing. With the extension,
`createMockForIntersectionOfInterfaces([A::class, B::class])` returns `MockObject&A&B`, and
`createStubForIntersectionOfInterfaces()` returns `Stub&A&B`, when the interfaces are listed in a
literal array. A list rejected by PHPUnit is reported as `phpunit/mock-invalid-intersection`, and
the call keeps PHPUnit's return type.

**Trait mocks.** On PHPUnit 10 and 11, `getMockForTrait()` and `getObjectForTrait()` are declared
as returning a plain `MockObject` or `object`, since a trait can't be a type in PHP. The trait's
methods then look missing. With the extension, `getMockForTrait(Greets::class)` returns
`MockObject&Greets`, and `getObjectForTrait(Greets::class)` returns `Greets`.

**Mocks typed as a union.** Older tests often type a mock as `Foo|MockObject`, from before PHP had
intersection types:

```php
/** @var Mailer|MockObject */
private $mailer;

$this->mailer->expects($this->once())->method('send');
// Without the extension: non-existent-method: Method `expects` does not exist on type `Mailer`.
```

Mago checks each type in a union on its own, and `Mailer` doesn't have `expects()`. With the
extension, the expectation isn't reported, and a mock documented as a union is accepted where a
`Mailer` is expected. That's done for the parameters of a method, and for properties and method calls
on `$this`, `self`, `static` or `parent`. A docblock on the parent class counts too.

Any other value typed as this union is still reported where a `Mailer` is expected, as
`possibly-invalid-argument`:

- A value with a native `Mailer|MockObject` type and no docblock. A mock of an unrelated class such as
  `Logger` can be assigned to it too, so the report is correct.
- A value whose docblock isn't looked up by the extension, such as a local variable, a closure
  parameter, a property of another object, or a parameter assigned again in the method.

A call to a `Mailer` method, such as `$this->mailer->send()`, is reported for both kinds of union,
as `non-existent-method` on `MockObject`. Typing the mock as `Mailer&MockObject` fixes all of them.

**Mocks typed as the class alone.** A mock stored in a `Mailer` property loses its mock methods:

```php
private Mailer $mailer;   // set to $this->createMock(Mailer::class)

$this->mailer->expects($this->once())->method('send')->willReturn(true);
// Without the extension: non-existent-method on expects(), then mixed-method-access on
// method() and on willReturn().
// With it: phpunit/mock-call-on-plain-type on expects().
```

With the extension, the chain is reported once, on `expects()`. The fix, shown in the help text, is
to type the property as `Mailer&MockObject`. A real `Mailer` object gets the error too, because a
mock and a real object have the same type here. That error is correct. `expects()` fails on a real
object when the test runs.

Until the property includes `MockObject`, the extension cannot check the return value further
down the chain. For example, if `send()` returns `bool`, declaring the property as
`Mailer&MockObject` also lets the extension flag `willReturn('wrong')`.

## Prophecy

```php
$mailer = $this->prophesize(Mailer::class);
$mailer->send('a@example.com')->willReturn(true);   // not reported
$mailer->sendLater('a@example.com');                // still reported, Mailer doesn't have it
```

Prophecy sets up these calls through `__call()`, so without the extension Mago reports each one as
`non-documented-method`. With it, a call to a method of the prophesized class returns a
`MethodProphecy`. After `willImplement(Foo::class)`, the prophecy also has the methods of `Foo`. A
chained `willExtend(Foo::class)` gives a prophecy with the methods of `Foo` instead of the
prophesized class's, and keeps the interfaces. On its own line, as in
`$prophecy->willExtend(Foo::class);`, the prophecy keeps the old class next to `Foo`, as declared by
Prophecy's `@phpstan-this-out static<T&U>` tag. A double of a `Traversable` interface has the
`Iterator` methods added by Prophecy, unless the interface extends `IteratorAggregate`. The calls
are checked too, as listed under [Prophecy calls](prophecy-calls.md).

## Lifecycle methods

PHPUnit runs `setUp()`, `assertPreConditions()` and the `#[Before]` and `#[PreCondition]` methods
before each test. Mago treats them like a constructor, so a property set there counts as
initialized:

```php
private Mailer $mailer;

#[Before]
protected function createMailer(): void
{
    $this->mailer = new Mailer();
}
```

With Mago's `check-property-initialization` setting on (under `[analyzer]`), `$mailer` is reported
as `uninitialized-property` without the extension. The setting is off by default. A readonly
property set in `setUp()` is reported as `possibly-invalid-property-write` without the extension.

On PHPUnit 10 and 11, the methods with a `@before`, `@after`, `@preCondition` or `@postCondition`
tag are run the same way. Mago can't register a method by its tag, so the extension marks the tagged
methods as used instead, along with the private methods and properties used only by them. It also
removes Mago's `uninitialized-property` report for a property set by a `@before` or `@preCondition`
method, or by a method of the class called by it, and `possibly-invalid-property-write` for a
readonly property set by the tagged method itself.

The `#[Before]`, `#[After]`, `#[PreCondition]` and `#[PostCondition]` methods are called by
PHPUnit, so a private or protected one in a final class isn't reported as `unused-method`.

The hook methods are checked too, as listed under [Hook methods](checks.md#hook-methods).

## Exceptions

With Mago's `check-throws` setting on (under `[analyzer]`), the exceptions thrown by PHPUnit,
`sebastian/*` and Prophecy aren't reported as unhandled. A failed assertion throws on purpose, and
PHPUnit catches it.
