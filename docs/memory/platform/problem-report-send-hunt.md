---
name: problem-report-send-hunt
description: Bug hunt of the problem report's send, its question under Update Channel and Send now (2026-12-15): what was fixed, what read clean, what was left
module: problem_report_send
---

## What was hunted?
- `includes/fn/problem_report_send.php` (choice, question, state file, body, fit, request, answers, daily pass, card's send part), the `job.php` call, the panel action `problem_report_send` in `includes/panel/system.php`, the question's save in `includes/settings/maintenance.save.php`, the Privacy centre row, the Send now button's client handler (`pg_health_job()`), and how `vendor_feedback.php` shares the state file.

## What was fixed?
- A state file that could not be written (the id or `next_try`) still sent: every general job tick sent again, each time under a new id. Now nothing is sent and the result is `no_state` (`problem-report-send.md`).

## What read clean?
- The choice's values and their save (marker, unticked switch, hosted and demo mode, the log line), the opening values of the question, the id rules on a change of identity, the state file's normalising and rename.
- The request's headers by choice, the 256 KB fit (least seen first, `more` counted), Retry-After as seconds or a date, each answer's state, the hold for Send now, the daily pass's due check, the card's Last sent line and Send now's answers, the role and token of the panel action.

## What was left?
- The daily pass runs from crontab, so the report's `environment` says `php_sapi` cli, no `web_server`, and the command line's PHP limits, while the card (built in the panel) shows the web server's. Which environment a cron-sent report should carry is a product question, not decided here.

Related: docs/memory/platform/problem-report-send.md, docs/memory/platform/problem-report-question.md, docs/memory/platform/problem-report.md
