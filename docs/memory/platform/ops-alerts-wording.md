---
name: ops-alerts-wording
description: How an operations alert's detail names a moment (pg_ops_alert_moment(), day and hour in the site's zone) and why the alert mail_failures opens Sends on 30 days
module: ops_alerts
---

## How does an alert's detail name a moment?
- With `pg_ops_alert_moment()`: `get_absolute_time()`, plain text, `'timezone_type' => 'site'`. Never `get_relative_time()`.
- Why: the detail is stored once in the bell row and read for months, by every reader. System Status runs the cron check in a signed-in person's request, so without `site` their own zone would be written for all.
- Symptom (#19164): an alert from August still said "General job (last finished 3 hours ago)" in October.
- Texts: `pg_ops_backup_stale_text()`, `pg_ops_cron_stalled_text()`. A period counted from the alert ("of the last day", "Last 7 days") stays: the row shows its own time beside it.

## Does a changed detail send an alert again?
- No. The once-a-day rule compares the code, its subject and the time (`ops-alerts.md`), never the words, so a new wording neither repeats nor closes an alert.
- Alerts stored before the change keep their old words: the row holds the finished sentence in the language of that day, not the moment itself.

## Which list does "E-mails are not being sent" open?
- `messages_sends.php?channel=email&period=30`. `pg_mail_queue_sweep()` keeps a failed message for 30 days; the list's own default is 7 days, so older refused messages were missing (#19164).
- No state filter: the alert counts failed messages and queued ones that failed at least once.
- The address comes from the catalogue, so alerts stored earlier open it too. Who may open it is the screen's own rule: the queue's rows are for manager and above, a person without the e-mail right is refused.

Tests: `tests/ops_alerts_day_test.php`.
Related: docs/memory/platform/ops-alerts.md, docs/memory/platform/ops-alerts-bell.md
