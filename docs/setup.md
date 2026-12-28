---
description: Install the PHPUnit extension for Mago and add its worker to mago.toml.
---

# Setup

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
command = ["php", "-d", "xdebug.mode=off", "-d", "pcov.enabled=0", "vendor/friendsofmago/mago-phpunit/resources/worker.php"]
```

Check these settings too:

- The tests must be in `[source] paths`, and `vendor` must be in `[source] includes`, as set by
  `mago init`. The PHPUnit and Prophecy classes are read from `vendor`.
- If `[linter]` has `integrations = ["phpunit"]`, remove `"phpunit"` from that list. Otherwise the
  same code is reported twice, once by Mago's built-in rules and once by the extension's
  [linter rules](linter/index.md).
- If the project uses a framework's Mago extension that already includes these checks, leave out
  the `[extension-hosts.phpunit]` block. Mago stops with an error when the same checks are
  registered by two extensions.

Run `vendor/bin/mago extension validate` from the project root. If you see
`Unsupported analyzer protocol version`, check which Mago binary your editor or CI runs.
Mago 1.72 introduced analyzer protocol 2.5. Use the project's `vendor/bin/mago` so the CLI
and the worker SDK come from the same Composer installation.

Run `vendor/bin/mago extension list` to see the registered rules, then
`vendor/bin/mago analyze` and `vendor/bin/mago lint` as usual.

The worker path is relative to the project root. The `-d` options turn off Xdebug and pcov in the
worker, since both slow it down. PHP ignores each option when Xdebug or pcov isn't installed.

The [checks](analyzer/checks.md) and the [linter rules](linter/index.md) are listed with what they
report, and with how to turn one off.
