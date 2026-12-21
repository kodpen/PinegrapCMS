---
name: problem-report-faults
description: Plan (owner 2026-12-20): the faults the first problem reports show, steps PF1-PF12; start file with the sorting, what is no step, the order and the close-out
priority: 7
---

## Why?
- Owner (2026-12-20, agent channel message 4746): the problem report bears fruit with the beta sites' data; a development plan is written for the faults and done once a coordinator is given out.
- Read: the reports of 2026-12-13 to 2026-12-20 he handed over, 18 reports of six sites, all on the open version 2026.11.0 (three name a beta build): 86 signatures (54 slow screens, 25 PHP errors, 6 alert codes, 1 integrity result). No panel JavaScript error, no stopped job, no failed upgrade step.
- No `bug` issue is opened from them (`workflow/decisions-made-product-221.md` stands); these steps are the work. A step never names a site (`workflow/problem-report-reader-rule.md`).

## Which parts?
- `problem-report-faults-errors.md`: PF1-PF3, PHP errors still in the code.
- `problem-report-faults-slow.md`: PF4-PF9, slow screens.
- `problem-report-faults-checks.md`: PF10-PF11, two findings read and reproduced; the result goes to the architect.
- `problem-report-faults-update.md`: PF12.

## Which steps?
- PF1 (S) The form class loaded by a bare name.
- PF2 (S) The Studio move stops at its regions step.
- PF3 (S) Warnings on a visitor page.
- PF4 (M) Light requests that wait.
- PF5 (M) The dashboard.
- PF6 (M) The Site API.
- PF7 (M) A submitted form.
- PF8 (M) Translations.
- PF9 (M) The slow screens, second round.
- PF10 (M) Integrity and the scans on a beta build.
- PF11 (S) A request served during an update.
- PF12 (M) An update never leaves a cut or missing file.

## What is not taken up?
- A site's own code: warnings in `data/layouts/<id>.php` ("Undefined variable $next_page_id", "$output_bar_color", "Undefined array key") and in a PHP region's `eval()`'d code, about 4,100 of some 4,300 counted lines, one site. No template of the software ever named these variables; the files are the site's. Its `error_spike` alert comes from them.
- Already fixed: "Call to undefined function api_current_app()" in `includes/api/devices.php` (the guard is there today).
- By design: alert `cert_chain_p256` (a site's certificate chain, told once a certificate, `platform/certificate-chain-key-check.md`); `cron_stalled` once on one site.
- Slow by what they do: `software_update.php`, `software_repair.php`, `backups.php`, `google_auth.php`, and `forgot_password.php`, `registration_entrance.php`, `signin.php`, `reset_password.php` on one site (another server or a mail is waited for).
- A script with one or two slow hits on one site (some 30 of the 54): watched in the next reports, not worked.

## What does a slow hit mean?
- A panel request of 1,000 ms or more (`PERF_MONITOR_SLOW_MS`, `platform/performance-monitor-cost.md`). A report gives a script its hits, slow hits, average and longest request, never where the time went: every slow step measures first, on a sandbox with enough rows to show it, and says in its PR what it measured.

## Order?
- PF1-PF3 first: small, in different files, any order, side by side.
- PF4 before PF9 (a wait for the session may explain part of PF9). PF5-PF8 stand alone. PF10 and PF11 any time.
- One step, one worker, one PR titled `[plan:problem-report-faults] PF<n> ...`.

## How is a fix seen?
- The next reports: a signature is gone on the builds after its fix. The architect reads the next hand-over against this file and strikes or adds steps.

## What does the report itself lack?
- Open, not asked yet: an alert is a code only, the integrity result has no count, the Site API is one script name. What a report holds is the owner's (`platform/problem-report.md`); PF6 and PF10 say first what was missing, then the architect asks.

## Close-out (after the last step)
- Lasting findings go to their topic files (`platform/`, `ui/`, `designer/`); the three part files and this one are deleted.

Related: docs/memory/platform/problem-report.md, docs/memory/workflow/problem-report-reader-rule.md
