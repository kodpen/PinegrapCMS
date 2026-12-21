---
name: problem-report-first-reading
description: The first problem reports read as a whole (beta sites, 2026-12-13 to 2026-12-20): how their signatures were sorted, what was not worked and why, where each fix is written, what a report still lacks
---

## What was read?
- 18 reports of six sites, 2026-12-13 to 2026-12-20, all on 2026.11.0 (three on a beta build): 86 signatures, 54 slow screens, 25 PHP errors, 6 alert codes, 1 integrity result. No panel JavaScript error, stopped job or failed upgrade step.
- The owner handed them over in the agent channel (2026-12-20); the architect sorted them into one plan of steps, landed 2026-12-21. No `bug` issue was opened (`workflow/problem-report-reader-rule.md`).

## What does a slow hit mean in a report?
- A panel request at or over `PERF_MONITOR_SLOW_MS` (`performance-monitor-cost.md`). A report gives a script its hits, slow hits, average and longest request, never where the time went: each slow screen was measured on a sandbox with enough rows before anything was changed.

## What was not worked, and why?
- A site's own code: warnings in `data/layouts/<id>.php` and in a PHP region's `eval()`'d code, about 4,100 of some 4,300 counted lines on one site, with the `error_spike` alert they raise. No template of the software names those variables.
- Already fixed when read: "Call to undefined function api_current_app()" in `includes/api/devices.php`.
- By design: alert `cert_chain_p256` (`certificate-chain-key-check.md`); one `cron_stalled`.
- Slow by what they do (another server or a mail is waited for): `software_update.php`, `software_repair.php`, `backups.php`, `google_auth.php`, `forgot_password.php`, `registration_entrance.php`, `signin.php`, `reset_password.php`.
- A script with one or two slow hits on one site (some 30 of the 54): watched in the next reports. `manifest.php` and `manifest_icon.php` too: they open no session, the cause could not be seen (`session-lock-light-requests.md`).

## Where is each fix written?
- Errors: the form class include (`core/functions-php-split-rules.md`, #17222), the Studio move's regions step (`designer/legacy-to-designer-run-loading.md`, #17231), visitor page warnings (`front-visitor-missing-keys.md`, #17232).
- Light requests waiting on the session lock: `session-lock-light-requests.md` (#17234).
- Slow screens: dashboard `ui/dashboard-first-paint-cost.md` (#17254), Site API `api/site-api-request-cost.md` (#17239), submitted form `designer/record-page-lookup-cost.md` (#17241), Translations `ui/translations-screen-speed.md` (#17238).
- Second round: `page_view.php` `visitors/page-view-beacon-session-wait.md` (#17289), Settings `ui/settings-pane-cost.md` (#17298), Workspace `workspace/workspace-screen-load-cost.md` (#17295), share card `share-card-draw-cost.md` (#17302), design editor `designer/editor-open-server-cost.md` (#17300).
- Integrity and scans on a beta build: `integrity-beta-build-update.md` (#17242). Requests during an update: `update-replace-window.md` (#17237, closed by #17277).
- What was slow on Settings with an agent or a server in a pane, and what is left: `ui/settings-pane-later-parts.md`.

## How is a fix seen?
- In the next reports: a signature is gone on the builds after its fix. The architect reads the next hand-over against this file and opens steps for what is still there.
- A build with #17277 that still logs fatals inside an update's replace brings back the question of holding requests (`update-replace-window.md`).

## What does a report still lack?
- An alert is a code only; the integrity result has no count or paths (`integrity-beta-build-update.md` names what would have answered it); the Site API is one script name (`api/site-api-request-cost.md` names a label per route). Not asked yet: what a report holds is the owner's (`problem-report.md`).

Related: docs/memory/platform/problem-report.md, docs/memory/workflow/problem-report-reader-rule.md, docs/memory/ui/settings-pane-cost.md
