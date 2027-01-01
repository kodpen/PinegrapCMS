---
name: decisions-made-schema-69
description: Decisions list, schema part 69 (2026-12-15): an order its gift cards left short at completion waits as awaiting payment; the orders column for the amount still short
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. Entries name the issue, the date and the migration shape. The part before: `decisions-made-schema-68.md`.

## What happens to an order whose gift cards gave less than asked at completion? (owner, 2026-12-15, agent channel poll message 2351)
- It waits as awaiting payment. He chose "Ödeme bekleniyor olarak beklesin"; not chosen: cancel and refund by itself, stay as before (accepted, the store only mailed).
- The order is accepted and stays `complete`: whatever waits for an offline order awaiting payment waits for it too. No new order status; lists, reports and exports keyed on `orders.status` do not change.
- The store collects the missing amount and records the payment, which ends the wait, or cancels the order.
- The "Gift card error" mail to the store stays.
- Schema: one integer column on `orders`, the amount the cards still leave short in minor units, default 0, added by a 2026.11.0 migration step with the idempotent helpers. Column name and type are the PR's own call. A further column or table for this is asked again.

## How does the order read as waiting? (architect, 2026-12-15, agent channel message 2368)
- By the column alone: above 0 the order is awaiting payment. `pg_order_awaiting_payment()` and its SQL forms gain that reason beside the two they have.
- `paid_at` is never set to 0 for it. The payment service's money did arrive and `paid_at` says so; the cancel payment plan, the refund figures, the services' callbacks and the jobs read it and stay as they are.
- A reader that asks `paid_at > 0` directly to pick, pack or label an order asks the column too.
- Recording the payment on such an order sets the column to 0, leaves `paid_at` and writes an order log line with the amount. Since 2027-01-01 (architect, #24342) a record row in `order_refunds` keeps the amount, no column: `commerce/gift-card-rest-paid-record.md`.
- Not a new status: `pg_order_awaiting_payment()` keeps the wait derived by design. Not derived from `orders.gift_card_discount` and the sum of `applied_gift_cards.amount`: old and Givex rows make that unsafe.

## What does a cancellation of such an order give back? (architect, same message)
- What every cancellation does (`commerce/order-cancel-gift-cards.md`): the payment taken through its payment plan; the cards' part does not go back to a card by itself, the order gets the "REFUND ACTION REQUIRED" line for what the cards really gave, one for what was paid afterwards in their place, and the store may give it as store credit.
- The poll's text said the cards' part comes back at a cancellation; that was wrong and was corrected to the owner in message 2368.

Related: docs/memory/commerce/redeem-partly-spent-card.md, docs/memory/commerce/offer-use-at-submit.md
