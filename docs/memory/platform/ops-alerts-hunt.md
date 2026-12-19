---
name: ops-alerts-hunt
description: The first bug hunt of the operations alerts module (includes/fn/ops_alerts.php): what was fixed, what read clean, what was left open
module: ops_alerts
---

## What did the hunt fix?
- A PHP error, a backup exception or a remote copy failure could put the server's full path, a password before a host or a token in a query into the bell, the mail, banners, chat targets and System Status.
- `pg_ops_alert_clean_detail()` now runs `pg_ops_alert_scrub()`: paths under the software directory or the folder holding it (`pg_ops_alert_detail_roots()`) are named relative to it, and every `http(s)`, `ftp(s)`, `sftp`, `ssh`, `s3`, `mysql` address keeps scheme and host (`pg_ops_alert_mask_url()`).
- `pg_ops_alert_recipient_roles()` read a disabled account's role, so its address got the Backup Manager link in a backup alert; it now asks `pg_user_enabled_sql()`.

## What read clean?
- The once-a-day rule: 24 h rolling (no calendar day, so no time zone edge), the claim under `flock()`, a swept state file falling back to the bell row, a clock set back (`abs()`), a subject key with no file.
- `pg_ops_alerts_run()`: the 10-minute pass, the non-blocking lock, each check in its own `try` (an undefined function is an `Error`, caught too).
- Recipients: typed list, one fallback, invalid entries; bell visibility and links by role, shop codes, escaping in `pg_notification_display()`.
- System Status Alerts chip: holds facts, a code gone from the catalogue skipped, chip colour.
- Disk (`disk_free_space` off or open_basedir: silent), error log tail and rotation, certificate on a host without https, an IP or a failed read (silent, read again a day later).

## What was left open?
- Nothing outside the area was met.

Tests: `tests/ops_alerts_hunt_test.php`.
Related: docs/memory/platform/ops-alerts.md, docs/memory/platform/ops-alerts-bell.md
