# PHPUnit extension for Mago

[![CI](https://github.com/FriendsOfMago/mago-phpunit/actions/workflows/ci.yml/badge.svg)](https://github.com/FriendsOfMago/mago-phpunit/actions/workflows/ci.yml)
[![CodSpeed](https://img.shields.io/endpoint?url=https://codspeed.io/badge.json)](https://app.codspeed.io/FriendsOfMago/mago-phpunit)
[![Packagist version](https://img.shields.io/packagist/v/friendsofmago/mago-phpunit)](https://packagist.org/packages/friendsofmago/mago-phpunit)
[![Downloads](https://img.shields.io/packagist/dt/friendsofmago/mago-phpunit)](https://packagist.org/packages/friendsofmago/mago-phpunit)
[![PHP](https://img.shields.io/badge/PHP-%5E8.1-777BB4?logo=php&logoColor=white)](composer.json)
[![Mago](https://img.shields.io/badge/Mago-%5E1.72.0-F26B3A)](https://mago.carthage.software)
[![PHPUnit](https://img.shields.io/badge/PHPUnit-10.5%20%7C%2011.5%20%7C%2012%20%7C%2013-3C9CD7)](composer.json)
[![License](https://img.shields.io/github/license/FriendsOfMago/mago-phpunit)](LICENSE)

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
later and Mago 1.72.0 or a later 1.x release. The PHPUnit version is detected from the PHPUnit
classes in `vendor`. Checks that only apply to some versions, such as the annotation checks, are
turned on or off to match.

## Setup

The extension needs PHP 8.1 or later, Mago 1.72.0 or a later 1.x release, and PHPUnit 10.5, 11.5,
12 or 13. Prophecy is supported through `phpspec/prophecy-phpunit` 2.

```sh
composer require --dev friendsofmago/mago-phpunit
```

This also installs Mago through Composer, as `vendor/bin/mago`. If the project doesn't have a
`mago.toml` yet, run `vendor/bin/mago init` first.

Mago runs an extension in separate PHP processes, called workers. The command that starts a worker
is set in an `[extension-hosts.*]` table in `mago.toml`. Add this block to `mago.toml`:

```toml
[extension-hosts.phpunit]
command = ["php", "-d", "xdebug.mode=off", "-d", "pcov.enabled=0", "-d", "opcache.enable_cli=1", "-d", "opcache.file_cache=${MAGO_EXTENSION_CACHE_DIR}", "vendor/friendsofmago/mago-phpunit/resources/worker.php"]
```

Check these settings too:

- The tests must be in `[source] paths`, and `vendor` must be in `[source] includes`, as set by
  `mago init`. The PHPUnit and Prophecy classes are read from `vendor`.
- If `[linter]` has `integrations = ["phpunit"]`, remove `"phpunit"` from that list. Otherwise the
  same code is reported twice, once by Mago's built-in rules and once by the extension's
  [linter rules](https://friendsofmago.github.io/mago-phpunit/linter/).
- If the project uses a framework's Mago extension that already includes these checks, leave out
  the `[extension-hosts.phpunit]` block. Mago stops with an error when the same checks are
  registered by two extensions.

Run `vendor/bin/mago extension list` from the project root to check that the extension is loaded. If
it stops with `Unsupported analyzer protocol version`, the Mago binary and the extension's SDK are
from different versions. Use the project's `vendor/bin/mago`, also in your editor and in CI.

Then run `vendor/bin/mago analyze` and `vendor/bin/mago lint` as usual.

The worker path is relative to the project root. The `-d` options turn off Xdebug and pcov in the
worker, since both slow it down, and let OPcache keep the compiled PHP files between runs, in a
[directory created by Mago](https://mago.carthage.software/1.74.0/en/extensions/configuration/#cache-directory)
for the project. PHP ignores the options of an extension that isn't installed. The directory needs
Mago 1.74.0 or later. With an older version, leave out the two `opcache` options and the `-d` before
each one, since they make the worker a bit slower there.

The [checks](https://friendsofmago.github.io/mago-phpunit/analyzer/checks/) and the
[linter rules](https://friendsofmago.github.io/mago-phpunit/linter/) are listed with what they report, and with how to
turn one off.

### When a PHPUnit method appears to be missing

If Mago reports `non-existent-method` on `willReturnStrictMap()` with PHPUnit 13, check
whether a linked dependency has its own `vendor/phpunit/phpunit` directory. Reading a second
copy of PHPUnit can also prevent the extension from checking mock return values.
Exclude only the nested copy in the existing `[source]` table, adapting the path to the package.

```toml
excludes = ["**/example/package/vendor/phpunit/phpunit/**"]
```

Keep the project's own PHPUnit sources in `includes`. Run `vendor/bin/mago analyze` again.

### Optional worker cache

With Mago 1.74.0 or later and PHP OPcache installed, the worker can reuse compiled PHP files
between runs. Replace the existing `command` in `[extension-hosts.phpunit]` with the following.

```toml
command = [
    "php",
    "-d", "xdebug.mode=off",
    "-d", "pcov.enabled=0",
    "-d", "opcache.enable_cli=1",
    "-d", "opcache.file_cache=${MAGO_EXTENSION_CACHE_DIR}",
    "-d", "opcache.file_cache_only=1",
    "vendor/friendsofmago/mago-phpunit/resources/worker.php",
]
```

Leave `${MAGO_EXTENSION_CACHE_DIR}` as written. Mago creates a
[cache directory for each host](https://mago.carthage.software/1.74.0/en/extensions/configuration/#cache-directory)
and PHP expands the variable at startup. Use the default command above if Mago cannot create
the directory. You can delete the cache between runs.

## Documentation

The documentation is at [friendsofmago.github.io/mago-phpunit](https://friendsofmago.github.io/mago-phpunit/):

- [Types and narrowing](https://friendsofmago.github.io/mago-phpunit/analyzer/):
  the types added by the extension for assertions, mocks, Prophecy and lifecycle methods.
- [Checks](https://friendsofmago.github.io/mago-phpunit/analyzer/checks/):
  the analyzer checks and how to turn one off, with the details of
  [mock return values](https://friendsofmago.github.io/mago-phpunit/analyzer/mock-return-values/),
  [Prophecy calls](https://friendsofmago.github.io/mago-phpunit/analyzer/prophecy-calls/),
  [data providers](https://friendsofmago.github.io/mago-phpunit/analyzer/data-providers/) and
  [coverage](https://friendsofmago.github.io/mago-phpunit/analyzer/coverage/).
- [Linter rules](https://friendsofmago.github.io/mago-phpunit/linter/):
  the PHPUnit rules of Mago's linter, with their fixes.
- [Known limitations](https://friendsofmago.github.io/mago-phpunit/limitations/).
- [Compared with phpstan-phpunit](https://friendsofmago.github.io/mago-phpunit/phpstan-phpunit/).
- [For extension authors](https://friendsofmago.github.io/mago-phpunit/extension-authors/):
  running these checks in another extension's worker.

## Development

`just check-ci` runs every check. See [CONTRIBUTING.md](CONTRIBUTING.md) for the test corpus and
the other checks.

## License

MIT. See [LICENSE](LICENSE).
