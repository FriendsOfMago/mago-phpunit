---
description: The cases that aren't checked by the PHPUnit extension for Mago, are checked only in part, or are reported though the code works.
---

# Known limitations

These cases aren't checked, are checked only in part, or are reported though the code works.

## PHPUnit

See [Types and narrowing](analyzer/index.md#assertions).

- On PHPUnit 10, an object checked by `assertEmpty()` is narrowed to `never`. Mago applies the
  `@psalm-assert empty` tag of PHPUnit 10, and an extension can't replace it.
- On PHPUnit 12.5.49, 13.5.3 and later, `assertEmpty()` on a `GMP` or `BcMath\Number` object is
  reported as `impossible-type-comparison`, though it passes for zero. The object is narrowed to
  `never`. In a union such as `GMP|int`, the object is dropped without a report. These two classes
  aren't in PHPUnit's `@phpstan-assert` tag.
- On PHPUnit 12.5.49, 13.5.3 and later, an int, a float or a `Stringable` object checked by a string
  assertion or `assertJson()` is reported as `impossible-type-comparison` and narrowed to `never`.
  The assertion can pass in a file without strict types, since PHP converts the value to a string.

## Mocks

See [Types and narrowing](analyzer/index.md#mocks), [Checks](analyzer/checks.md) and
[Mock return values](analyzer/mock-return-values.md).

- A builder returned by a helper, passed as a parameter, or read from a property in another method
  or after a call to another method of the test doesn't have the double in its type. Its method
  name and return values aren't checked.
- The call order is only checked in a chain that starts at `expects()` on the double. The method
  name of a builder kept in a variable can be set through another reference, such as a helper.
- For a legacy `Foo|MockObject` double, the method name isn't checked after `expects()`, and the
  return values aren't checked when its builder is kept in a variable.
- A protected method isn't reported by `phpunit/mock-undefined-method` in a file that calls
  `getMockBuilder()`, `createPartialMock()`, `onlyMethods()`, `getMockForTrait()` or
  `getMockForAbstractClass()`, since the double may be built with one of them in a helper. On
  PHPUnit 10 and 11, a missing method isn't reported in a file that calls `addMethods()`,
  `getMockForTrait()` or `getMockForAbstractClass()`, for the same reason.
- On PHPUnit 13.3 and later, a hook name for a property without hooks isn't reported in a file that
  calls `doubleProperties()`, for the same reason.
- Before PHPUnit 13.3, a hook name can get a wrong result for a property that's read by its hook
  only inside a closure, or through `$this->{'name'}`.
- A trait method made protected or private in a class's `use` block, as in
  `use T { m as protected; }` or `n as protected m;`, isn't reported by
  `phpunit/mock-undefined-method`. Mago's metadata doesn't have the visibility set in the `use`
  block.
- A first-class callable or a partial application of `expects()` or `method()` on a value typed
  `X|MockObject`, such as `$double->expects(...)`, is reported by Mago as a missing method of `X`.
  Unlike a direct call, it's checked against `X` alone.

## Prophecy

See [Prophecy calls](analyzer/prophecy-calls.md).

- A `MethodProphecy` read from a property or an array element, returned by a helper, passed as a
  parameter or typed by a `@var` tag isn't checked. Neither is a variable set to the
  `MethodProphecy` of one method or another, as in `$flag ? $mailer->send('a') : $mailer->find(1)`.
- An `Argument::cetera()` token kept in a variable isn't recognized, so the call gets Mago's
  `too-few-arguments` or `too-many-arguments`. Mago doesn't give an extension the argument types at
  that point.
- The calls on `ObjectProphecy<A>|ObjectProphecy<B>` aren't checked when the two classes have
  different methods of that name.
- A docblock type that depends on a template, a type alias, a class constant, a conditional type or
  a type such as `key-of<>` is only checked against its native type. The extension doesn't get the
  template arguments of a class, such as `User` in `@extends Repository<User>`.
- A prophecy documented without its class, such as `@var ObjectProphecy`, isn't checked.

## Lifecycle methods

See [Types and narrowing](analyzer/index.md#lifecycle-methods).

- With Mago's `check-property-initialization` setting on, a property set by a lifecycle method from
  a trait is reported as `uninitialized-property`, or as `missing-constructor` when the trait
  declares it, unless the trait is declared above the class in the same file. So is a property set
  by a parent's lifecycle method through a method of the test class.
- A readonly property written by two lifecycle methods, such as `setUp()` and a `#[Before]`
  method, isn't reported, though the second write throws. The order of the lifecycle methods isn't
  checked either.
- On PHPUnit 10 and 11, a property assigned on only one branch of a `@before` or `@preCondition`
  method counts as set, while Mago reports the same code in `setUp()`. A readonly property set by
  such a method through another method is reported as `possibly-invalid-property-write`.

## Data providers

See [Data providers](analyzer/data-providers.md).

- A provider in a file that isn't analyzed, such as one under `includes`, isn't checked.
- An array of data sets appended in a loop without a key, as in `$rows[] = [$value];`, isn't
  checked. One keyed by a value of the loop, such as an enum case's name, is.
- An array that spreads the result of a call, as in `[...parent::rows(), ['x']]`, isn't checked,
  its own rows included. In an abstract class, the rows of the base provider used that way by every
  subclass aren't checked either.
- On PHPUnit 10 and 11, a provider in another file named only by a `@dataProvider` tag isn't
  checked, unless the class also has a test with a provider attribute for another file. A test
  from a trait with only a tag isn't checked.
- A test from a trait run under another name with `as` isn't checked under that name, unless the
  class declares the provider.
- An inherited test is matched against a subclass's provider only when that provider is a public
  static method declared in the class body, named by a `#[DataProvider]` attribute, and its name
  isn't used elsewhere in the class. The test's dependency results aren't checked then.
- For a test from another file with a `#[Depends]` attribute or a similar one, missing values and
  data sets with string keys aren't reported.

## Linter rules

See [Linter rules](linter/index.md).

- The `phpunit/prefer-test-attribute` fix doesn't rename a declaration of the method in an
  interface or a parent class. It doesn't check the names of methods from a parent class or a
  trait either, except the methods of `TestCase`.
- The `phpunit/prefer-test-attribute` fix doesn't find a use of the old name outside the class,
  such as `#[Depends('OtherTest::testCreate')]` or `#[DependsExternal]` in another class. It
  doesn't find a use in another case either, such as `$this->TestCreate()` or
  `#[DataProvider('TestRows')]`.
- A test method with a required parameter in a parent class, without a data provider, isn't
  reported. An override in a subclass with a data provider is, and the fix renames only the
  override.
- A class that isn't a test but has a parent class is checked. A linter rule only gets the file's
  syntax, so the parent class isn't known.
- A test method named `test` alone, or `test` followed by a lowercase letter or a digit, such as
  `testing()`, isn't checked by the assertion rules, though PHPUnit runs it.
