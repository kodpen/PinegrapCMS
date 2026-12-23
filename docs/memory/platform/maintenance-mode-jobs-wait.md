---
name: maintenance-mode-jobs-wait
description: Maintenance mode holds the scheduled sends that call customers to the site (campaigns, marketing SMS/WhatsApp, reminders, push, stock and shift calls); what keeps running; nothing marked
module: cron
---

## Which scheduled sends wait while maintenance mode holds?
- One list, `pg_cron_maintenance_waiting()` in `includes/fn/cron.php`; the pure `pg_cron_waits_in_maintenance($name, $maintenance)` answers, `pg_cron_waits($name)` asks it with `pg_maintenance_active()` (end time passed = over).
- Waiting: `email_campaign_job` (campaigns, the abandoned-cart e-mails among them), `membership_job` (expiry warnings), `erp_overdue_job` (customer reminders), `sms_marketing` (SMS campaigns queued by `job.php` and the queue's marketing lane), `site_push` (visitor notifications, in `job.php` and `push_job.php`).
- Waiting inside their run functions (#17082): `whatsapp_marketing` (the WhatsApp queue's marketing rows, inside `pg_whatsapp_queue_run()`), `store_credit_notice` (the credit_expiring mails, inside `pg_credit_mails_run()`), `stock_notify` (back-in-stock notices and the event waiting list), `volunteer_calls` (shift calls and day-before reminders, inside `pg_volunteer_job_run()`). How each part waits: `maintenance-mode-jobs-wait-parts.md`.
- The rule for a new job: does it go to a customer or visitor, and does it call them to the site (503 while maintenance holds)? Then it goes on the list.
- Why (#15174; the last four added by #17082): links in those messages led to a 503 page.
- Architect (2026-12-20, agent channel message 4592): back-in-stock notices and volunteer shift calls wait too. What keeps running as an answer to a person's own act is a message expected then, in the same visit (password reset, order confirmation); a back-in-stock notice comes days later and only calls the person to the product page.
- `store_credit_notice` and `stock_notify` also wait while the shop is off (`pg_cron_waits_for_shop()`, #17930).

## What keeps running?
- Cleanup, backups, marketplace and stock syncs, order import, İYS, payment and subscription jobs, staff notices (bell, staff device push), the mail queue, the service SMS and WhatsApp rows (password reset, order confirmation: answers expected in the same visit), the volunteer waiting list and document notices.
- The abandoned-cart pass in `job.php` still writes its campaigns; they go when the campaign job runs again.
- `membership_job` and `erp_overdue_job` wait whole: the membership group clean-up and the staff's overdue digest wait with the sends, because their runs mark the sends done.

## How does a waiting job lose nothing?
- Both dispatchers skip it before choosing (`pg_cron_dispatch_next()`, legacy too): no lock, no stamp, so its row stays due and it goes first once maintenance ends.
- Started by crontab or by hand, the script calls `pg_cron_wait_for_maintenance('<name>')` before its lock, work and `pg_cron_ran()`: it prints "Maintenance mode is on: this job waits until maintenance ends." (not when dispatched) and exits.
- A bulk campaign over 24 hours late when maintenance ends is held for a person (`campaign-hold-late.md`).
- `erp_overdue_check()` refuses with reason `maintenance` unless forced, so the ERP dashboard's attempt waits too.
- The queues, passes and listeners: `maintenance-mode-jobs-wait-parts.md`.
- `pg_cron_inactive_jobs()` lists waiting jobs, so stopped-job alerts and health readers do not flag them during maintenance.
- Not covered: the SMS queue's Run now (Communication › Sends) is a staff action and sends marketing too.

## Where is it said on screen?
- Settings › Updates and maintenance › Maintenance Mode switch text ends with "Campaigns, reminders and visitor notifications wait until maintenance ends."

## Tests?
- `tests/cron_maintenance_wait_test.php`: the list, what keeps running, a waiting job not marked and first afterwards, the dispatchers and scripts asking first, the SMS lanes and site push, WhatsApp, store credit, back-in-stock and volunteer calls.

Related: docs/memory/platform/maintenance-mode-health.md
