---
name: system-status-hunt
description: Bug hunt of the System Status gauge, its chips and the checks behind them (2026-12-17): SSL read in a scheduled run, switched-off jobs read Off, what read clean, what was left
module: system_status
---

## What was fixed?
- SSL Status read the current request (`check_if_request_is_secure()`). The scheduled Maintenance scan (`maintenance_scan_job.php`, run by the general job on the command line) recomputes the checks after `pg_system_status_forget()`: no HTTPS request there, so the card showed "SSL is not active" in red, the gauge flared red (a failed security check) and the score lost 12 shares for ten minutes after each scan, and the scan recorded it as a problem line.
- Now `pg_ssl_status_reading()`: a request over HTTPS is the answer; a scheduled run (`pg_cron_is_background_run()`) reads `URL_SCHEME`, the scheme Secure Mode serves. `check_ssl_status()` gives the launch journey the same answer.
- A scheduled run no longer writes `data/temp/system_status_cache.json`: readings that depend on the request (WebP's "reached through a CDN", `pg_image_behind_proxy($_SERVER)`) were cached green for every reader. It uses its own answer; the next page draw writes the cache.
- Scheduled Tasks listed a job switched off (its own setting, `pg_cron_inactive_jobs()`, or not selected for the general job) as stopped once its last finish passed `stale_after`: red chip, "1 stopped", score charged. `pg_system_status_cron_state()` reads it `off` when `pg_ops_cron_expected()` is false, as the alert does: an info row with the word "Off" and its last run. Tests: `tests/system_status_background_test.php`.

## What read clean?
- `pg_system_status_order()` (stable by position), `pg_health_gauge_band()`, `pg_system_status_security_problem()`, the chips' escaping, popovers are plain text (no `html`), the Repair Software and Backup Manager links gated by role, every other chip target opens for roles 0 to 2 (settings screens, `database_engine.php`, `api_settings.php`, `software_update.php` are manager-gated; ERP settings lets role < 3 in).
- `pg_health_flow.js`: one animation loop, a removed dial is pruned each frame, the observers are shared; no timer leaks. The off-screen pause observer is replaced on each draw.
- Score: see "What does a chip's colour cost?" below.

## What does a chip's colour cost?
- Architect (2026-12-20, agent channel message 4542): a grey chip costs nothing. Red takes the whole weight, amber half (or the finer 0.3 of "barely worth mentioning"), grey and green nothing.
- One place: `pg_system_status_cost_share($color, $fine = null)` in `includes/fn/system_status.php`; every `$score -=` of `get_system_status_checks()` reads it from the chip's colour. Last Backup takes colour, message and share from `pg_system_status_backup_reading()`.
- Before (#17033): Directory File Integrity in development mode (grey) charged half its weight, and a missing backup with automatic backup off (grey) half the Last Backup weight; the gauge dropped with no amber or red chip to explain it.
- Tests: `tests/system_status_grey_cost_test.php` (grey ⇒ 0 for both, every charge through the helper).

## What was left?
- `pg_health_gauge_flow_script()`: if the bundle fails to load, `window.pgHealthFlowWait` stays set and a later redraw does not try again; the gauge keeps its still SVG.
- The new dashboard's card was opened on a sandbox at 1440 and 390 px, light and dark, with the Tasks chip open; widget 2 was not opened.
