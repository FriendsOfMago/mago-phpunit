---
description: The PHPUnit linter rules of the PHPUnit extension for Mago, their defaults and their fixes.
---

# Linter rules

The extension also has the PHPUnit rules of Mago's linter, so they don't depend on Mago's built-in
`phpunit` integration. They run with `mago lint`. The rules check traits and classes with an
`extends` clause, since a test case needs a parent class. Interfaces, enums, anonymous classes and
classes without a parent aren't checked. The assertion rules check test methods. A test method is
named `test` followed by `_` or an uppercase letter, or has the `#[Test]` attribute or a `@test`
tag. `phpunit/no-assert-empty` and `phpunit/data-provider-name-case` match opt-in checks of
phpstan-phpunit, and aren't limited to test methods.

| Code | Default | Reports |
| --- | --- | --- |
| `phpunit/strict-assertions` | on | `assertEquals()` or `assertNotEquals()` with an int, float or string literal, instead of `assertSame()` or `assertNotSame()` |
| `phpunit/use-specific-assertions` | on | `assertSame(null, $x)`, `assertEquals(true, $x)` and similar, instead of `assertNull()`, `assertTrue()` or `assertFalse()` |
| `phpunit/assertion-style-static` | on | an assertion called with `$this->` or `self::` instead of `static::` |
| `phpunit/assertion-style-self` | off | an assertion called with `$this->` or `static::` instead of `self::` |
| `phpunit/assertion-style-this` | off | an assertion called with `static::` or `self::` instead of `$this->` |
| `phpunit/prefer-test-attribute` | off | a public method named `testFoo()` instead of `foo()` with `#[Test]` |
| `phpunit/no-assert-empty` | off | `assertEmpty()` or `assertNotEmpty()`, with which `0`, `'0'`, `''`, `[]`, `null` and `false` all count as empty |
| `phpunit/data-provider-name-case` | off | a `#[DataProvider]` attribute or `@dataProvider` tag naming a method of the same class in another case |

## Assertion style

The style rules also cover helpers called the same way, such as `markTestSkipped()` and constraint
factories like `isTrue()`. Every public method of `Assert` on PHPUnit 10.5 to 13 is matched. A
`parent::` call isn't reported. `phpunit/assertion-style-this` doesn't check static test methods,
since they don't have `$this`.

## Test attribute

`phpunit/prefer-test-attribute` doesn't report a method when the new name is taken by another
method of the class or trait, when two methods would get the same new name, or when the new name
isn't a valid method name or starts with `__`. A method with a required parameter isn't reported
either, unless a data provider, `#[TestWith]`, `#[Depends]` or one of their tags passes the value,
since PHPUnit can't run it as a test. The fix renames the method in its class or trait only. The
method is reported without a fix when the new name is a method of `TestCase` on PHPUnit 10.5 to
13, such as `count()`, which is final. It's also reported without a fix when the old name is used
anywhere else in the class's code, such as in `#[Depends('testCreate')]`, `$this->testCreate()`
or a string, or in a `@depends` or `@dataProvider` tag. A name in another comment doesn't count,
and neither does a word in another case, such as a class `TestCreate`.

## Levels and fixes

Every rule is a warning. By default, `mago lint` only fails on errors. Pass
`--minimum-fail-level=warning` to fail on these rules too, or give a rule `level = "error"` under
`[linter.rules]`.

Each rule comes with a fix, except `phpunit/no-assert-empty`, since the stricter assertion depends
on the value. Most fixes can change what a test does, so `mago fix` only applies them with
`--potentially-unsafe`. Two fixes are applied by default. The first replaces `assertSame()` against
`null`, `true` or `false`, and `assertNotSame()` against `null`. The second fixes the case of a data
provider name. A `phpunit/use-specific-assertions` report on a call with named or unpacked arguments
doesn't have a fix, since the dedicated assertion doesn't have the same parameter names.

## Configuration

An extension's lint rule can be turned on or off and given a level, but doesn't take other options.
So each assertion style is its own rule. To use `$this->`, switch the rules:

```toml
[linter.rules]
"phpunit/assertion-style-static" = { enabled = false }
"phpunit/assertion-style-this" = { enabled = true }
```

Any rule can be turned off with `enabled = false` in the same way, and given another level with
`level = "error"`. To silence one report, put a comment with the code on the line above it. `lint:`
is the category of linter issues:

```php
// @mago-ignore lint:phpunit/strict-assertions
$this->assertEquals(1, $count);
```

## Switching from Mago's built-in rules

Remove `"phpunit"` from `[linter] integrations` first, as described under [Setup](../setup.md). Then
add the `phpunit/` prefix to the codes in `@mago-expect` and `@mago-ignore` comments:
`lint:strict-assertions` becomes `lint:phpunit/strict-assertions`. The built-in `assertion-style`
rule with `style = "this"` becomes `phpunit/assertion-style-this`. The built-in assertion rules only
check methods named `test...`. The built-in rules also check interfaces, enums, anonymous classes
and classes without a parent class.

See also the [known limitations](../limitations.md#linter-rules).
