---
description: Run the PHPUnit checks and linter rules in the worker of another Mago extension.
---

# For extension authors

Another extension, such as a framework's, can run these checks in its own worker by registering
`PHPUnitExtension::plugin()` next to its own analyzer plugins, and `PHPUnitExtension::linterRules()`
next to its own linter rules:

```php
use Mago\Sdk\Extension;
use MagoPHPUnit\PHPUnitExtension;

return new Extension(
    identifier: 'acme/mago-framework',
    name: 'Framework',
    version: '1.0.0',
    linterRules: [new MyRule(), ...PHPUnitExtension::linterRules()],
    analyzerPlugins: [new MyPlugin(), PHPUnitExtension::plugin()],
);
```

`friendsofmago/mago-phpunit` then goes in the `require` section of that extension's
`composer.json`. The issue codes keep their `phpunit/` prefix, so the other pages apply as they
are.

Projects that use that extension then leave out the `phpunit` host from the [setup](setup.md).
