---
name: erp-overdue-second-notice
description: ERP overdue round 2 (migration 4.56): candidate states, second notice at threshold+30, snooze, bell/menu badge, customer e-mail switches and stamps.
---

## How does the second notice work? (migration 4.56)
- Candidates are `new / second / known / snoozed / covered`; covered: the money on the account pays them, `erp-money-on-account.md`.
- The second and final notice fires at delay ≥ threshold + 30 days (`erp_overdue_second_notice_days()`, constant 30, no setting); stamp `erp_invoices.overdue_second_notified_at`. A document already past threshold + 30 at its first notice gets both stamps at once.
- Bell row: `title` = new count, `form_id` = second count; the three sentences live in `pg_notification_display()`, and the summary mail headline also comes from there (`erp_overdue_notify_headline()`).
- Code on a site that has not run 4.56 falls back to single-notice behaviour (`erp_overdue_notify_followups_ready()`). Column existence is checked with `erp_overdue_column_exists()` (`WHERE Field =`, not LIKE).

## How does snooze work?
- `overdue_snoozed_until` (midnight INT). `erp_overdue_snooze()` accepts only a sales invoice open today (`erp_overdue_is_claim()`), a date after today, at most 365 days.
- A snoozed document does not appear in the summary at all.
- The invoice screen card reads the stage from `erp_overdue_invoice_state()`.

## What is the menu badge?
- `pg_erp_overdue_badge_count()` (`fn/ecommerce.php`): one COUNT on status + due date, same figure as the dashboard card, ignores the threshold. `output_menu()` has a general `badge` option drawn by `pg_menu_count_badge()` (`fn/output.php`, `tests/menu_count_badge_test.php`); CSS `.pg-menu-badge`.
- The ERP panel shows the same count on an Overdue entry under Invoices (`erp_invoices.php?filter=overdue&direction=sales`, `.pg-menu-has-badge`), drawn only while the count is above zero.

## How does the customer mail work?
- Store switch `erp_overdue_notify_customer` ships OFF; account switch `erp_accounts.overdue_notify_customer` ships ON.
- Not for the invoice of an order that is paid (`orders.paid_at`, no `gift_card_short`): `erp_overdue_unpaid_documents()` takes it out before the mail and the text message. The panel's digest still lists it, as the receipt is to be recorded. Before #19133 a payer by card or by a transfer marked Payment Received was asked for the money again.
- Sender/reply `ECOMMERCE_EMAIL_ADDRESS → EMAIL_ADDRESS`.
- It goes through the mail queue, which tries again; a queued or sent mail stamps `customer_notified_at`. With no general job it is sent at once, and a refused one does not stamp and is not retried once the digest was announced.
- A run stopped after the mails but before the announcement stamps does not mail again: `erp_overdue_customer_mail_owed()` skips a document never announced that has the mail stamp, or one mailed after its announcement (the first notice writes both stamps with one time). Before PR #13182 the dashboard re-mailed hourly (tests/erp_overdue_customer_mail_test.php). The text message keeps only its per-day reference.
- A mail by hand writes the same stamp; it stands only for a notice due by the day it went, a later one is still mailed.
- One reminder mail an account a day, whichever sent it: a notice still owed on the day of a hand mail waits, unstamped, for a later day's run (`erp_overdue_without_mailed_today()`).
- The invoice screen's card and the snooze take the invoices the digest lists: open today by settlements and returns dated by today (`erp_overdue_open_today()`, `erp_overdue_is_claim()`), whatever the stored status. An invoice returned in full stays issued but owes nothing: card off. An invoice paid only by a cheque dated after today reads paid yet is listed: before PR #15711 its card said nothing and Put off was refused (tests/erp_overdue_claim_test.php).
- The same run can also text each account (SMS event `erp_overdue`, its own switch): `platform/sms-erp-overdue.md`.

Related: erp-overdue-reminders.md, workspace/assistant-chain-overdue-reminder.md
