---
name: maintenance-mode-jobs-wait
description: Maintenance mode holds the scheduled sends that call customers to the site (campaigns, marketing SMS/WhatsApp, reminders, credit expiry, visitor push); what keeps running; nothing marked
module: cron
---

## Which scheduled sends wait while maintenance mode holds?
- One list, `pg_cron_maintenance_waiting()` in `includes/fn/cron.php`; the pure `pg_cron_waits_in_maintenance($name, $maintenance)` answers, `pg_cron_waits($name)` asks it with `pg_maintenance_active()` (end time passed = over).
- Waiting: `email_campaign_job` (campaigns, the abandoned-cart e-mails among them), `membership_job` (expiry warnings), `erp_overdue_job` (customer reminders), `sms_marketing` (SMS campaigns queued by `job.php` and the queue's marketing lane), `site_push` (visitor notifications, in `job.php` and `push_job.php`), `whatsapp_marketing` (the WhatsApp queue's marketing rows, inside `pg_whatsapp_queue_run()`), `store_credit_notice` (the credit_expiring mails, inside `pg_credit_mails_run()`).
- The rule for a new job: does it go to a customer or visitor, and does it call them to the site (503 while maintenance holds)? Then it goes on the list.
- Why (#15174; WhatsApp marketing and store-credit expiry added by #17082): links in those messages led to a 503 page.

## What keeps running?
- Cleanup, backups, marketplace and stock syncs, order import, İYS, payment and subscription jobs, staff notices (bell, staff device push), the mail queue and the service SMS lane (password reset, order confirmation: answers to the person's own action).
- The abandoned-cart pass in `job.php` still writes its campaigns; they go when the campaign job runs again.
- `membership_job` and `erp_overdue_job` wait whole: the membership group clean-up and the staff's overdue digest wait with the sends, because their runs mark the sends done.

## How does a waiting job lose nothing?
- Both dispatchers skip it before choosing (`pg_cron_dispatch_next()`, legacy too): no lock, no stamp, so its row stays due and it goes first once maintenance ends.
- Started by crontab or by hand, the script calls `pg_cron_wait_for_maintenance('<name>')` before its lock, work and `pg_cron_ran()`: it prints "Maintenance mode is on: this job waits until maintenance ends." (not when dispatched) and exits.
- `erp_overdue_check()` refuses with reason `maintenance` unless forced, so the ERP dashboard's attempt waits too.
- SMS: a due campaign stays `ready`; queued marketing rows stay queued. Their 6-hour expiry is unchanged: a row expired meanwhile is not sent. Visitor push rows keep their one-day TTL the same way.
- WhatsApp: the pick adds `pg_whatsapp_queue_due_condition(false)`: MARKETING as queued or now, an offer key or a template with an offer stays queued with its expiry; service rows and answers (kind `reply`) go.
- Store credit: the notice pass neither claims nor moves `credit_mails_at`, so the first pass after maintenance reads the notices whose moment fell meanwhile (window back at most the 14-day notice period); ended cards are still closed during maintenance.
- `pg_cron_inactive_jobs()` lists waiting jobs, so stopped-job alerts and health readers do not flag them during maintenance.
- Not covered: the SMS queue's Run now (Communication › Sends) is a staff action and sends marketing too.

## Where is it said on screen?
- Settings › Updates and maintenance › Maintenance Mode switch text ends with "Campaigns, reminders and visitor notifications wait until maintenance ends."

## Tests?
- `tests/cron_maintenance_wait_test.php`: the list, what keeps running, a waiting job not marked and first afterwards, the dispatchers and scripts asking first, the SMS lanes and site push, the WhatsApp marketing condition, a store-credit notice held and sent after.

## What is still open?
- Back-in-stock notices (`stock_notify_send`) and volunteer shift calls (`volunteers`) run during maintenance; whether they wait is with the architect (#17082).

Related: docs/memory/platform/maintenance-mode-health.md
