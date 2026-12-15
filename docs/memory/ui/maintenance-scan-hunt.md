---
name: maintenance-scan-hunt
description: Bug hunt of Site Settings › Maintenance scan (2026-12-15): the PHP error_log line, the daily alert held a day, a schedule lost to Fix the selected; what read clean and what was left
module: maintenance_scan, maintenance_scan_fix, maintenance_scan_pane, ops_alerts
---

## Which area was read?
- `includes/fn/maintenance_scan.php`, `maintenance_scan_fix.php`, `maintenance_scan_pane.php`, `clean_up_tool.php`, `includes/settings/maintenance_scan*.php`, the `api.php` handlers in `includes/panel/security.php`, `maintenance_scan_job.php`, the alert `maintenance_scan` and their tests (plan maintenance-scan, #15399 to #15428).

## What did the hunt fix?
- A PHP `error_log` (software folder, `install/`, web root) made the "Clean Up: N retired items" line. The server writes it again at its next warning, so the line came back after every Clean Up. `pg_maintenance_scan_clean_up_items()` leaves it out, as `data/temp`; Clean Up's own list still deletes it.
- A daily scan's alert was refused the day after an alert: a run is due half an hour early (`PG_MAINTENANCE_SCAN_DUE_EARLY`) on the hourly tick, so two runs come a little under 24 h apart. The code's `window` in `pg_ops_alert_codes()` is 23 h (`pg_ops_alert_window()`).
- Fix the selected saved the row it read before the fixes, so a schedule saved in the dialog while a long fix ran (the table scan has no time limit) was undone. The row is read again under the scan's lock before the fixed lines leave it.
- Tests: `tests/maintenance_scan_test.php`, `maintenance_scan_schedule_test.php`, `maintenance_scan_fix_test.php`.

## What read clean?
- The fix map, merge, sort, counts, group of more than three findings, role view, found_at kept per id, the state defaults and the run's phases and lock, `next_due` (month end, leap year), `due` with a run cut short, new lines and told time.
- The fix plan's refusals, the time budget and `later`, the confirm's effects, the state after a fix, the Clean Up delete and its answer, the ways out and the legacy anchors, the dashboard links.

## What was left?
- The Schedule row says "On · Every day" from the stored choice alone, whether or not `maintenance_scan_job` is switched on in the general job or run by a server task; Scheduled Tasks reports a stopped job.
- Select all in the Problems row also ticks lines the severity filter hides (client side, not opened on a sandbox).
