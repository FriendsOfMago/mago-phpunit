---
description: A Mago extension for PHPUnit and Prophecy, with the types, checks and linter rules of phpstan-phpunit and more.
---

# PHPUnit extension for Mago

`friendsofmago/mago-phpunit` is a [Mago](https://mago.carthage.software) extension for PHPUnit and
Prophecy, and the Mago counterpart of [phpstan-phpunit](https://github.com/phpstan/phpstan-phpunit).

- **Fewer false reports in tests.** The extension adds the types of mocks, asserted values and
  Prophecy calls that are missing from PHPUnit's docblocks, so test code that works isn't reported.
- **Mistakes found before the tests run.** Data providers with the wrong values, mocked methods
  that don't exist, a missing `parent::setUp()` and similar problems are reported by the analyzer.
- **Assertions that can't fail.** An assertion that always passes for the value's type is reported.
- **PHPUnit linter rules.** The PHPUnit rules of Mago's linter, such as strict assertions and one
  assertion style, come with the extension, with their fixes.

```php
$mailer = $this->createMock(Mailer::class);
$mailer->method('sendLater');
// phpunit/mock-undefined-method: The method `sendLater()` doesn't exist on `Mailer`.
```

PHPUnit 10.5, 11.5, 12 and 13 are supported, and so is Prophecy. The extension needs PHP 8.1 or
later and Mago 1.63.0 or a later 1.x release. The PHPUnit version is detected from the PHPUnit
classes in `vendor`. Checks that only apply to some versions, such as the annotation checks, are
turned on or off to match.

## Where to start

- [Setup](setup.md): installing the extension and the settings in `mago.toml`.
- [Types and narrowing](analyzer/index.md): the types added by the extension for assertions,
  mocks, Prophecy and lifecycle methods.
- [Checks](analyzer/checks.md): the analyzer checks, and how to turn one off.
- [Linter rules](linter/index.md): the PHPUnit rules of Mago's linter, with their fixes.
- [Known limitations](limitations.md): the cases that aren't checked, or are checked only in part.
