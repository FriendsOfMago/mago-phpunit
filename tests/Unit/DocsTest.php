<?php

declare(strict_types=1);

namespace MagoPHPUnit\Tests;

use MagoPHPUnit\PHPUnitExtension;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

use function array_column;
use function basename;
use function dirname;
use function file_get_contents;
use function is_file;
use function ksort;
use function preg_match;
use function preg_match_all;
use function preg_quote;
use function rtrim;
use function sort;

#[CoversNothing]
final class DocsTest extends TestCase
{
    /**
     * Checks that the table of analyzer checks has one row for each analyzer code.
     */
    public function testCheckTableListsEveryAnalyzerCode(): void
    {
        $listed = array_column(DocsInventory::tableRows(self::root(), page: 'analyzer/checks.md'), column_key: 0);
        sort($listed);

        self::assertSame(DocsInventory::analyzerCodes(self::root()), $listed);
    }

    /**
     * Checks that the table of linter rules has one row for each rule, with its default.
     */
    public function testLinterTableMatchesTheRules(): void
    {
        $listed = [];
        foreach (DocsInventory::tableRows(self::root(), page: 'linter/index.md') as [$code, $default]) {
            self::assertArrayNotHasKey($code, $listed);
            $listed[$code] = $default;
        }

        ksort($listed);

        $rules = [];
        foreach (PHPUnitExtension::linterRules() as $rule) {
            $definition = $rule->getDefinition();
            $rules[$definition->code] = $definition->defaultEnabled ? 'on' : 'off';
        }

        ksort($rules);

        self::assertSame($rules, $listed);
    }

    /**
     * Checks that zensical.toml lists every docs page in its nav and its llms.txt sections, in the same order.
     */
    public function testNavigationAndLlmsSectionsListEveryPage(): void
    {
        $navPages = DocsInventory::tomlSectionPages(self::root(), pattern: '/^nav\s*=\s*\[\n.*?^\]$/ms');
        $llmsPages = DocsInventory::tomlSectionPages(
            self::root(),
            pattern: '/^\[project\.plugins\.llmstxt\.sections\]\n.*?(?=^\[|\z)/ms',
        );

        self::assertNotSame([], $navPages);
        self::assertSame($navPages, $llmsPages);

        sort($navPages);
        self::assertSame(DocsInventory::markdownFiles(self::root()), $navPages);
    }

    /**
     * Checks that each link from the README to the site leads to a docs page.
     */
    public function testReadmeLinksLeadToPages(): void
    {
        $root = self::root();
        self::assertSame(1, preg_match(
            '/^site_url = "([^"]+)"$/m',
            (string) file_get_contents($root . '/zensical.toml'),
            $site,
        ));

        $pattern = '~\]\(' . preg_quote($site[1], delimiter: '~') . '([^)\s#]*)(?:#[^)\s]*)?\)~';
        preg_match_all($pattern, (string) file_get_contents($root . '/README.md'), $links);
        self::assertNotSame([], $links[1]);

        foreach ($links[1] as $path) {
            self::assertMatchesRegularExpression('#^([a-z0-9-]+/)*$#', $path);
            self::assertNotSame('index', basename($path));

            $page = $root . '/docs/' . rtrim($path, characters: '/');
            self::assertTrue(is_file($page . '.md') || is_file($page . '/index.md'), $path);
        }
    }

    /**
     * Returns the root folder of the package.
     */
    private static function root(): string
    {
        return dirname(__DIR__, levels: 2);
    }
}
