---
name: problem-report-send
description: Problem report send (SR3a): the choice in config_text problem_report (not a config column), data/problem_report.json, daily pass, Send now, headers by choice, 256 KB cut, each answer
module: problem_report_send
---

## Where is the choice?
- The `config_text` row `problem_report` (`pg_problem_report_mode()`, `pg_problem_report_mode_save()`): none or 0 Off (none: never asked), 1 Anonymous, 2 With domain. No schema step.
- Why not a `config` column? Since 11.0.145 `config` takes no new column (`data/config-table-no-varchar.md`): the rule keeps running sites safe from "Row size too large" on upgrade, and a TINYINT took the row 1 byte past the room `tests/innodb_test.php` keeps. Architect (2026-12-13): the choice is kept in `config_text`, no column (PR #15304).
- Asked at installation (`problem-report-at-install.md`) and under Site Settings › Updates and maintenance › Update Channel (`problem-report-question.md`), saved with the pane's Save (`maintenance.save.php`, the screen's token), roles 0-2 as the screen. A change is logged and, through `pg_problem_report_choice_saved()`, makes the id below.
- Hosted and demo mode (`pg_hosted()`): no choice drawn, nothing saved, nothing sent (`pg_problem_report_allowed()`).

## What is in data/problem_report.json?
- The only state besides the choice (`includes/fn/problem_report_send.php`): `install_id` (32 hex, `random_bytes(16)`), `id_mode`, `last_sent`, `last_try`, `last_result` (sent, refused, waiting, failed), `last_status`, `next_try`, `hold_until`; for Send feedback its own `feedback_id` and `feedback_hold_until`, never the report's (`send-feedback.md`); for the photo search `photos_id`, `photos_busy_until`, `photos_away_until` (`photo-route.md`). Written to a temporary file and renamed.
- A new id when first switched on and whenever the choice moves between Anonymous and With domain; Off keeps it (`pg_problem_report_state_for_mode()`).

## When is it sent?
- `pg_problem_report_daily()` in `job.php`, after the CA store probe: a tick reads the file and goes on only when `next_try` and `hold_until` are past, then reads the choice. `next_try` is written before the call, so two runs in one minute send once. A state file that cannot be written (the id or `next_try`) sends nothing: result `no_state`, Send now says "Nothing was sent: data/problem_report.json cannot be written."; before, every tick sent again under a new id.
- Send now (`data-pg-tool="problem_report_send"`, panel action in `includes/panel/system.php`, roles 0-2, token) sends at once unless a 429 wait holds; the pane is redrawn with its Last sent line, as the Tools buttons do.
- Never in a visitor's request; an error never reaches a page.

## What goes out?
- `POST pg_vendor_api_url('/reports')`, the report as one JSON line, `User-Agent: Pinegrap/<version>`, `X-Pinegrap-Install`; With domain adds `X-Pinegrap-Site`. Built by `pg_problem_report_request_options()`, not `pg_vendor_api_options()`, which adds site and environment to every call: an anonymous send carries no site, env, Authorization or cookie.
- Over 256 KB (`pg_problem_report_fit()`): one signature at a time leaves the longest `signatures` list, the least seen first, and its `more` counts it; a report that cannot fit is not sent.

## What does each answer do?
- `pg_problem_report_after_answer()`: 202 sent, Last sent written. 400/413/422 refused, not tried again. 429 `hold_until` = Retry-After (seconds or a date; a day when absent, 30 days at most), Send now included. 403, 5xx, any other, no answer: failed. Every case: `next_try` a day on.
- The card's Last sent line says refused, the wait, or that the last try failed.

## How is it tested?
- `tests/problem_report_send_test.php` with a stand-in transport. The live intake answered 202 to one anonymous and one With domain send on 2026-12-13 (`problem-report-send-check.md`).

Related: docs/memory/platform/problem-report-question.md, docs/memory/platform/problem-report-summary.md, docs/memory/platform/problem-report.md, docs/memory/platform/vendor-api-client.md
