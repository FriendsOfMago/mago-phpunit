<?php

declare(strict_types=1);

namespace MagoPHPUnit\Tests;

use MagoPHPUnit\PHPUnitExtension;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

use function array_column;
use function array_map;
use function basename;
use function dirname;
use function file_get_contents;
use function is_file;
use function ksort;
use function preg_match;
use function preg_match_all;
use function preg_quote;
use function preg_replace;
use function rtrim;
use function sort;
use function substr;
use function trim;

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
        $site = [];
        self::assertSame(1, preg_match(
            '/^site_url = "([^"]+)"$/m',
            (string) file_get_contents($root . '/zensical.toml'),
            $site,
        ));

        $pattern = '~\]\(' . preg_quote($site[1], delimiter: '~') . '([^)\s#]*)(?:#[^)\s]*)?\)~';
        $links = [];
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
     * Checks that the README's intro and setup are the same as on the Overview and Setup pages.
     */
    public function testReadmeHasTheSameIntroAndSetupAsTheSite(): void
    {
        $readme = self::plain((string) file_get_contents(self::root() . '/README.md'));

        self::assertStringContainsString(self::pageBody('index.md'), $readme);
        $setup = [];
        self::assertSame(1, preg_match('/ ## Setup (.*?) ## /', $readme, $setup));
        self::assertSame(self::pageBody('setup.md'), $setup[1]);
    }

    /**
     * Checks that each analyzer code of the extension is written with its `phpunit/` prefix in the docs and the README.
     *
     * The linter codes aren't checked. Mago's built-in rules have the same names without the prefix.
     */
    public function testAnalyzerCodesHaveTheirPrefix(): void
    {
        $codes = DocsInventory::analyzerCodes(self::root());
        $files = array_map(
            static fn(string $page): string => 'docs/' . $page,
            DocsInventory::markdownFiles(self::root()),
        );
        $files[] = 'README.md';
        foreach ($files as $file) {
            $text = (string) file_get_contents(self::root() . '/' . $file);
            foreach ($codes as $code) {
                $name = preg_quote(substr($code, offset: 8), delimiter: '/');
                self::assertSame(
                    0,
                    preg_match("/`{$name}`|\"{$name}\"|analysis:{$name}\\b/", $text),
                    "{$file} has {$name} without the prefix.",
                );
            }
        }
    }

    /**
     * Returns the text of a docs page after its title, up to its first section, as plain text.
     */
    private static function pageBody(string $page): string
    {
        $text = (string) file_get_contents(self::root() . '/docs/' . $page);
        $body = [];
        self::assertSame(1, preg_match('/^# .*?\n(.*?)(?:\n## |\z)/ms', $text, $body));

        return self::plain($body[1]);
    }

    /**
     * Returns Markdown without link targets and with one space for each run of whitespace.
     */
    private static function plain(string $markdown): string
    {
        $text = (string) preg_replace('/\]\([^)]*\)/', replacement: ']', subject: $markdown);

        return trim((string) preg_replace('/\s+/', replacement: ' ', subject: $text));
    }

    /**
     * Returns the root folder of the package.
     */
    private static function root(): string
    {
        return dirname(__DIR__, levels: 2);
    }
}
