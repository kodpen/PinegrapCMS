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

## Which job runs it?
- `maintenance_scan_job.php`, catalogue `maintenance_scan_job` (label "Maintenance scan", heavy lane, hourly, lock 600 s). It took the place of `security_scan_job`: the Security Scan has no clock of its own, so its files are walked once and By hand only stops it too. `security_scan_job.php` only runs the new script, for a server task that still names it.
- A stored dispatch selection naming `security_scan_job` reads as `maintenance_scan_job` (`pg_cron_job_renamed()`, `pg_cron_dispatch_names()`, used by `pg_cron_dispatch_list()` and the Scheduled jobs row).
- A tick: `pg_maintenance_scan_due()` false: `pg_cron_ran()` and end. Else `pg_maintenance_scan_run($budget, true)`; unfinished: `pg_cron_due_again(…, 60)`; busy (Scan now holds it): ran.

## When is a run due?
- `pg_maintenance_scan_next_due()`, pure, site time zone: a day, seven days, or a calendar month after `finished` (January 31 → last day of February); never scanned: at once; manual: never. Due from 30 min before (`PG_MAINTENANCE_SCAN_DUE_EARLY`) so the scan does not creep later each day.
- A run cut short goes on at the next tick, but not under By hand only (Scan now carries it on). A run by hand moves `finished`, so the schedule counts from it; the card's own Scan now (Security Scan only) does not.

## When is the alert sent?
- Code `maintenance_scan` (warning, opens `#pgset-scan`), sent by `pg_maintenance_scan_report()` at the end of a scheduled run only; a run by hand never sends it. Silenced in development mode (`pg_ops_alert_silenced()`), as `integrity` and `security_finding`.
- New lines (`pg_maintenance_scan_new_lines()`): `found_at` after the state's `told` time. High and critical findings are left out: `security_finding` tells each once by its told set `security_alert_told` (`waf/security-scan-card.md`), so nothing is told twice and no second told set exists.
- `told` (`pg_maintenance_scan_told_after()`): the run's end after a run by hand, a scheduled run with nothing new, or a sent alert; kept when the alert was not sent (once-a-day rule, development mode, alerts off), so those lines are told later. A row from before the schedule: `told` = `finished`.
- Text (`pg_maintenance_scan_alert_text()`): one new line by its title, several by their count, then "Open now: N (1 high, 2 warning)." and "Review them under Site Settings > Maintenance scan."; '' with nothing new.

## Why?
- Owner (2026-12-13, `workflow/decisions-made-product-228.md`): daily, weekly, monthly or by hand; "Yalnız tarasın ve bildirsin". Plan maintenance-scan MS5 (#PRNUM).

Tests: `tests/maintenance_scan_schedule_test.php`. Related: `settings-maintenance-scan.md`, `settings-maintenance-scan-pane.md`, `platform/ops-alerts.md`.
