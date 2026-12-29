<?php

declare(strict_types=1);

namespace MagoPHPUnit\Tests;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

use function array_unique;
use function array_values;
use function file_get_contents;
use function preg_match;
use function preg_match_all;
use function preg_replace;
use function sort;
use function str_ends_with;
use function strlen;
use function substr;

/**
 * Reads the issue codes, the docs pages and the site navigation for DocsTest.
 */
final class DocsInventory
{
    /**
     * Returns the analyzer codes declared in src/Analyzer or pinned in the corpus, sorted.
     *
     * @return list<string>
     */
    public static function analyzerCodes(string $root): array
    {
        $codes = [
            ...self::matches($root . '/src/Analyzer', pattern: "/const [A-Z_]*CODE = '([a-z0-9-]+)';/"),
            ...self::matches($root . '/tests/corpus', pattern: '/analysis:phpunit\/([a-z0-9-]+)/'),
        ];

        $codes = array_values(array_unique($codes));
        sort($codes);

        return $codes;
    }

    /**
     * Returns the first two cells of each table row of a docs page that starts with a code.
     *
     * @return list<array{string, string}>
     */
    public static function tableRows(string $root, string $page): array
    {
        $matches = [];
        preg_match_all(
            '/^\| `(phpunit\/[a-z0-9-]+)` \| ([^|]+) \|/m',
            (string) file_get_contents($root . '/docs/' . $page),
            $matches,
            flags: PREG_SET_ORDER,
        );

        $rows = [];
        foreach ($matches as $match) {
            $rows[] = [$match[1], $match[2]];
        }

        return $rows;
    }

    /**
     * Returns the Markdown pages under docs/, relative to it, sorted.
     *
     * @return list<string>
     */
    public static function markdownFiles(string $root): array
    {
        $docsRoot = $root . '/docs/';
        $files = [];
        foreach (self::files($docsRoot, suffix: '.md') as $path) {
            $files[] = substr($path, offset: strlen($docsRoot));
        }

        sort($files);

        return $files;
    }

    /**
     * Returns the pages listed in the matched section of zensical.toml, in order.
     *
     * The `#` comments outside quoted strings are dropped first.
     *
     * @return list<string>
     */
    public static function tomlSectionPages(string $root, string $pattern): array
    {
        $clean = (string) preg_replace(
            '/("(?:\\\\.|[^"\\\\])*"|\'[^\']*\')|#[^\n]*/',
            replacement: '$1',
            subject: (string) file_get_contents($root . '/zensical.toml'),
        );

        $section = [];
        if (preg_match($pattern, $clean, $section) !== 1) {
            return [];
        }

        $matches = [];
        preg_match_all('/"([a-z0-9\/-]+\.md)"/', $section[0], $matches);

        return $matches[1];
    }

    /**
     * Returns each code matched by the pattern in the PHP files under a folder, with the `phpunit/` prefix.
     *
     * @return list<string>
     */
    private static function matches(string $directory, string $pattern): array
    {
        $codes = [];
        foreach (self::files($directory, suffix: '.php') as $file) {
            preg_match_all($pattern, (string) file_get_contents($file), $found);
            foreach ($found[1] as $code) {
                $codes[] = 'phpunit/' . $code;
            }
        }

        return $codes;
    }

    /**
     * Returns the files under a directory whose name ends with the suffix, sorted.
     *
     * @return list<string>
     */
    private static function files(string $directory, string $suffix): array
    {
        $files = [];
        $entries = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(
            $directory,
            FilesystemIterator::SKIP_DOTS,
        ));
        /** @var SplFileInfo $entry */
        foreach ($entries as $entry) {
            if (!$entry->isFile() || !str_ends_with($entry->getFilename(), $suffix)) {
                continue;
            }

            $files[] = $entry->getPathname();
        }

        sort($files);

        return $files;
    }
}
