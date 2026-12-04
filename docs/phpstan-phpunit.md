# Compared with phpstan-phpunit

Everything in phpstan-phpunit's default configuration (`extension.neon` and `rules.neon`) has a
counterpart, and so do its bleeding-edge rules for empty data providers and incomplete versions.
`assertSame(true, ...)`, `assertSame(null, ...)` and `assertEquals()` are reported by the
[linter rules](linter/index.md). The differences:

- A `Foo|MockObject` docblock stays a union in Mago. See
  [mocks typed as a union](analyzer/index.md#mocks).
- `#[TestWith]`, `#[TestWithJson]` and `@testWith` data sets are matched against the test's
  parameters, and their JSON is checked. phpstan-phpunit doesn't check them.
- `assertContainsEquals()` and `assertNotContainsEquals()` don't narrow, since they compare loosely
  and `'1'` equals `1`.
- `#[RequiresPhp]` versions that can never match the PHP version aren't reported, since Mago
  analyzes for one PHP version and a test suite usually runs on several.
- The opt-in checks for `assertEmpty()` (with phpstan-strict-rules) and for a `@dataProvider` name
  in the wrong case (`checkFunctionNameCase`) are the linter rules `phpunit/no-assert-empty` and
  `phpunit/data-provider-name-case`, off by default.
- `getMockForTrait()` and `getObjectForTrait()` objects are typed with the trait. phpstan-phpunit
  doesn't type them.
