---
name: problem-report-js-errors
description: The problem report's js_errors section: panel JavaScript error signatures of the period from js_errors.json, cap and more, every field folded again, its card row
module: problem_report
---

## What does the js_errors section hold?
- `pg_problem_report_source_js_errors()` reads `pg_js_error_read()` (`core/panel-js-errors.md`) into `pg_problem_report_js_signatures()` (`includes/fn/problem_report.php`).
- The signatures last seen in the report's period, at most 50 picked by `pg_js_error_pick()` (`core/panel-js-errors.md`: 10 places for the newest faults, the rest the most seen), most seen first (newest among equals); `more` counts the rest; `reports` sums the counts of all of them.
- Each: id (12 hex), kind, message, script, function, line, screen, count, first, last. `count` is since first seen (the file keeps 30 days), not within the period.

## Why is it folded again, when the collector folds?
- So a file written by an older build or by hand cannot carry an address into the report: the message goes through `pg_problem_report_fold_message()`; a script that is not a plain relative name or `(site)` is folded, a host to `<host>` (`problem-report-host-names.md`); the screen is kept only as `name.php` (`pg_js_error_screen()`, query dropped); a function or line of an unexpected shape is emptied. The report's last scrub runs after it as for every section.
- Gate test: `test_problem_report_seeded_js_error_is_clean()` (`tests/problem_report_test.php`): a message, script and screen with a URL, a query string and an e-mail address.

## How does the card show it?
- Row "Panel JavaScript errors" under PHP errors: "N errors of K kinds" (the PHP row's text), "No panel JavaScript error recorded", or "Could not be read". The Updates and maintenance row's fold line still counts PHP errors only.

Related: docs/memory/platform/problem-report-summary.md
