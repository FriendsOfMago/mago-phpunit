<?php

declare(strict_types=1);

namespace MagoPHPUnit\Tests;

use MagoPHPUnit\PHPUnitExtension;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

use function array_diff;
use function array_values;
use function bin2hex;
use function dirname;
use function file_put_contents;
use function implode;
use function is_dir;
use function is_file;
use function mkdir;
use function random_bytes;
use function realpath;
use function rmdir;
use function sort;
use function sys_get_temp_dir;
use function unlink;

#[CoversClass(PHPUnitExtension::class)]
final class DocsTest extends TestCase
{
    /**
     * Every registered linter rule and analyzer diagnostic code is documented in docs/,
     * and no stale `phpunit/*` code appears in docs/.
     */
    public function testEveryCodeIsDocumentedWithoutStaleCodes(): void
    {
        $registered = DocsInventory::registeredCodes(self::root());
        self::assertNotSame([], $registered);

        $documented = DocsInventory::documentedCodes(self::root());

        self::assertSame(
            [],
            array_values(array_diff($registered, $documented)),
            'Document every registered linter rule and analyzer diagnostic code in docs/.',
        );
        self::assertSame(
            [],
            array_values(array_diff($documented, $registered)),
            'Remove stale phpunit/* codes from docs/.',
        );
    }

    /**
     * Every Markdown file under docs/ is listed in zensical.toml nav and llmstxt.sections
     * in the exact same order.
     */
    public function testNavigationAndLlmsSectionsMatchDocsFiles(): void
    {
        $docsFiles = DocsInventory::markdownFiles(self::root());
        $navPages = DocsInventory::tomlSectionPages(self::root(), '/^nav\s*=\s*\[\n.*?^\]$/ms');
        $llmsPages = DocsInventory::tomlSectionPages(
            self::root(),
            '/^\[project\.plugins\.llmstxt\.sections\]\n.*?(?=^\[|\z)/ms',
        );

        self::assertNotSame([], $navPages);
        self::assertSame(
            $navPages,
            $llmsPages,
            'List the nav pages in the exact same order under [project.plugins.llmstxt.sections].',
        );

        $sortedNav = $navPages;
        sort($sortedNav);
        self::assertSame(
            $docsFiles,
            $sortedNav,
            'Every Markdown file under docs/ must match the nav entries in zensical.toml.',
        );
    }

    /**
     * Every internal Markdown link in docs/ points to an existing file and heading anchor.
     */
    public function testInternalMarkdownLinksAreValid(): void
    {
        $docsRoot = realpath(self::root() . '/docs');
        self::assertIsString($docsRoot);

        $broken = DocsMarkdown::brokenLinks($docsRoot, DocsInventory::markdownFiles(self::root()));

        self::assertSame([], $broken, implode("\n", $broken));
    }

    /**
     * Broken internal links whose link text is wrapped in inline code backticks are still caught.
     */
    public function testBrokenLinkWithBacktickedTextIsDetected(): void
    {
        $tempDir = sys_get_temp_dir() . '/mago-phpunit-docs-test-' . bin2hex(random_bytes(8));
        self::assertTrue(mkdir($tempDir, permissions: 0o777, recursive: true));

        $sample = $tempDir . '/sample.md';
        try {
            $written = file_put_contents(
                $sample,
                data: "See [`phpunit/example`](missing.md#bad) and `[ignored](not-a-link.md)`.\n",
            );
            self::assertNotFalse($written);

            $realTempDir = realpath($tempDir);
            self::assertIsString($realTempDir);

            self::assertSame(
                ['sample.md: broken link target `missing.md#bad`.'],
                DocsMarkdown::brokenLinks($realTempDir, ['sample.md']),
            );
        } finally {
            if (is_file($sample)) {
                unlink($sample);
            }

            if (is_dir($tempDir)) {
                rmdir($tempDir);
            }
        }
    }

    /**
     * Returns the repository root directory.
     */
    private static function root(): string
    {
        return dirname(__DIR__, levels: 2);
    }
}
