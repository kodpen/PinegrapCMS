---
name: erp-overdue-hunt
description: Bug hunt of the ERP overdue reminders and notices (notify.php, alerts.php, PR #17594): six faults fixed, the device-only digest's timeless read mark, what read clean, what was left
---

## What was fixed?
- Weekly digest sent twice: the job sends from midnight, the dashboard's attempt compared with the reminder hour and took the job's digest for the last period's. `erp_overdue_period_sent()` counts from the midnight of the slot's day.
- E-mail the only channel and the server refused it: the invoices were stamped and never listed again. The digest and the customers' mails go through the mail queue; a digest nobody got (`erp_overdue_digest_undelivered()`) stamps nothing, ends with reason `mail_failed` and is tried again.
- Panel notification off, Device notification on: no device ever got the banner, because the row was marked read and the push queue drops read rows.
- "An order was not invoiced automatically" was shown to accounting-only users, whom View Order refuses (`ui/notification-links.md`).
- The same notice outlived its deleted order (`ui/bell-row-deleted-record.md`).
- An invoice moved to today before it went to the e-document provider kept its stamps and passed its new due date unannounced: `erp_edoc_invoice_redate()` clears them (`erp_overdue_restart_sql()`).

## How does a device-only digest work?
- Its `notification_reads` marks carry timestamp 0, which no reading person's mark does. `pg_notification_banner_only()` keeps the row in the push queue; `pg_notification_banner_only_rows()` hands it to the service worker while it waits in the queue and for an hour after it was written. The bell lists it as read and never counts it.
- The API's unread list and the native app's badge do not carry it.

## What read clean?
- Amounts: open today less settlements and returns by date, the total in the base currency, a customer's mail with documents in two currencies and no sum; second notice beside a first; names with HTML; an account with no address or a list of addresses (passed over).
- The language of the mails: the site's, for the job and the dashboard alike (`SOFTWARE_LANGUAGE` is not a person's choice).
- Low stock: once per drop, again after a restock; a deleted product's row falls back to the count. Quotes: open ones inside the window, once. Money in: payments and the actor left out.
- Read-only accountant: every other notice's link opens for them.

## How do the mails' document tables fit a phone? (#18476)
- Two columns on every width: the document (account in the digest, number, dates and days under each other) and its open amount. Six columns were 550 to 620 px wide, so on a phone the amount was out of sight.
- No media query: Outlook knows none. A new value is a line in the first cell, never a third column (`erp_overdue_notify_table_html()`).

## What was left?
- Not-invoiced rows of orders deleted before the fix stay: steps 11.0.334 and 11.0.335 are not rerun.

Tests: `tests/erp_overdue_notify_slot_test.php`, `erp_overdue_digest_mail_test.php`, `push_banner_only_test.php`, `erp_overdue_redate_test.php`.

Related: docs/memory/erp/erp-overdue-reminders.md, docs/memory/erp/erp-alerts.md
