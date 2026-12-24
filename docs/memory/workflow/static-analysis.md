---
name: static-analysis
description: CI's PHPStan level 0 and PHPCompatibility (PHP 7.1+) checks: what they catch, baselines and how they shrink, guarded newer APIs, pinned tools, running them in a session
---

## What runs, and why?
- `bash tools/static_analysis.sh` (two steps of `php-checks.yml`): PHPStan 2.3.1 level 0 over the product tree (`tools/phpstan.neon`, `phpVersion` 7.1-8.6) and PHP_CodeSniffer 4.0.4 with PHPCompatibility 10.0.0-alpha3, `testVersion 7.1-` (`tools/phpcs.xml`). `php -l` alone passes a function PHP 7.1 lacks, a variable never set or a duplicate array key.
- On a worker's pull request both read only the PHP files it changes (`--files=<list>`; `ci-changed-files.md`); without a list, the whole tree.
- Vendored libraries are scanned for their classes, not analysed; `data/` (starter site layouts) is skipped; root `download_assistant.php` and `index.php` are checked.

## What are the baselines?
- Both hold only `submit_order.php`'s `pfpro` calls, frozen (`static-analysis-kept-apis.md`): `tools/phpstan-baseline.neon` "Function pfpro_process not found" (count 2), `tools/phpcs-baseline.json` `pfpro_Removed` and `pfpro_processRemoved` (2 each). The rest of the first baselines (39 PHPStan errors, 200 PHPCompatibility findings) was fixed or marked.
- PHPStan's counts per file and message, phpcs's per file and sniff (`tools/check_php_compat.php` compares). More than the count fails; fewer passes.
- After a fix, `bash tools/static_analysis.sh --generate-baseline` in the same PR shrinks them. Never regenerate to let a new finding through; the baseline diff shows it.
- `reportUnmatchedIgnoredErrors` is off, so an entry of a file that is not analysed fails nothing, and a fix merged without the baseline update stays green.

## What does new code do with a newer API?
- Guard it (`function_exists()`, `defined()`, `PHP_VERSION_ID`) and mark the line, since PHPCompatibility cannot see guards: `// phpcs:ignore PHPCompatibility.FunctionUse.NewFunctions.imageavifFound -- guarded by function_exists()`. PHPStan reads the guard itself. Old APIs kept on purpose: `static-analysis-kept-apis.md`.
- A function that always throws or exits gets `@return never` in its docblock, or PHPStan reports a missing return after a call to it (`pg_webauthn_fail()`).
- "Constant not found" is ignored: constants come from the config at run time.

## And a named function declared inside a function?
- It exists only after the enclosing code ran once, a second run dies with "Cannot redeclare", and PHPStan neither analyses it ("Inner named functions are not supported") nor finds its calls ("Function … not found"). No baseline entry covers one since PR #972, so a new one fails CI. Write a closure (`$row = function (...) { ... };`, or inline in `preg_replace_callback()`) or a top-level function in the file; widget and panel files keep their helpers at top level (`pg_dashboard_agenda_event_row()`, `pg_designer_revision_page_ok()`).

## Why the bootstrap file?
- Some product files include others relative to `pinegrap/`, the working directory at run time. `tools/phpstan-bootstrap.php` puts `pinegrap/` on the include path so PHPStan resolves them while it runs from the repository root, whose relative file names GitHub needs for annotations.

## Where do the tools come from, and what is left out?
- Pinned phars and standards, versions, the excluded sniffs: `static-analysis-tools.md`.

## How long does it take?
- By hand on some files: `bash tools/static_analysis.sh pinegrap/a.php pinegrap/b.php`.
- The whole tree: in CI PHPStan takes about 7.5 minutes and phpcs two (2026-12-23). Its result cache makes a rerun on an unchanged tree take a second.

Related: docs/memory/workflow/sandbox-and-environment.md, docs/memory/workflow/static-analysis-tools.md
