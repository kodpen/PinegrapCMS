---
name: backup-age-rule
description: When a backup's age is a problem - pg_backup_age_state() (none fail, over a month warn, else pass) and its readers: System Status tile, ops alert, greeting, API, agents
module: backup
---

## What is the rule?
- `pg_backup_age_state($newest, $now)` in `includes/fn/backup.php`: `$newest` from `pg_backup_newest()` (the folder, never `config.last_software_auto_backup`).
- A folder counts only with its `sql.sql`, at that file's time (`pg_backup_taken_time()`); an automatic archive at its own time. Before #9128 every sub-folder counted at the folder's own time, which a write probe or the download archive moves: "Last Backup: just now" for a two-day-old backup, and `backup_stale` never fired. 0 → `'fail'`; older than `PG_BACKUP_WARN_AGE` (2592000 s, 30 days; exactly 30 days still passes) → `'warn'`; anything newer → `'pass'`.
- The threshold lives only there. A new place that judges backup age calls this function; it never compares a timestamp itself.

## How does the System Status tile score it?
- `Last Backup` check in `includes/fn/system_status.php`: `'fail'` red "No backup has ever been taken of this site.", whole weight (5); `'warn'` yellow "The most recent backup is more than a month old.", half; `'pass'` green "A recent backup exists.", nothing. The value is the relative time ("3 days ago"): information, not a warning.
- Colour, message and cost come from `pg_system_status_backup_reading($age_state, $auto_off, $remote_failed)` (pure), the share through `pg_system_status_cost_share()`.
- `SOFTWARE_AUTO_BACKUP == false` with a non-pass age: grey "Automatic backup is turned off.", costs nothing. With a passing age the tile stays green.
- Architect (2026-12-20, agent channel message 4542): a grey chip costs nothing. Before (#17033) the grey tile charged half the weight, and the gauge dropped with no warning chip.
- A failed remote copy (`backup_remote_error`) still turns a green tile yellow (half) or adds half to a yellow one, and lists the error as a `detail` row; a grey tile stays grey. Tests: `tests/system_status_grey_cost_test.php`.

## Who reads the state?
- The tile writes `state` into `data/temp/system_status_cache.json` (key `Last Backup`). Readers: `widget_2.php` (Backup button on warn/fail), `health_gauge.php` and `v2/page_status.php` (chips), `api/resources/system.php` (`GET /system/status`, also the MCP tool `system.status`), `dashboard/brief.php` (greeting).
- The greeting picks its sentence in `pg_dashboard_brief_backup_advice()`: nothing on ok/info; `'fail'` says no backup was ever taken (never "old"); `'warn'` with `detail` rows is the remote copy (link to the backup settings), without them "more than a month old".
- The operations alert `backup_stale` (`pg_ops_backup_gap()`, the month of the rule) is told once per gap: again only after a whole backup. A site whose first backup never finished is told a month after its first try; never tried, and a switched-off schedule (config.php, or out of the general job's list and not run for a month), send nothing.

## Where did agents get "3 days since the last backup"?
- From `GET /system/status` (Site API or MCP) and the bell (`GET /notifications`): the tile was yellow after two days and red after a week, the alert fired after eight days. No agent prompt asks about backups; the daily summary (`ws_claude_summary_instruction()`) names orders, tasks, approvals, forms, comments and visitors. Under a month the check now reads `ok` and nothing raises an alert.

## Why?
- Owner decision 2026-11-09 (`workflow/decisions-made-product-39.md`): warn only after a month; the warning was noise. The automatic backup is weekly, so the old two-day threshold was yellow most of every week.
- Tests: `tests/backup_age_test.php`, `tests/ops_alerts_test.php`.

## How does the installer sort the backups on the server?
- `get_site_backups()` (`install/index.php`) dates a folder with `pg_backup_taken_time()` (its dump), an archive with its own time; newest first (`compare_site_backups()`). Before #9128 folders took their own time and empty or once-downloaded folders rose to the top.
