---
name: store-money-returns-hunt
description: Bug hunt of gift cards, store credit and points through December's refunds, cancels and restores (2027-01-01, PR #24064): what was walked, fixed, read clean and left
module: order_cancel_settled, store_credit_points_undone, order_refund_rights, store_credit_refunds
---

## What was walked?
- On a sandbox with a stand-in payment service, each step held against a sum kept apart: an order paid with a gift card, store credit and a card charge, and one that sold gift cards or earned points, through a refund by lines, by amount, a return, a cancel, a restore and a second cancel; ERP off, on, and with an invoice.
- Each refund was answered, refused, left without an answer and settled later, and pressed in the same second as a cancel or a restore.

## What was fixed?
- A cancel that voids the card payment left the cards' part owed nowhere (`order-cancel-void-beside-cards.md`).
- The points of a return whose refund had no answer at the cancel stayed with the customer (`order-cancel-points.md`).
- "Mark refund as processed" and store credit take the order's cancel lock: a restore in the same moment took the order back with its money given (`pg_credit_refund_cancelled_order()`, `pg_order_refund_mark_processed()`, code `order_busy`).
- An order cancelled while its last money was on its way back went on reading "Refund Pending" with nothing owed: a return's refund, and a refund on the order screen whose cancellation writes its refund status last (`pg_order_cancelled_paid_back()`).

- A sold gift card valid again on an order cancelled while its refund was asked for was fixed by #24053 at the same time.

## What was clean when tried?
- A counter sale and a site sale that came with a contact merge: a refund by lines, a return without an answer, a cancel and a restore leave the account's own points alone (#24059 beside this).
- Three sold cards refunded one by one between two cancels and restores; a partly spent card refuses its line and comes back with its balance at a restore.
- Points converted and spent: a refund and a cancel take what is left, a restore gives back that alone.
- An order paid wholly by cards; a return by money and one as store credit on one order; an order in euros (sold and paid cards at its own rate); cards expired, voided or of a deleted account.
- The cancel e-mail, the cancel box and My Account's order page name the same parts.

## What was only read?
- The Site API and an assistant's change card: both call the functions tried above.

## What was left?
- A refund of one line that comes to all the card money cancels the order although gift cards still pay for its other lines: #24071, fixed in #24128 ([[order-refund-cancels]]).

Related: docs/memory/commerce/gift-card-overview.md, docs/memory/commerce/store-credit-refunds.md, docs/memory/commerce/cancelled-order-restored-hunt.md
