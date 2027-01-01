---
name: credit-expiring-mail-not-due
description: A profile's Store Credit Expiring mail is not sent once its card is spent, taken back or ended, or its account is disabled; the campaign is cancelled and its recipient row says why
module: store_credit_mail_not_due
---

## When is a "Store Credit Expiring" mail stopped before it goes?
- When its card can no longer pay (`pg_credit_card_open()`) or its customer's account is disabled at the moment of sending. A profile's delay, a stopped job or a paused campaign can put days between the notice and the sending; before, the mail told of credit that was gone.
- Architect (2026-12-31): the profile's mail asks the same as the flow's e-mail box, `pg_credit_expiring_not_due()`.

## Who asks?
- `email_campaign_job.php` by `pg_credit_expiring_close_not_due()`, before it claims recipients; Send Campaign by `pg_credit_expiring_close_campaign()`, which shows the reason in its window.
- The functions are in `includes/fn/store_credit_mail_not_due.php`, loaded by these callers alone: `functions.php` does not load it on every request.
- A mail another run has claimed is left to that run.

## What is left behind?
- The campaign is `cancelled`, so no profile that follows it starts. Its recipient goes on waiting with the reason in `last_error`: Communication > Sends shows Cancelled and the reason. One Site Log line.
- Not marked by `pg_email_campaign_suppressed_set()`: it read Blocked, as if the address had bounced, and Edit Campaign counted it as not delivered.
- Put back to Scheduled it is asked again; when the mail is due by then (the account was opened again) the old reason is cleared and it goes.
- Without the retry columns the row stays as it was and the Site Log line alone says why.

## What is not stopped?
- `credit_issued`: news of a card given goes whatever became of the card.

## Tests?
- `tests/credit_expiring_campaign_not_due_test.php`.
