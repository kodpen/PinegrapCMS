---
name: maintenance-mode-jobs-wait
description: Maintenance mode holds the scheduled sends that call customers to the site (campaigns, marketing SMS, membership and overdue reminders, visitor push); what keeps running; nothing marked
module: cron
---

## Which scheduled sends wait while maintenance mode holds?
- One list, `pg_cron_maintenance_waiting()` in `includes/fn/cron.php`; the pure `pg_cron_waits_in_maintenance($name, $maintenance)` answers, `pg_cron_waits($name)` asks it with `pg_maintenance_active()` (end time passed = over).
- Waiting: `email_campaign_job` (campaigns, the abandoned-cart e-mails among them), `membership_job` (expiry warnings), `erp_overdue_job` (customer reminders), `sms_marketing` (SMS campaigns queued by `job.php` and the queue's marketing lane), `site_push` (visitor notifications, in `job.php` and `push_job.php`).
- The rule for a new job: does it go to a customer or visitor, and does it call them to the site (503 while maintenance holds)? Then it goes on the list.
- Why (#15174): links in those messages led to a 503 page.

## What keeps running?
- Cleanup, backups, marketplace and stock syncs, order import, İYS, payment and subscription jobs, staff notices (bell, staff device push), the mail queue and the service SMS lane (password reset, order confirmation: answers to the person's own action).
- The abandoned-cart pass in `job.php` still writes its campaigns; they go when the campaign job runs again.
- `membership_job` and `erp_overdue_job` wait whole: the membership group clean-up and the staff's overdue digest wait with the sends, because their runs mark the sends done.

## How does a waiting job lose nothing?
- Both dispatchers skip it before choosing (`pg_cron_dispatch_next()`, legacy too): no lock, no stamp, so its row stays due and it goes first once maintenance ends.
- Started by crontab or by hand, the script calls `pg_cron_wait_for_maintenance('<name>')` before its lock, work and `pg_cron_ran()`: it prints "Maintenance mode is on: this job waits until maintenance ends." (not when dispatched) and exits.
- `erp_overdue_check()` refuses with reason `maintenance` unless forced, so the ERP dashboard's attempt waits too.
- SMS: a due campaign stays `ready`; queued marketing rows stay queued. Their 6-hour expiry is unchanged: a row expired meanwhile is not sent. Visitor push rows keep their one-day TTL the same way.
- `pg_cron_inactive_jobs()` lists waiting jobs, so stopped-job alerts and health readers do not flag them during maintenance.
- Not covered: the SMS queue's Run now (Communication › Sends) is a staff action and sends marketing too.

## Where is it said on screen?
- Settings › Updates and maintenance › Maintenance Mode switch text ends with "Campaigns, reminders and visitor notifications wait until maintenance ends."

## Tests?
- `tests/cron_maintenance_wait_test.php`: the list, what keeps running, a waiting job not marked and first afterwards, the dispatchers and scripts asking first, the SMS lanes and site push.

Related: docs/memory/platform/maintenance-mode-health.md
