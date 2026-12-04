---
description: How the PHPUnit extension for Mago checks data providers, data sets, TestWith attributes and test dependencies.
---

# Data providers

The data providers of a test are checked, and their data sets are matched against the test's
parameters. The `#[TestWith]` data sets and the results of a test's dependencies are checked the
same way.

```php
public static function cases(): iterable
{
    yield [1, 'one'];
    yield ['two', 'two'];
    // phpunit/data-provider-mismatch: Data set #1 has a value of type 'two' for $number, but
    // the parameter takes int.
}

#[DataProvider('cases')]
public function testCase(int $number, string $name): void {}
```

## Invalid providers

A test's providers are found through its `DataProvider` and `DataProviderExternal` attributes, its
`@dataProvider` tags, and the closures of its `DataProviderClosure` attributes on PHPUnit 13.1 and
later. A `phpunit/invalid-data-provider` error is reported for:

- a provider that's missing, isn't public or static, or takes arguments. PHPUnit 10 only reports a
  deprecation for a provider that isn't public or static, or takes arguments. It's an error here on
  every version;
- a closure provider with a required parameter, or with a return type that isn't iterable, and a
  first-class callable such as `self::cases(...)` or `Rows::cases(...)` of a method that isn't
  static;
- a bare `@dataProvider` tag;
- a data set that isn't an array, or that has the key `''` on PHPUnit 13;
- the same string key in the data sets of two of a test's providers;
- a provider without any data sets, when all of the test's providers are in its file and all are
  empty. A provider attribute with `skipWhenEmpty` set to true skips the test on PHPUnit 13, so
  it isn't reported then;
- two `#[TestWith]` data sets with the same key, on PHPUnit 11 and later;
- a `#[TestWithJson]` or `@testWith` data set that isn't a valid JSON array, and a `@testWith` tag
  without rows.

PHPUnit only warns about two cases, so they're `phpunit/invalid-data-provider` warnings:

- a data provider that's also a test method;
- a `#[TestWith*]` attribute next to a `#[DataProvider*]` attribute, on PHPUnit 12.5 and later.
  PHPUnit ignores the `#[TestWith*]` data sets then.

## Closure providers on PHPUnit 13.5

PHPUnit 13.5 documents the closure of `DataProviderClosure` as
`Closure(): iterable<array-key, array<mixed>>`, and Mago checks the closure against that type. On
PHPUnit 13.5 and later, a closure with a required parameter or a result that isn't iterable is
reported by Mago, as `invalid-argument` or `possibly-invalid-argument`, and not as
`phpunit/invalid-data-provider`. So are data sets returned by a call, which aren't read by the
extension. A data set that isn't an array, written in the closure, can get two reports: one by Mago
on the closure, and one by the extension on the data set. Mago also reports a generator declared
`: iterable`, and a first-class callable of a method declared `: array`, as less specific than that
type, though their data sets may be arrays. The extension removes those "less specific" reports and
checks the data sets as described here.

## Data sets and parameters

The data sets of a provider are also matched against the test's parameters, following PHPUnit's
rules for passing them. The provider can be a closure, or a method of the test class, a parent
class, a trait, or the class named by `#[DataProviderExternal]`, by a `@dataProvider Class::name`
tag, or by a first-class callable in `#[DataProviderClosure]`, such as `Rows::cases(...)` or
`parent::cases(...)`. A data set that doesn't fit is a `phpunit/data-provider-mismatch` error:

- The values go to the parameters in order. From PHPUnit 11 on, a value under a string key goes to
  the parameter of that name.
- A test that depends on other tests, through an attribute or a `@depends` tag, gets their results
  after the data. From PHPUnit 11 on, a test that returns `void` or `never` doesn't pass a result.
  PHPUnit 11 stops at the first such dependency, and PHPUnit 12 skips each one.
- A data set built at runtime, such as one yielded in a loop, is checked as far as its type is
  known. A value that may fit, such as a `mixed` one, isn't reported.
- A value that only breaks the parameter's docblock type, such as `26` for `@param string $min`, is
  a warning. PHP doesn't check docblock types, so the test still runs. As in Mago, `null` fits a
  docblock type when the native type is nullable or the default is `null`. A docblock type isn't
  checked when it depends on a template, a type alias, a class constant, a conditional type or a
  type such as `key-of<>`. A value that holds a generic object, such as `new Box(1)`, or a closure
  isn't checked against a docblock type with a generic object or a callable signature either.
- On PHPUnit 12.5 and later, a data set with more values than the test has parameters is a
  warning, unless the provider is declared with `#[DataProvider('cases', false)]`. PHPUnit doesn't
  allow named arguments for its attributes.

## Inherited tests

PHPUnit looks up a provider named by `#[DataProvider]` in the class in which the test is run. So a
test inherited from a parent class or a trait is also matched against a provider of that name
declared in the class, such as a `providerSource()` method declared in each subclass of an abstract
test class. Such a provider is reported when it takes arguments, and when it's empty in a class that
isn't abstract and declares all of the test's providers. A provider of an abstract class isn't
checked when each subclass overrides the test or the provider, since PHPUnit doesn't call it then.

## Providers in another file

For a provider declared in another file than the test, the issue is reported on the data set in the
provider's file, once all files are analyzed. A problem of such a data set is reported once, even
when the provider is used by several tests, also when a test in the provider's own file has the same
problem. The warning about extra values has the test's name in it, so it's reported for each test.
The tests of a trait are checked the same way, for each class that uses the trait.

## TestWith data sets

The data sets of `#[TestWith]` and `#[TestWithJson]` attributes, and of `@testWith` tags on PHPUnit
10 and 11, are matched the same way. PHPUnit ignores them on a test with a data provider, and so
does the extension. For a `#[TestWithJson]` attribute with JSON that isn't valid, PHPUnit stops the
whole run, even on a test with a data provider.

## Dependencies

The result of each dependency is matched with the parameter filled by it, and a result that doesn't
fit is a `phpunit/dependency-mismatch` error. PHPUnit runs the test with strict types, so the test
fails with a `TypeError`. The result has the native return type of the test that returned it. A test
that calls `expectException()` may pass null instead, so null is taken into account for it. A result
that only breaks the parameter's docblock type is a warning, with the same rules as for a data set.
A test without a native return type isn't checked. On PHPUnit 10, a test that returns `void` passes
null. The results fill the first parameters of a test without data. In a test with data, they come
after the values of each data set. The results after a data set with string keys aren't checked on
PHPUnit 11 and later, since PHPUnit fails the test. A dependency named by a constant, such as
`#[Depends(self::TARGET)]`, is resolved. The results of a dependency that can't be used by PHPUnit
aren't matched, and neither are the results passed to the tests of a class with its own
`invokeTestMethod()` or to a test declared in a trait without a data provider attribute.

A dependency on a test that can't be found by PHPUnit is a `phpunit/invalid-dependency` error: a
class that doesn't exist or isn't a test case, a method that doesn't exist, isn't public or isn't a
test, or a name that isn't a method name, such as `@depends testFoo()`. PHPUnit fails the test. A
dependency on a test that exists but never runs under the name as written is a
`phpunit/invalid-dependency` warning, since PHPUnit always skips the test: a class or method name in
another case, a class with a leading backslash, or a test of an abstract class. A class named by
`#[DependsOnClass]` or `@depends Foo::class` is an error when it doesn't exist or is an interface or
a trait, and a warning when it's abstract, isn't a test case, is the test's own class, or is written
in another case or with a leading backslash. A dependency of a test in an abstract class on a test
that isn't in the class is looked up in each concrete subclass, since PHPUnit runs the test there.
On PHPUnit 10 and 11, a `@depends` tag is read like PHPUnit reads it: one `clone`, `!clone`,
`shallowClone` or `!shallowClone` word is dropped, and the rest of the line is the name. The
dependencies of a test declared in a trait aren't checked.

See also the [known limitations](../limitations.md#data-providers).
