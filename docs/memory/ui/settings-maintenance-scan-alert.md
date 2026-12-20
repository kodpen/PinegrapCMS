---
name: settings-maintenance-scan-alert
description: Maintenance scan alert maintenance_scan: when sent, which lines are new, a line back within 30 days is not, checks it never tells (Software Update, facts with their own alert), told, text
module: maintenance_scan
---

## When is the alert sent?
- Code `maintenance_scan` (warning, opens `#pgset-scan`), sent by `pg_maintenance_scan_report()` at the end of a scheduled run only; a run by hand never sends it. Silenced in development mode (`pg_ops_alert_silenced()`), as `integrity` and `security_finding`.

## Which lines are new?
- `pg_maintenance_scan_new_lines()`: `found_at` after the state's `told` time. High and critical findings are left out: `security_finding` tells each once by its told set `security_alert_told` (`waf/security-scan-card.md`), so nothing is told twice and no second told set exists.

## Which lines does it never tell?
- `pg_maintenance_scan_untold_ids()`, pure: `check:Software Update` (comes and goes at every release), `check:Operations Alerts` (only the record of alerts sent).
- And the checks whose fact has its own alert code: Last Backup (`backup_stale`), Scheduled Tasks (`cron_stalled`), Object Storage (`storage_unreachable`), Directory File Integrity (`integrity`), SSL Status (`cert_expiring`), Webhooks (`webhook_failing`).
- They stay on the list and in its counts. With only such lines new, nothing is sent and `told` moves as for a run with nothing new (#17141, issue #17140).

## Is a line that comes back new?
- No: the state's `seen` (id => last seen, `pg_maintenance_scan_last_seen()`, pruned at each run) keeps a line's first sighting in `found_at` for 30 days (`PG_MAINTENANCE_SCAN_REMEMBER`) after the scan last saw it; back within them it has its old `found_at`, after them it is new.
- A row from before `seen`: its `found_at` ids count as seen at `finished`.
- Fixed the alert mailed again at each release and for a job late at one scan (#17141, issue #17140).

## How does `told` move?
- `pg_maintenance_scan_told_after()`: the run's end after a run by hand, a scheduled run with nothing new, or a sent alert; kept when not sent (the code's 23 h rule, development mode, alerts off), so those lines are told later. A row from before the schedule: `told` = `finished`.

## What does it say?
- `pg_maintenance_scan_alert_text()`: one new line by its title, several by their count, then "Open now: N (1 high, 2 warning)." and "Review them under Site Settings > Maintenance scan."; '' with nothing new.

Tests: `tests/maintenance_scan_schedule_test.php`. Related: `settings-maintenance-scan-schedule.md`, `platform/ops-alerts.md`.
