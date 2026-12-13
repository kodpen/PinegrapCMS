---
name: problem-report-send-check
description: The problem report's first end-to-end send to the live intake (2026-12-13, intake v0.3.0): what the intake asks, the answers seen, what is still unseen
module: problem_report_send
---

## What does the live intake ask?
- `POST https://api.kodpen.com/v1/reports`, live since 2026-12-13 05:16, intake version v0.3.0 (build 2f932e1), as the owner passed it on that day.
- No key. `X-Pinegrap-Install` must be 32 lowercase hex; the body is `format` 1. A successful send answers 202.
- At most 5 reports per installation id a day; a check on a sandbox sends no more than it needs, since each report also shows in Kodpen's panel.

## Does the site's send match it?
- Yes, with no code change: the id is `bin2hex(random_bytes(16))` (lowercase) and the state file keeps only an id matching `[0-9a-f]{32}`, so nothing upper-cases it; `pg_problem_report_build()` writes `format` 1; the URL is `pg_vendor_api_url('/reports')`; the answers are read as `problem-report-send.md` says.

## What was seen end to end?
- 2026-12-13, sandbox, Site Settings › Updates and maintenance: the switch on under Update Channel, then Send now on the Problem report card (PR #15358).
- Anonymous: answer 202, the card said "Report sent.", Last sent written, `last_status` 202, `next_try` a day on.
- With domain: the choice change made a new installation id; answer 202, Last sent written.
- Two reports in all; the card was clean at 1440 and 390 px, light and dark, with no console error.

## What is still unseen?
- A live 429 (its Retry-After) and a live 400/413/422: not provoked, to keep within the 5 a day; they stay covered by the stand-in tests in `tests/problem_report_send_test.php`.
- The daily pass from `job.php` on a real cron: the sandbox ran no scheduled jobs.

Related: docs/memory/platform/problem-report-send.md, docs/memory/platform/problem-report-summary.md, docs/memory/platform/vendor-api-client.md
