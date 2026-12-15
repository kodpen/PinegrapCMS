---
name: problem-report-host-names
description: The problem report's folding rule for host names: <host> in both choices, how a host is told from a file, version or code name, the shared pattern
module: problem_report
---

## What happens to a host name in a report?
- One rule for both choices, Anonymous and With domain: a host name becomes `<host>` in every report, so the same fault on any site gives one signature. The Hostname of With domain goes only in its header (`problem-report-send.md`).

## How is a host told from a file, a version or a code name?
- `pg_problem_report_host_pattern()`, shared by the fold and the leak check: two or more dot-separated labels (non-ASCII letters too) whose last label is a top-level domain: every two-letter country domain and a list of generic ones (com, net, org, online, shop, app, dev, local, lan, …). An e-mail's domain is left to `<email>`.
- The last label decides, so `feed.class.php`, `jquery.min.js`, `redis.so`, `8.3.6`, `12.50`, `this.form.submit`, `Feed::add()` and `App\Feed` stay. Country domains that are also file extensions or JavaScript names (id, is, at, do, ga, ws, md, so, sh, py, mo) count only after a second level: `mysite.co.id` folds, `e.target.id` stays.

## What else does it reach?
- js_errors: a script from another host (`core/panel-js-errors.md`) is `<host>` too, before the signature's id is made.
- Tests: `test_problem_report_fold_host_names()`, `…_keeps_names_that_are_no_host()`, `…_leaks_host_names()`, `…_host_names_collapse_signatures()` (`tests/problem_report_test.php`).

Related: docs/memory/platform/problem-report-summary.md, docs/memory/platform/problem-report-js-errors.md, docs/memory/platform/problem-report-send.md
