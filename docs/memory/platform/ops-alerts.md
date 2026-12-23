---
name: ops-alerts
description: Operations alerts (includes/fn/ops_alerts.php): codes, the once-a-day rule, channels, where each source is checked, the notification row as the record, settings columns, cron limits
---

## What are operations alerts?
- Failures and the sales watch, told on the panel bell (`ops-alerts-bell.md`), by e-mail and as device banner. Catalogue `pg_ops_alert_codes()` (label, type, panel url, `direct`, `holds`); one sender `pg_ops_alert($code, $detail)`. #542, #543.

## Where is an alert stored?
- A `notifications` row, `action = 'ops'`, `order_total` = code, `title` = detail (or the code). No table (owner, 2026-10-19). `pg_ops_alert_recent()` feeds the System Status chip "Alerts" (`ops-alerts-status-chip.md`).
- `data/temp/ops_alerts_state.json`: send times, last pass, certificate reading (a cache).

## When is an alert sent again?
- Once per code per 24 h, or the code's `window` (`pg_ops_alert_window()`; `maintenance_scan` 23 h): the later of the newest bell row and the state file; claimed in the state file under `flock()`. With a subject (sales watch) once per code and subject, state file only (`pg_ops_alert_key()`, #10735); no file: the code's newest bell row (`pg_ops_alert_reads_bell()`, #11358).
- `security_finding` (#15418) and `maintenance_scan` (its job's, `ui/settings-maintenance-scan-schedule.md`) tell only what is new; this rule delays it.

## Which channels and settings?
- Bell always (it is the record); Slack, Teams and Telegram targets choose codes. E-mail (`ops_alert_email`) to `ops_alert_recipients` or the site address, queued; a `direct` code (`mail_failures`) is sent at once. Device banner (`ops_alert_push`) needs the Device notifications job.
- Settings › Updates and maintenance › Alerts (`pgset-alerts`, #3968). Thresholds, 0 = off: `ops_alert_error_rate` 50/h, `ops_alert_disk_percent` 10 (also under 1 GB), `ops_alert_mail_failures` 10/day, `ops_alert_cert_days` 14. `OPS_ALERT*` constants in `init.php`; `OPS_ALERTS` reads 0 before the upgrade.

## Where is each source checked?
- `pg_ops_alerts_run()` from the general job every tick: checks at most every 10 min, a tick overlapping a pass skips (`data/temp/ops_alerts.lock`); a failing check is logged.
- `backup_stale`: `pg_backup_age_state()` gives `'warn'` (a month, `backup-age-rule.md`); never backed up: no alert. `backup_failed`: `auto_backup.php` with `pg_backup_last_error()`, or no pdo_mysql. `backup_remote_failed`: `pg_backup_remote_record()`.
- `integrity`: `check_directory_file_integrity()`, cwd = software dir; not in development mode.
- `error_spike`: last MB of `php_errors.log` (and `.1` when written within the hour), lines dated in the site zone; names the commonest message.
- `disk_low`: `disk_free_space()` of `data/`. `mail_failures`: a day's `mail_outbox` rows, failed or queued again after an attempt. `webhook_failing`: `api_webhooks.status` failing.
- `security_finding`: a new open critical or high finding, told once (`waf/security-scan-card.md`); not in development mode.
- `supplier_feed`: a feed's brake (`commerce/supplier-feed-sync.md`).
- `accounting_sync_failed`: `api/accounting-sync-log.md`. `payment_notice`: a payment callback's log line (`commerce/payment-callback.md`).
- `group => 'sales'`: the sales watch's sources (`commerce/sales-watch.md`); `'shipping'`: the delivery tower's pass (`commerce/delivery-tower-alerts-events.md`).
- `cert_expiring`: https and a public host only; read daily (`pg_ops_certificate_end()`), judged each pass; a failed read is silent. Chain: `certificate-chain-key-check.md`.

## Which scheduled jobs count as stopped?
- The catalogue's `stale_after`, as on the tile; the general job's is 2 h. Stopped, it alone is named, with its part (`general-job-parts.md`); System Status and `health.php` call `pg_ops_alerts_check_cron()` too.
- Inline job only while switched on (the mail pass always); dispatched job when selected or while dispatching is off; silent a week past its limit = retired; never run is not a failure; a job its own setting stops (`pg_cron_inactive_jobs()`: campaign mail off) never counts.

