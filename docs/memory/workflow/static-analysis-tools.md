---
name: static-analysis-tools
description: Where tools/static_analysis.sh gets PHPStan, PHP_CodeSniffer and PHPCompatibility, what a version change takes, and which PHPCompatibility sniff tools/phpcs.xml leaves out
---

## Which PHPCompatibility, and why that one?
- 10.0.0-alpha3 (commit `e426e809`, 2026-11-17), with PHPCSUtils 1.2.3 and PHP_CodeSniffer 4.0.4. It is the first release with PHP 8.6's deprecations: functions, constants, `return` in `finally`, a value returned from `__construct()`, `is_a()` with a string, reserved names. alpha2 knew up to 8.5.

## Where do the tools come from?
- Nothing enters the product or a Composer file. The script downloads the pinned phars (SHA-256 checked) and fetches both standards by commit into `$RUNNER_TEMP/pinegrap-analysis` in CI, `~/.cache/pinegrap-analysis` elsewhere (`PG_ANALYSIS_TOOLS` overrides). A cloud session reaches GitHub releases and git; Packagist is blocked there.
- Each phar has a second source (the tag's raw file, phars.phpcodesniffer.com): GitHub release 504s outlasted retries (2026-11-08).
- A version change edits the pins in the script and regenerates both baselines in the same PR. PHPCS 4 refuses a ruleset that excludes a sniff its standard lacks.

## What does the ruleset leave out?
- `PHPCompatibility.ParameterValues.NewTrimCharactersDefault` (since alpha3): PHP 8.6 adds the form feed to what `trim()`/`ltrim()`/`rtrim()` strip by default, and the sniff flagged about 7,800 calls without `$characters`. Stripping a form feed from input is harmless here, so it is no finding.

Related: docs/memory/workflow/static-analysis.md
