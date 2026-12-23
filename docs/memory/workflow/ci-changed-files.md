---
name: ci-changed-files
description: On a worker's pull request PHPStan, PHP compatibility and the syntax pass read only the PHP files it changes, unit tests run on PHP 8.6 alone; a merge train and a push check everything
---

## What does a worker's pull request check?
- `tools/ci_changed_files.php` (step `scope` of both PHP jobs in `php-checks.yml`) reads the change and says what to check. The unit tests run whole, once, on PHP 8.6.
- PHPStan and PHP compatibility analyse the changed PHP files of the product tree; the rest is only scanned for its names, so a call into an unchanged file is known.
- `php -l` reads every changed PHP file, bundled libraries and `tests/` included, on 8.6 and on 7.1. The 7.1 job runs no unit tests, sets up no Node and builds no bundles.
- A pull request without a PHP file skips the three passes. Both jobs keep their names and end green.

## How is PHPStan kept to some files?
- `--files=<list>` makes a configuration that keeps the full run's paths and leaves the other files out of the analysis only (`excludePaths: analyse`). Never name files on PHPStan's command line: it looks for functions in those first, so `get_file.php`'s copy of `log_activity()` stood for the real one and seven right calls in other changed files were reported.
- A baseline entry of a file that is not analysed fails nothing; `check_php_compat.php --files=` fails when a listed file is missing from the report.

## What runs everything?
- A merge train, a push to `development` or `main` (but `ci-landing-checked.md`), a pull request that changes `tools/` (analyser configuration and baselines live there) or `.github/workflows/php-checks.yml`, and any doubt: a diff that cannot be read, a checkout that is no merge commit, an odd file name.

## What does a pull request no longer see?
- A fault in an unchanged file: a caller of a function the change renamed, removed or gave another argument, an include of a deleted or renamed file. A deleted file is not analysed; a renamed one counts under its new name.
- A unit test that fails only on PHP 7.1.
- The merge train finds both before anything lands. A pull request that lands alone gets the full set on the push to `development`.

## What happens when a train finds one?
- The merging session drops that pull request from the train and names it, with the failing check, to its coordinator. The fix is a job for a new worker on the same branch, never a re-run.
- A worker who renames or removes a function searches its callers, and may run `bash tools/static_analysis.sh` without a list for the full answer.

## Why?
- About 11 GitHub machines run at a time for the whole account, and one push of a pull request took 40 to 53 machine minutes, so trains waited for hours (2026-12-23).

Related: docs/memory/workflow/ci-workflows.md, docs/memory/workflow/static-analysis.md, docs/memory/workflow/docs-only-pr-checks.md
