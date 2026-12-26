---
name: settings-maintenance-scan-schedule
description: Maintenance scan schedule: the Schedule row and its save, maintenance_scan_job (took security_scan_job's place), when a run is due, the operations alert maintenance_scan told once, "No scheduled scan"
module: maintenance_scan, maintenance_scan_pane
---

## What does the Schedule row do?
- Last row of Site Settings › Maintenance scan (`pgset-scan-schedule`, `pg_maintenance_scan_schedule_html()`): a `.pg-seg` of radios `maintenance_scan_schedule` (Daily, Weekly, Monthly, By hand only), one help line. The dialog's Save writes it (`includes/settings/maintenance_scan.save.php`) into `schedule` of the `config_text` row `maintenance_scan`; no schema. Default daily, so an updated site keeps its daily scan.
- Closed (`pg_maintenance_scan_fold_schedule()`): teal tile and pill "On", "Every day · scans and reports, fixes nothing by itself"; weekly names the weekday and monthly the day of the next run; By hand only: amber tile, amber pill "Off".
- With Operations alerts off (`pg_ops_alerts_enabled()`): "Alerts are off: nobody is told." and the quiet "Open Operations alerts" (opens `pgset-alerts` in the dialog).
- By hand only adds "No scheduled scan" to the head's line and to the dashboard Firewall card's Security Scan line (`pg_dashboard_v2_firewall_scan()`), not while a scan runs.

## What does the row say when nothing runs the job?
- The row reads its own choice and the "Maintenance scan" job (`pg_cron_job_standing()`, `fn/cron.php`), so it never says "On · Every day" on a site where nothing scans: an updated or new site keeps the choice daily while the job's switch is off. No stored value changes and neither switch turns the other.

## Which job runs it?
- `maintenance_scan_job.php`, catalogue `maintenance_scan_job` (label "Maintenance scan", heavy lane, hourly, lock 600 s). It took the place of `security_scan_job`: the Security Scan has no clock of its own, so its files are walked once and By hand only stops it too. `security_scan_job.php` only runs the new script, for a server task that still names it.
- A stored dispatch selection naming `security_scan_job` reads as `maintenance_scan_job` (`pg_cron_job_renamed()`, `pg_cron_dispatch_names()`, used by `pg_cron_dispatch_list()` and the Scheduled jobs row).
- A tick: `pg_maintenance_scan_due()` false: `pg_cron_ran()` and end. Else `pg_maintenance_scan_run($budget, true)`; unfinished: `pg_cron_due_again(…, 60)`; busy (Scan now holds it): ran.

## When is a run due?
- `pg_maintenance_scan_next_due()`, pure, site time zone: a day, seven days, or a calendar month after `finished` (January 31 → last day of February); never scanned: at once; manual: never. Due from 30 min before (`PG_MAINTENANCE_SCAN_DUE_EARLY`) so the scan does not creep later each day.
- A run cut short goes on at the next tick, but not under By hand only (Scan now carries it on). A run by hand moves `finished`, so the schedule counts from it; the card's own Scan now (Security Scan only) does not.

## When is the alert sent?
- At the end of a scheduled run with lines new since `told`, by the operations alert `maintenance_scan`; which lines count as new, which are never told, and how `told` moves: `settings-maintenance-scan-alert.md` (#17141, issue #17140).

## Why?
- Owner (2026-12-13, `workflow/decisions-made-product-228.md`): daily, weekly, monthly or by hand; "Yalnız tarasın ve bildirsin". Plan maintenance-scan MS5 (#15424).

Tests: `tests/maintenance_scan_schedule_test.php`. Related: `settings-maintenance-scan-alert.md`, `settings-maintenance-scan.md`, `settings-maintenance-scan-pane.md`, `platform/ops-alerts.md`.
