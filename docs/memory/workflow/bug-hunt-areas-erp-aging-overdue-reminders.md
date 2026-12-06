---
name: bug-hunt-areas-erp-aging-overdue-reminders
description: The bug hunt of ERP aging, due dates and the overdue reminders (2026-12-04): what it fixed, what was read clean, what became an issue
---

## Which area was hunted?
- The Aging report (`erp_aging.php`, `includes/erp/aging.php`), invoice due dates, the overdue reminder job (`erp_overdue_job.php`, `includes/erp/notify.php`) with its first and second notice, the ERP alerts and the invoice e-mail (`includes/erp/alerts.php`, `mail.php`).

## What did the hunt's PR fix? (#13182)
- Two reminder runs side by side (two staff on the ERP dashboard, or one beside the job) both mailed and texted every customer: the dashboard's attempt took no lock. It now takes the job's lock (`erp-overdue-reminders.md`).
- A run stopped after the customer mails but before the stamps (slow mail server past the request time) mailed the same customers again on the next run: `erp_overdue_customer_mail_owed()` (`erp-overdue-second-notice.md`).
- The invoice e-mail's "Amount due" left out returns (`erp-invoice-mail.md`).
- The invoice screen's reminder card said an invoice returned in full would be announced in the next digest, which never came.

## What was read clean?
- Buckets: due today is "Not yet due" (days 0), month ends by `DateTime::diff`, no 86400 arithmetic; dates follow the site's `TIMEZONE` (init.php sets PHP and MySQL alike), so the job and the screen agree.
- Open amounts are point in time with returns and settlements, below 0 → 0; cancelled, draft and return documents never count; the base total uses booked `*_base` integers; the customer mail totals only one currency.
- Second notice only after the first stamp (or both at once past threshold + 30); snoozed left out; opted-out accounts get neither mail nor text; mail values escaped with `h()`; texts translated.

## What was left?
- The Aging report draws an empty table with a zero total row when nothing is open: a look question, not changed.
- The text message of a stopped run is queued again on a later day (its reference is per day); no per-document stamp exists for it.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/erp/erp-overdue-reminders.md, docs/memory/erp/erp-aging-and-due-date.md
