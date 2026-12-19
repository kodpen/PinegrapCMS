---
name: accounting-sync-hunt
description: Bug hunt of the accounting sync (2026-11-29): the queue, the Events card, Xero's and QuickBooks' drivers and providers; the two faults fixed, what read clean
---

## What was read?
- `includes/fn/accounting_sync.php`, `accounting_sync_log.php`, `accounting_sync_xero.php`, `accounting_sync_quickbooks.php`, the Xero and QuickBooks providers and purposes, and where rows are written (`pg_order_mark_paid()`, `pg_order_complete()`, `erp_event()`, the ERP issue and cancel paths that announce them).
- Area named in a hunt round (`bug-hunt.md`) (`accounting-sync`).

## What was fixed?
- A sale held as not ready (a tax rate not matched, the accounts not chosen) showed only "Waiting to be sent" on the Events card: the hold counts no attempt, and the card showed a waiting row's reason only after an attempt. The reason is now shown for every waiting row (`pg_accounting_sync_log_item()`, `accounting-sync-log.md`).
- A 401 from Xero or QuickBooks after the token was renewed (or the driver's own "not connected to this organisation") failed the row at once, one row a pass, each needing Try again, while the connection was at fault. A 401 now waits 15 minutes with no attempt counted (`pg_accounting_sync_after_attempt()`, `accounting-sync-queue.md`).

## What read clean?
- The claim before a call, the retry and backoff, the idempotency key, the refund scan's cursor, the ERP cancellation putting a row back, the Xero credit note kept before its payout, QuickBooks' void and delete with the current SyncToken, the call spacing of both drivers, the daily alert's claim.

## What was not tried?
- No call to Xero or QuickBooks (no test keys) and no database run: unit tests of the pure parts only.

## What did the second hunt (2026-12-18) fix?
- A Xero credit note's discounted line went with DiscountAmount, which Xero takes on ACCREC only; such lines now go at their net amount (`pg_accounting_sync_xero_line()`).
- A row an ERP cancellation put back while a pass sent it was written over as sent, so its void never went; the answer is now written only while the claim holds (`accounting-sync-queue.md`).
- An order's refund was sent when its sale was not in the books; it now waits for the sale, as the payment does.

## What did it leave as issues?
- #16199: a rate the Connections page does not list (an ERP invoice typed at 10%) waits for good.
- #16200 (decision): the gift card part of an order is paid into the clearing account.

## What read clean the second time?
- The pairings, the keys, the 429 and 401 answers, QuickBooks' void, delete and call spacing, the refund scan, the Events card, Try again, the daily alert.

## What did the hunt of 2026-12-19 fix?
- An order charged in another currency (a marketplace order in euros) went as a sale and refunds in the base currency, its euro figures as base ones; both drivers now send `orders.charged_currency` (`accounting-sync-rules.md`).
- A refund of an order that sold a gift card product came wholly off income; its card part now goes off the Gift cards account (`accounting-sync-gift-cards.md`).
- A refund or Xero payment behind a failed sale said "The sale is not in … yet" for good; it now says to choose Try again on the sale.
- QuickBooks' tax code save unmatched a rate that began waiting after the page was drawn (`xero-tax-rates.md`).

## What read clean, and what was left?
- Clean: the gift card split and two payments, the negative line, the claim and put-back, the 401/429 answers, the waiting rates list and its escaping.
- Xero's tax rate save had the same unmatching; fixed after it (`xero-tax-rates.md`). Left: `charges_left` kurus stay in clearing: by design (`erp_order_lines()`).
