---
name: sales-reps-hunt
description: Bug hunt of sales reps who sell on the road (2026-12-24): customers, the visit, quote, order, month's end, a rep who leaves; what was fixed, read clean, left
---

## Which story was walked?
- A maker of cleaning supplies sells to four hundred shops through six sales reps, each with their own customers and a phone, and one sales manager at a desk: the hand-over of customers, the morning's list, the visit, the sales quote and its signature, the order and invoice on terms, a new customer met on the road, the month's end, a rep who leaves.
- Sandbox, 390 and 1,440 px: in German with euro and VAT 19 %; the changed screens again in Turkish with lira and in English for a US site with dollar and sales tax.

## What was fixed? (#20246)
- Create Order: when the line dropped after "Complete the sale", the sale was written, but the phone drew an empty cart with "check it and try again", and the order was entered a second time. The session keeps the last sale (`local_sale_finished`, by its cart); a screen that still names that cart (`request=state&cart_id=`, or a second press) is shown the "Sale complete" card. A cart begun since goes first.
- The orders list called a sale on 30 days "Paid" where its own screen said "Unpaid" (`counter-sale-order-screen.md`).
- The question before a rep's account is deleted or disabled named open tasks but no customer visits ahead, which stayed on the calendar with nobody going (`workspace/gone-person-work.md`).

## What read clean?
- Tried: a sales quote on the phone (agreed discount, decimal quantity, free text line), its guest link signed, the bell, the invoice draft with the account's term; the quote form saved once; a visit and a follow-up task with a customer; a wrong number corrected; a visit of a deleted rep given to a colleague.
- Tried: a quote about to run out opens no follow-up for a disabled account; the bell still names it.
- Only read: contacts moved between two reps' groups (Organize), the orders export, commissions.

## What was left?
- A second contact of a firm with an account: decided, a PR of its own follows.
- A free text line with an empty VAT box is saved at 0 %.
- The guest link offers no refusal; a counter sale earns no affiliate commission; no report sums the sales by person.

Tests: `tests/sales_reps_hunt_test.php`, `tests/user_left_behind_test.php`.

Related: docs/memory/commerce/counter-sale-overview.md, docs/memory/erp/erp-quotes.md, docs/memory/workspace/gone-person-work.md
