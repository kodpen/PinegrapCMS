---
name: laundry-van-hunt
description: Bug hunt (2026-12-25) of a laundry and dry cleaner with a van: price list, pick-up booking, counted pieces, credit, lost shirt, monthly hotel invoice, holidays; what was fixed, read clean, left
---

## Which way is walked?
- The Home Services starter template; a pick-up booked for a morning with a gate code and a note about a stain; the driver's day on a phone; pieces counted at the shop that differ from the announced ones; ready and on-the-way messages.
- Paying at the door, by card, from credit bought ahead; a lost shirt and its compensation; a hotel and two restaurants with their own prices and one invoice a month; a pick-up every second Tuesday with one skipped; a public holiday; the owner's month.

## What was fixed?
- A task's Repeat chip read "Custom…" for every rule outside the box's ready choices ("every second Tuesday"), as saved and as just chosen. It names the rule now ("Every 2 weeks on Tuesday · until 31.12.2027"): `words()` of the field in `workspace_recurrence.js`, read by `repeatText()` in `workspace_task_read.js` (`tests/workspace_repeat_words_test.php`, PR #20533).

## What read clean?
- The visitor's price list and pick-up requests from a phone; the driver's agenda, booking note and tasks at 390 px; a phone-only customer's booking.
- Every second Tuesday: a cancelled visit leaves the next on its own date; a holiday moves one visit to the next working day and the following keeps its date.
- A holiday over booked pick-ups: the day offers no time, "Move or hand over" moves a booking and says that a customer without an e-mail was told nothing.
- The hotel's and the restaurants' month at their own prices with a line per day; the hotel's invoice repeated monthly keeps day 31 and opens as a draft with the same lines, to be changed to the new month's counts.
- Payment Received, tills, the cash book, the VAT report, aging, a statement, an ERP return of one shirt, the order and customers reports, Profitability after its job.
- A lost shirt as €25 store credit, spent at the checkout; €50 credit sold as a gift card product: its code comes with the payment and its sale stays out of the profit.

## What was read and left?
- An order's lines cannot be changed after it is placed, so a differing count goes on the invoice or as a return.
- A future visit of a repeating task cannot be skipped before it opens. The starter template has no repeating visits.
- My Invoices of a paid order whose receipt waits (`erp/erp-order-paid-invoice-open.md`) and that has a part return shows a balance until the return's refund is given.
- `HOMESVC-GIFT-100` is not a gift card product: its page says the code is sent by e-mail within one working day, so the owner makes the code by hand. The hotel's and the salon's cards send theirs.

## What was not walked?
- WhatsApp (no connection on a sandbox), a paid card (no gateway), the sent e-mails and texts, a coat never fetched.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/erp/repair-workshop-hunt.md, docs/memory/commerce/phone-customer-hunt.md
