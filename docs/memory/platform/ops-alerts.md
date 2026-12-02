---
name: ops-alerts
description: Operations alerts (includes/fn/ops_alerts.php): codes, the once-a-day rule, channels, where each source is checked, the notification row as the record, settings columns, cron limits
---

## What are operations alerts?
- Failures and the sales watch, told on the panel bell (who sees it, where it opens: `ops-alerts-bell.md`), by e-mail and as a device banner. Catalogue `pg_ops_alert_codes()` (label, type, panel url, `direct`, `holds`); one sender `pg_ops_alert($code, $detail)`. #542, #543.

## Where is an alert stored?
- A `notifications` row, `action = 'ops'`, `order_total` = code, `title` = detail (or the code). No table (owner approval 2026-10-19). `pg_notification_display()` words it; `pg_ops_alert_recent()` feeds the System Status chip "Alerts" (not scored; rows: `ops-alerts-status-chip.md`).
- `data/temp/ops_alerts_state.json`: send times, last pass, certificate reading; a cache.

## When is an alert sent again?
- Once per code per 24 h (`pg_ops_alert_due()`): the later of the newest bell row and the state file; claimed in the state file under `flock()` first. With a subject (`pg_ops_alert($code, $detail, $subject)`, sales watch) once per code and subject, state file only (`pg_ops_alert_key()`, #10735); with no file, the code's newest bell row, once a day per code (`pg_ops_alert_reads_bell()`, #11358).

## Which channels and settings?
- Bell always (it is the record); Slack, Teams and Telegram targets choose codes. E-mail (`ops_alert_email`) to `ops_alert_recipients` or the site address, queued; a `direct` code (`mail_failures`) is sent at once. Device banner (`ops_alert_push`) needs the Device notifications job.
- Settings › Updates and maintenance › Alerts (`pgset-alerts`, #3968). Thresholds, 0 = check off: `ops_alert_error_rate` 50/h, `ops_alert_disk_percent` 10 (also under 1 GB), `ops_alert_mail_failures` 10/day, `ops_alert_cert_days` 14. `OPS_ALERT*` constants in `init.php`; `OPS_ALERTS` reads 0 before the upgrade.

## Where is each source checked?
- `pg_ops_alerts_run()` from the general job every tick: checks at most every 10 min, a tick overlapping a pass skips (`data/temp/ops_alerts.lock`); one failing check is logged, the rest run.
- `backup_stale`: `pg_backup_age_state()` gives `'warn'` (a month, `backup-age-rule.md`); never backed up: no alert. `backup_failed`: `auto_backup.php` with `pg_backup_last_error()`, or no pdo_mysql. `backup_remote_failed`: `pg_backup_remote_record()`.
- `integrity`: `check_directory_file_integrity()` run with cwd = software dir (relative paths); not in development mode.
- `error_spike`: last MB of `php_errors.log` (and `.1` when written within the hour), lines dated in the site zone; names the most frequent message.
- `disk_low`: `disk_free_space()` of `data/`. `mail_failures`: `mail_outbox` rows of the last day with attempts > 0, queued or failed. `webhook_failing`: `api_webhooks.status = 'failing'`.
- `security_finding`: an open critical or high Security Scan finding (`waf/security-scan-card.md`).
- `supplier_feed`: a feed's brake (`commerce/supplier-feed-sync.md`).
- `accounting_sync_failed`: `api/accounting-sync-log.md`.
- `payment_notice`: a payment callback's log line (`commerce/payment-callback.md`), PR #2143.
- `group => 'sales'`: the sales watch's sources (`commerce/sales-watch.md`); `'shipping'`: the delivery tower's pass (`commerce/delivery-tower-alerts-events.md`).
- `cert_expiring`: https and a public host only; read once a day (`pg_ops_certificate_end()`), judged every pass; a failed reading says nothing.

## Which scheduled jobs count as stopped?
- The catalogue's `stale_after`, as on the tile; the general job's is 2 h. Stopped, it is the only one named; as it cannot report its own death System Status and `health.php` call `pg_ops_alerts_check_cron()` too (mail then goes out directly).
- Inline job only while switched on (the mail pass always); dispatched job when selected or while dispatching is off; silent a week past its limit = retired, no longer alerted; never run is not a failure.

Tests: `tests/ops_alerts_test.php`.
