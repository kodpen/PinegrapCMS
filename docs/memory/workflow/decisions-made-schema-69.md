---
name: decisions-made-schema-69
description: Decisions list, schema part 69 (2026-12-15): an order whose gift cards gave less than asked at completion waits as awaiting payment; the orders column that keeps the amount left short
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. Entries name the issue, the date and the migration shape. The part before: `decisions-made-schema-68.md`.

## What happens to an order whose gift cards gave less than asked at completion? (owner, 2026-12-15, agent channel poll message 2351)
- It waits as awaiting payment. He chose "Ödeme bekleniyor olarak beklesin"; not chosen: cancel and refund by itself, stay as before (accepted, the store only mailed).
- The order is accepted and stays `complete`, with `paid_at` 0: whatever waits for an offline order awaiting payment waits for it too. No new order status; lists, reports and exports keyed on `orders.status` do not change.
- The store collects the missing amount and records the payment, which ends the wait, or cancels the order; a cancellation gives back the payment taken and what the cards gave.
- The "Gift card error" mail to the store stays.
- Schema: one integer column on `orders`, the amount the cards left short in minor units, default 0, added by a 2026.11.0 migration step with the idempotent helpers. Column name and type are the PR's own call. A further column or table for this is asked again.

## Why a column and not a new status or a derived test? (architect, 2026-12-15, agent channel messages 2352 and 2353)
- A new status is what `pg_order_awaiting_payment()` avoids by design: the wait is derived, `paid_at` is the fact that says whether the money arrived.
- `paid_at = 0` alone cannot be read: card orders older than `paid_at` carry 0. Deriving the shortfall from `orders.gift_card_discount` and the sum of `applied_gift_cards.amount` is not safe on old and Givex rows.
- So the test gains a third reason: the column above 0 and `paid_at` 0, on a `complete` or `exported` order; its SQL forms take the same rule.
- The column is kept after the payment is recorded: it is the record of how much was left short. The order screen's awaiting payment line names the amount.
- The lock per card at the checkout's submit is the first half of the same work (`commerce/offer-use-at-submit.md` for the pattern); the wait covers a payment that completes on a later request.
