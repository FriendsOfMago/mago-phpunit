---
description: How the PHPUnit extension for Mago compares with phpstan-phpunit.
---

# Compared with phpstan-phpunit

Everything in phpstan-phpunit's default configuration (`extension.neon` and `rules.neon`) has a
counterpart, and so do its bleeding-edge rules for empty data providers and incomplete versions.
`assertSame(true, ...)` and `assertSame(null, ...)` are reported by the
[linter rules](linter/index.md).

## Differences

- A `Foo|MockObject` docblock stays a union in Mago. See
  [mocks typed as a union](analyzer/index.md#mocks).
- `#[TestWith]`, `#[TestWithJson]` and `@testWith` data sets are matched against the test's
  parameters, and their JSON is checked. phpstan-phpunit doesn't check them.
- `assertContainsEquals()` and `assertNotContainsEquals()` don't narrow, since they compare loosely
  and `'1'` equals `1`.
- `#[RequiresPhp]` versions that can never match the PHP version aren't reported, since Mago
  analyzes for one PHP version and a test suite usually runs on several.
- The opt-in checks for `assertEquals()` and `assertEmpty()` (with phpstan-strict-rules and
  bleeding edge) and for a `@dataProvider` name in the wrong case (`checkFunctionNameCase`) are the
  linter rules `phpunit/strict-assertions`, `phpunit/no-assert-empty` and
  `phpunit/data-provider-name-case`. `phpunit/strict-assertions` is on by default, and the other two
  are off. `phpunit/strict-assertions` reports a call with an int, float or string literal.
  phpstan-phpunit reports a call with two scalars of the same type.
- `getMockForTrait()` and `getObjectForTrait()` objects are typed with the trait. phpstan-phpunit
  doesn't type them.

## Only in this extension

- The checks of [Prophecy calls](analyzer/prophecy-calls.md).
- The checks of [mock return values](analyzer/mock-return-values.md), and of the call order of a
  mock's setup (`phpunit/mock-call-order`).
- The checks of a test's [dependencies](analyzer/data-providers.md#dependencies).
- The checks of [hook methods](analyzer/checks.md#hook-methods).
