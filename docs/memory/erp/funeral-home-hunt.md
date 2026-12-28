---
name: funeral-home-hunt
description: Bug hunt of a funeral director's year (2026-12, #20572): nothing asks a disabled account to come back (review, cart, credit, survey, reorder, "not ordered" flow); what read clean, what was left
module: email_campaign_send, feedback_sends, customer_rhythm_tell
---

## What was walked?
- On a sandbox with ERP on: a quote of 14 lines (some without tax) revised, accepted and invoiced, two payers as two invoices, three part payments, a prepaid funeral, the overdue reminder; two customers with orders and automatic campaigns, one of them with a disabled account, and the "has not ordered" flow start.
- Only read: the condolence book (page comments), the moved service, flowers to an address, erasure, share cards.

## Which e-mails stop when the account of somebody who died is disabled?
- What asks the customer to come back stops at the send, also when it was made before the account was disabled:
  - review request, abandoned cart, store credit about to end: `pg_email_campaign_account_disabled()` (`email_campaign_job.php`, `send_email_campaign.php`);
  - survey and its reminder: `pg_feedback_person_disabled()`, a phone number by its contact's address;
  - `customer.reorder_due`: `pg_customer_rhythm_disabled_contacts()`; stage moves are still announced;
  - a flow's start "When a customer stops ordering", and so its "We miss you" e-mail: `ws_flow_no_order_enabled()`.
- News of an order still goes (`order_shipped`), and so does a renewal's notice: a subscription of a disabled account goes on being charged.
- The rule is `pg_comment_address_disabled()`: refused only when every account with the address is disabled; a guest's address is not.

## What read clean?
- Money: the quote's sums through its revision, acceptance and draft invoice; two payers; partially paid, then paid.
- The overdue reminder: polite, asks to disregard it when paid; "Put the reminders off until" on the invoice holds it for the first weeks (staff must remember to); a paid invoice leaves it. A late fee is only a draft somebody presses for.
- Erasure removes queued campaign recipients and surveys and the back-in-stock requests.
- Read before by others: comments (`designer/page-comments-hunt.md`), a moved date (`commerce/event-changed-after-sale-hunt.md`), flowers (`commerce/florist-week-hunt.md`), gifts in memory (`commerce/winter-appeal-hunt.md`), private and archived pages' cards (`platform/share-card-hunt.md`).

## What was left?
- #20583, done: money paid on for the customer (cemetery, doctor, newspaper) is marked and is no sale (`erp-on-behalf-mark.md`).
- A newsletter and a back-in-stock notice still go to a disabled account's address: staff take the contact off the lists or erase it.
- There is no mark that a contact has died: staff disable the account.

## What was not walked?
- The designed memorial page with its comments in a browser, a service in another currency, a thousand readers in one evening, a stone ordered months later, an SMS or WhatsApp survey sent for real.

Test: `tests/disabled_account_asked_back_test.php`.

Related: docs/memory/core/user-disabled.md, docs/memory/platform/feedback-send-pass.md, docs/memory/erp/lead-to-sale-hunt.md
