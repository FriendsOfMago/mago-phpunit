<?php

declare(strict_types=1);

namespace MagoPHPUnit\Tests;

use FilesystemIterator;
use MagoPHPUnit\PHPUnitExtension;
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
 * Collects extension rule codes, analyzer diagnostic codes, and documentation page lists.
 *
 * @mago-expect lint:kan-defect
 */
final class DocsInventory
{
    /**
     * Returns all registered linter rule codes and analyzer diagnostic codes, sorted.
     *
     * @return list<string>
     */
    public static function registeredCodes(string $root): array
    {
        $codes = [];
        foreach (PHPUnitExtension::create()->linterRules as $rule) {
            $codes[] = $rule->getDefinition()->code;
        }

        foreach (self::filesWithExtension($root . '/src/Analyzer', '.php') as $file) {
            $matches = [];
            preg_match_all(
                "/public const [A-Z_]*CODE\s*=\s*'([a-z0-9-]+)';/",
                (string) file_get_contents($file),
                $matches,
            );
            foreach ($matches[1] as $code) {
                $codes[] = 'phpunit/' . $code;
            }
        }

        $codes = array_values(array_unique($codes));
        sort($codes);

        return $codes;
    }

    /**
     * Returns all distinct `phpunit/*` codes referenced across docs/, sorted.
     *
     * @return list<string>
     */
    public static function documentedCodes(string $root): array
    {
        $docsRoot = $root . '/docs/';
        $codes = [];
        foreach (self::markdownFiles($root) as $relative) {
            $matches = [];
            preg_match_all(
                '/(?<![a-z0-9_\/-])phpunit\/[a-z0-9-]+(?![a-z0-9_\/-])/',
                (string) file_get_contents($docsRoot . $relative),
                $matches,
            );
            foreach ($matches[0] as $code) {
                $codes[] = $code;
            }
        }

        $codes = array_values(array_unique($codes));
        sort($codes);

        return $codes;
    }

    /**
     * Returns all Markdown page paths relative to docs/, sorted.
     *
     * @return list<string>
     */
    public static function markdownFiles(string $root): array
    {
        $docsRoot = $root . '/docs/';
        $files = [];
        foreach (self::filesWithExtension($docsRoot, '.md') as $path) {
            $files[] = substr($path, offset: strlen($docsRoot));
        }

        sort($files);

        return $files;
    }

    /**
     * Returns page paths listed inside the matched section of zensical.toml, in order.
     *
     * Strips TOML `#` comments outside quoted strings before scanning.
     *
     * @return list<string>
     */
    public static function tomlSectionPages(string $root, string $pattern): array
    {
        $raw = (string) file_get_contents($root . '/zensical.toml');
        $clean = (string) preg_replace(
            '/("(?:\\\\.|[^"\\\\])*"|\'[^\']*\')|#[^\n]*/',
            replacement: '$1',
            subject: $raw,
        );

        $section = [];
        if (preg_match($pattern, $clean, $section) !== 1) {
            return [];
        }

        $matches = [];
        preg_match_all('/"([a-z0-9\/-]+\.md)"/', $section[0], $matches);

        return array_values($matches[1]);
    }

    /**
     * Lists all files under a directory whose filename ends with the given suffix.
     *
     * @return list<string>
     */
    private static function filesWithExtension(string $directory, string $suffix): array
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
