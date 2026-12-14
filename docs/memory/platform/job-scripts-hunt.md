---
name: job-scripts-hunt
description: Bug hunt of the scheduled job scripts and the cron_runs lock (2026-12-12): İYS sync lock, stopped-job alert for jobs their own setting stops; what read clean, what was left
module: cron
---

## What was fixed?
- `iys_job.php` takes the `iys_job` lock unless dispatched: two runs (crontab beside the general job, or a hand run) pushed the same consent answers to İYS (`job-script-claims.md`).
- The stopped-job checks (operations alert, launch journey, problem report) left in a job its own setting stops (`pg_cron_job_active()`: E-mail Campaigns with campaign mail off). The dispatcher never starts it, so six hours after the switch the alert said "Stopped: Email Campaigns" for a week. They now pass `pg_cron_inactive_jobs()` to `pg_ops_cron_stalled()`.

## What read clean?
- `pg_cron_claim()` / `pg_cron_release()` (one statement, stamp-owned release), lane pick and lane-mate give-back, the legacy site-wide lock, `pg_cron_dispatch_finished()` stamping a declined run, `pg_cron_dispatch_output()` throttle.
- Overlap: `seo_search_job` (range replaced, rows upserted), `google_analytics_job`, `maintenance_scan_job` (`GET_LOCK`; it took `security_scan_job`'s place), `email_campaign_job` (recipients claimed), `mail_job` (rows claimed).
- Clock changes: the ERP overdue slot steps by calendar days (`erp_overdue_calendar_slot()`); the cron rows use `UNIX_TIMESTAMP()`, no time zone.

## What was left?
- `job.php` and `membership_job.php` were held by open PRs; not read for faults here.
- The general job and every job script run as usual in maintenance mode (nothing reads `MAINTENANCE_MODE`): campaigns and reminders go out linking to a site that answers 503. A product decision, asked in #15174.
- The System Status tile still lists a job switched off (in the list or by its own setting) as stopped once its last run passes `stale_after`: the tile's rule, not changed here.
