---
name: settings-maintenance-scan-job-off
description: What the Schedule row of Maintenance scan says when nothing runs its job, and pg_cron_job_standing(), who runs a job, for any setting that states a job's schedule
module: cron, maintenance_scan, maintenance_scan_pane
---

## What does the row say when nothing runs the job?
- The row reads its own choice and the "Maintenance scan" job. An updated or new site keeps the choice daily while the job's switch is off, and the row said "On · Every day" though nothing scanned (#21539, issue #21538). No stored value changes and neither switch turns the other.
- `pg_cron_job_standing()` (`fn/cron.php`, pure; `_now()` for the site) says who runs a job: `ok`, `off` (switched off), `aside` (off, yet it finished within two intervals: a server task of its own, or switched off a moment ago), `general` (the general job is not running), `task` (the general job starts no jobs and no task of its own ran it). It asks `pg_ops_cron_expected()` and `pg_system_status_cron_state()`; another setting that states a job's schedule uses it too.
- Not `ok`: the closed line is `pg_maintenance_scan_unkept_line()` with an amber "Off", and the opened row leads to Scheduled jobs (`pgset-cron`). `aside` says the job is off and when it last ran, never that nothing scans.
- `off`, `general` and `task` also add "No scheduled scan" to the head and the dashboard card. A job switched on that crashes each time is Scheduled Tasks' to report.
- Read and left: Accounting › Reminders and notices ("daily at 09:00", `erp_overdue_job`): opening the Accounting dashboard sends the reminders as well, so the job being off does not stop them. Backups names the last backup, not a schedule.

Tests: `tests/maintenance_scan_schedule_test.php`. Related: `settings-maintenance-scan-schedule.md`, `settings-maintenance-scan-pane.md`.
