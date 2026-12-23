---
name: mail-reputation-rates
description: Bounce and complaint rates of the Sending domain card and the mail_reputation alert: one 7-day window for sends, bounces and complaints, the limits, why not 30 days (#13372)
module: mail_domain_health
---

## How are the rates counted?
- `pg_mail_reputation_counts()` over `PG_MAIL_REPUTATION_WINDOW` (7 days): sends = delivered campaign recipients (`complete = 1, failed = 0`) of campaigns whose `start_time` is in the window, or that have no send time and were last changed in it + `mail_outbox` rows `sent` in the window; bounces = `mail_bounces` rows hard/soft with `last_at` in the window (one per address), complaints likewise. Direct `email()` sends are not counted.
- A campaign without a send time holds no date in `start_time`: its last change stands for it (`pg_mail_reputation_campaign_since_sql()`, #18817). Before, every campaign sent as soon as possible was left out and the rate read too high.
- The card and the alert say "Last 7 days". `pg_mail_reputation_rates()`: over when bounces > 5 % or complaints > 0.3 % (constants in the module); below 100 sends nothing is judged.

## Why 7 days and not 30?
- The queue deletes sent rows after 7 days (`pg_mail_queue_run()`), and webhook bounces carry no `campaign_id`, so bounces cannot be matched to their sends' window. With 30 days, a month of bounces was divided by a week of queue sends: a queue-heavy site read up to four times its rate and could get a false alert (#13372, PR #13447).
- Owner (2026-12-06): one 7-day window for sends, bounces and complaints, no schema change; not a daily send counter (new table) and not keeping sent queue rows 30 days.
- Effect on running sites: fewer reach the 100-send minimum, the rate reacts faster. `tests/mail_domain_health_test.php` pins the window and the wording.

## When does the alert fire?
- `mail_reputation` (warning, url the card) in `pg_ops_alert_codes()`, checked by `pg_ops_alerts_check_mail_reputation()` in `pg_ops_alert_sources()` after `mail`; once a day by the common rule (`ops-alerts.md`); nothing before the `mail_bounces` table exists. No threshold setting (it would need a column).

Related: mail-domain-health.md, mail-bounces (core), ops-alerts.md
