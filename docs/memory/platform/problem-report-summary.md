---
name: problem-report-summary
description: The problem report's summary (SR1 of plans/site-problem-report.md): sources, signatures, folding, the last scrub, the Problem report row under Updates and maintenance with Download JSON; nothing sent
module: problem_report
---

## What does it build?
- `pg_problem_report_build($now)` (`includes/fn/problem_report.php`): a JSON of the last 24 hours (`pg_problem_report_hours()`): `format`, `generated`, `period`, then one section a source. Nothing in the module sends it; consent and the daily send are SR3.
- Sources: `pg_problem_report_sources()`, key => function taking `($since, $now)`: environment, php_errors, slow_screens, stopped_jobs, upgrade, alerts, integrity. A new record (SR4's panel JavaScript counts) is one line there. A source that throws leaves `{"unreadable": true}` and the rest run.

## What does each source read?
- php_errors: the last MB of each `php_errors.log` file written in the period (`pg_ops_read_tail()`, as `error_spike`), into `pg_problem_report_php_signatures()`: at most 50, most frequent first, `more` counts the rest.
- slow_screens: `perf_stats` rows with `area = 'backend'` and slow hits, by script name (`pg_problem_report_screens()`, 20 at most); a label that is not `name.php` is dropped.
- stopped_jobs: job keys from `pg_ops_cron_stalled()`, as the `cron_stalled` alert. alerts: `notifications` rows `action = 'ops'` counted by code, catalogue codes only.
- upgrade: `data/temp/upgrade_last.json` as version, MySQL error number (the four digits a `: ` follows, never a line or a year) and folded message (`pg_problem_report_upgrade()`); the statement is never read into it.
- integrity: `last_local_result` of `hash_reference_state.json`. environment: version, build and `git_ref` (`pg_update_build_read()`), PHP, SAPI, OS, `SELECT VERSION()`, web server product/version, four PHP limits.

## What is a signature?
- level, type, folded message, file relative to the software directory (`<outside>` elsewhere, `pg_problem_report_file()`), function (`pg_problem_report_trace_function()`: for an error the frame after the one at the error's line, for an exception the first frame). `id` is 12 hex of its sha1; up to five line numbers, `count`, `first`, `last` beside it.
- The log entry's `url`, `ip`, `user_id`, `request_id`, `method` and trace are never copied.

## How is a message folded?
- `pg_problem_report_fold_message()`: stack trace cut, the software directory stripped (its files keep relative names), then URLs `<url>`, query strings without a scheme `?<query>`, quoted values `'?'`/`"?"`, e-mail `<email>`, Windows, UNC and Unix paths `<path>` (names may hold non-ASCII letters), IPv4/IPv6 holding a digit `<ip>` (so `Feed::add()` stays), licence keys `<key>`, hex runs of 12+ with a digit and letter-digit runs of 16+ `X`, numbers `N`; 300 characters at most.
- The last check: `pg_problem_report_scrub()` folds again any string where `pg_problem_report_leaks()` finds an e-mail, an IP, a full path, the software directory or a query string. Versions and `git_ref` pass untouched.
- Gate test: `test_problem_report_seeded_log_is_clean()` (`tests/problem_report_test.php`).

## Where is it shown?
- Site Settings › Updates and maintenance › Problem report (`pgset-problem-report`, row after Tools; `pg_maintenance_fold_problem_report()`: the PHP error count and "nothing sent", never attention).
- The card (`pg_problem_report_card_html()`): a purpose line, value rows a section (`pg_problem_report_rows()`), the JSON in a folded sub-row with its size, Download JSON as a `data:` link with `download`, so the file is the JSON shown and no endpoint serves it.
- Built on every opening of the pane: two tail reads and three small queries.

## What is left for later steps?
- SR3: the `config.problem_report` column, the identity choice (anonymous id or Hostname), the daily send, Last sent and Send now, the Privacy centre row. SR4: panel JavaScript errors as one more source line.

Related: docs/memory/plans/site-problem-report.md, docs/memory/core/error-reporting.md, docs/memory/platform/ops-alerts.md
