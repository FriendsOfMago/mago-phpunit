# Contributing

## Checks

`just check-ci` runs every check: Composer validation, formatting, the package's own lint and
analysis, the docblock check, the unit tests and the corpus. CI runs it on PHP 8.1 to 8.5, which
installs each PHPUnit major from 10.5 to 13, and runs `just check-lowest` on the lowest Mago.

`just docblocks` fails on a class, interface, trait, enum, function or method without a docblock
description. Constructors, anonymous classes and test classes don't need one. A unit test without a
`#[CoversClass]` attribute fails, because `phpunit.xml` sets `requireCoverageMetadata` and
`failOnRisky`.

## Corpus

The corpus in `tests/corpus` has a case for each type and check. The cases are written against the
PHPUnit and Prophecy installed by Composer, with `@mago-expect` comments for the expected issues.

- The analyzer cases are in `tests/corpus/src`, grouped in folders by area. The shared fixtures are
  in `tests/corpus/src/fixtures`.
- The linter cases are in `tests/corpus/lint`, in one folder per rule.

`just test-corpus` runs a real worker on a copy of the corpus. `tests/Tools/CorpusPins.php` then
checks that each issue starts on a line covered by its `@mago-expect` comment.

A case for some PHPUnit versions only is marked with one of these lines:

```php
// Corpus: PHPUnit 12 and later.
// Corpus: PHPUnit 11 and earlier.
// Corpus: PHPUnit 13 only.
// Corpus: PHPUnit 13.5 and later.
```

The case is left out on the other versions. A major such as `13` covers each of its minor
versions. A marker above the `namespace` statement applies to the whole file. A marker below it
applies to the next class, interface, trait or enum, and needs a blank line above it.

A linter case can also pin the number of edits of the fix, with one of these lines right above the
`@mago-expect` comment:

```php
// Corpus: reported with 2 edits.
// Corpus: reported without a fix.
```

A marker that's spelled another way or isn't right above a `@mago-expect` comment stops the run.

## Benchmarks

The benchmarks in `codspeed.yml` run Mago with the extension on the corpus:

- `mago analyze` on the whole corpus, and on one file;
- `mago lint` on `src` and `lint`, with every rule of the extension.

They measure the time of the whole command: Composer's wrapper for Mago, Mago's own start and the
PHP worker. The corpus grows with most pull requests, so the numbers of a pull request that adds
cases go up a little.

The CodSpeed workflow runs them on every pull request and on every push to `main`. The changes
against `main` are posted on the pull request by CodSpeed.

`just bench` runs them with the [CodSpeed CLI](https://codspeed.io/docs/cli), which needs
`codspeed auth login` and runs on Ubuntu or Debian. Without an account, time one of the commands
with [hyperfine](https://github.com/sharkdp/hyperfine), such as
`hyperfine -N 'benchmarks/mago.sh analyze --reporting-format count'`.

## Docs

The docs site is built from `docs/` by [Zensical](https://zensical.org), with the settings in
`zensical.toml`. `just docs` serves it on http://127.0.0.1:8000 and reloads on each change.
`just docs-build` builds it into `site/` and fails on a broken link or anchor. Both recipes install
Zensical into `.venv` first, which needs Python 3.

`DocsTest` checks that each analyzer code has a row in the table of `docs/analyzer/checks.md`, that
each linter rule has a row with its default in `docs/linter/index.md`, and that each page is listed
in the nav and the `llms.txt` sections of `zensical.toml`. It also checks that the codes of the
extension are written with their `phpunit/` prefix, that each link from the README to the site leads
to a page, and that the README's intro and setup are the same as on the Overview and Setup pages.

The Docs workflow builds the site on every pull request and release tag. A release tag also deploys
it to GitHub Pages, so the docs on the site are for the release installed by Composer. To deploy a
release again, run the workflow by hand on its tag.
