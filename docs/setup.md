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
command = ["php", "-d", "xdebug.mode=off", "-d", "pcov.enabled=0", "-d", "opcache.enable_cli=1", "-d", "opcache.file_cache=${MAGO_EXTENSION_CACHE_DIR}", "vendor/friendsofmago/mago-phpunit/resources/worker.php"]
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

The [checks](analyzer/checks.md) and the [linter rules](linter/index.md) are listed with what they
report, and with how to turn one off.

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
