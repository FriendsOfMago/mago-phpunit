# For extension authors

Another extension, such as a framework's, can run these checks in its own worker by registering
`PHPUnitExtension::plugin()` next to its own analyzer plugins, and `PHPUnitExtension::linterRules()`
next to its own linter rules:

```php
use MagoPHPUnit\PHPUnitExtension;

$plugins = [new MyPlugin(), PHPUnitExtension::plugin()];
$rules = [new MyRule(), ...PHPUnitExtension::linterRules()];
```

Projects that use that extension then leave out the `phpunit` host from the [setup](install.md).
