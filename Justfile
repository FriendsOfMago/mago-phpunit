set dotenv-load := false

# Set MAGO=/path/to/mago to run the checks against a different binary, such
# as a local build.
mago := env_var_or_default("MAGO", "vendor/bin/mago")

# The Zensical version that builds the docs site.
zensical := "0.1.1"

validate:
    composer validate --strict --no-check-publish

# Check the CLI and the worker SDK together before running the corpus.
validate-worker:
    {{mago}} --workspace tests/corpus extension validate

test:
    vendor/bin/phpunit --configuration phpunit.xml

lint:
    {{mago}} --config mago.toml lint

analyze:
    {{mago}} --config mago.toml analyze

format:
    {{mago}} --config mago.toml format
    {{mago}} --workspace tests/corpus format

format-check:
    {{mago}} --config mago.toml format --check
    {{mago}} --workspace tests/corpus format --check

# Starts a real worker on a copy of tests/corpus and checks that each issue
# has a `@mago-expect` pragma right above it, and each pragma its issues. See
# tests/Tools/CorpusPins.php: Mago itself lets a pragma in a function body
# take any later issue of its code, and runs the cases written for a newer
# PHPUnit than the installed one.
test-corpus:
    php tests/Tools/CorpusPins.php {{mago}}

# Checks that every class-like, function and method has a docblock with a
# description. Constructors, anonymous classes and test classes are exempt.
# Mago's linter doesn't have a rule for this.
docblocks:
    php tests/Tools/MissingDocblocks.php src tests/Unit tests/Tools resources

# Runs the benchmarks in codspeed.yml with the CodSpeed CLI
# (https://codspeed.io/docs/cli) and uploads the results.
bench:
    codspeed run -m walltime

# Serves the docs site with live reload on http://127.0.0.1:8000.
docs: docs-env
    .venv/bin/zensical serve

# Builds the docs site into site/ and fails on a broken link or anchor.
docs-build: docs-env
    .venv/bin/zensical build --strict

# Installs the pinned Zensical into .venv, and again when the pin changes.
docs-env:
    test "$(.venv/bin/zensical --version 2>/dev/null)" = "{{zensical}}" || (python3 -m venv .venv && .venv/bin/pip install --quiet "zensical=={{zensical}}")

# Everything CI runs.
check-ci: validate validate-worker format-check lint analyze docblocks test test-corpus

# The checks for the lowest supported Mago version. The format and lint
# checks are left out. Format and lint results can differ with an older
# Mago version.
check-lowest: validate validate-worker analyze test test-corpus
