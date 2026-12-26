---
name: decisions-made-product-296
description: Decisions made, product part 296 (2026-12-23, architect): a return on an unpaid order, points after Undo of a cancel, a credit refund on the ERP account, whom a preferences link opens for
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-295.md`.

## What can a return refund on an order whose payment has not arrived? (architect, 2026-12-23)
- Only what was received (gift cards as `applied_gift_cards.amount`, store credit, a part payment), less what is owed for goods kept (`decisions-made-product-373.md`). The return screen and the Site API read one plan, `pg_return_refund_plan()`; the card says to mark the payment received on the order first.
- The measure is `pg_order_payment_not_arrived()`: a bank transfer or a payment that may pend with `paid_at` 0, cash on delivery and an order on the customer's account included. Not `pg_order_awaiting_payment()`: an order whose gift cards fell short but whose payment arrived refunds that payment, and the shortfall is in no figure.
- The return itself can still be accepted; the limit opens by itself once the payment is recorded. No schema.

## Does Undo of a cancel give the reward points back? (architect, 2026-12-23)
- Before (seen on the test site): cancel, Undo, cancel again took an order's points twice.
- Yes. The cancel leaves what it took recorded on the order; Undo gives that amount back as points and closes the record. It is not computed again at today's figure. The owner's rule ties the points to the order's cancellation (#6306, `decisions-made-product-25.md`): an order that stands again has its points.
- A second cancel of an order whose record is still open takes nothing.
- A points card cut because the points had become store credit is not opened again; the points given back are converted by the programme's own rule.
- Not retroactive: an order cancelled before the fix has no record and Undo gives it nothing; staff edit the balance as today (`commerce/store-credit-points-take-back.md`). No schema; with no existing place for the record the worker comes back before writing.

## Does a refund given as store credit reach the customer's ERP account? (architect, 2026-12-23)
- Before: when a return refunded the part of an order gift cards paid as store credit, the customer's ERP account did not show the refund.
- Yes, as its own task. The refund writes a counter entry that mirrors the gift card settlement (`erp_settle_gift_card()`): no cash movement, inside the refund's own transaction, in the order's currency at its rate (`erp/erp-order-invoice-currency.md`).
- A later cancel of the invoice reverses only what is still settled; no amount is reversed twice.
- The worker first counts which refund types leave the account open and writes the list into the PR; each of them follows the same rule.
- A new entry kind that needs a column's list of values widened is a schema question: back to the architect. Rows from before are not repaired; the memory file says how the accountant corrects one by hand.

## Whom does an e-mail's preferences link open the whole page for? (architect, 2026-12-23)
- Only the person it was sent to. The link's signature carries the contact beside the address. A contact no longer on that address gets the card of #18446: unsubscribe and sign in, nothing else.
- The card says one sentence in every case, so it never tells whether the address is somebody's (`decisions-made-product-148.md`).
- Unsubscribing always works; the one-click unsubscribe is unchanged. A mail sent to an address without a contact keeps the address-only signature.
- A link sent before the change opens the card when the audit trail shows a contact left the address, the whole page otherwise. No schema, the existing key.

Related: docs/memory/commerce/gift-card-short-awaiting-payment.md, docs/memory/commerce/gift-card-part-owed.md, docs/memory/core/email-address-moved.md
