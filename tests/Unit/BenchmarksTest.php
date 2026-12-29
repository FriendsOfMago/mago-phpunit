<?php

declare(strict_types=1);

namespace MagoPHPUnit\Tests;

use MagoPHPUnit\PHPUnitExtension;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

use function array_map;
use function explode;
use function file_get_contents;
use function preg_match;
use function sort;

#[CoversClass(PHPUnitExtension::class)]
final class BenchmarksTest extends TestCase
{
    /**
     * Checks that the lint benchmark in codspeed.yml turns on every linter rule of the extension.
     */
    public function testLintBenchmarkHasEveryRule(): void
    {
        $config = file_get_contents(__DIR__ . '/../../codspeed.yml');
        self::assertIsString($config);
        $matches = [];
        self::assertSame(1, preg_match('/ lint --only (\S+)/', $config, $matches));

        $listed = explode(',', $matches[1]);
        sort($listed);
        $codes = array_map(static fn($rule): string => $rule->getDefinition()->code, PHPUnitExtension::linterRules());
        sort($codes);

        self::assertSame($codes, $listed);
    }
}
