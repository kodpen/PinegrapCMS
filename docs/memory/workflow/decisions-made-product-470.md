---
name: decisions-made-product-470
description: Decisions made, product part 470 (2026-12-29, owner): every column that takes a part of an order's total goes to bigint in 2026.11.0, with two text columns that had become too narrow
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-469.md`.
- The owner's yes to a schema change, by poll 655 in the agent channel (2026-12-29, 21:21Z). The architect had advised the two text columns for 2026.11.0 and the amounts for the version after; the owner chose all of it for 2026.11.0.

## Which amount columns go from int to bigint?
- Owner (2026-12-29, poll 655): "Hepsi şimdi, 2026.11.0'a".
- Every column that takes an order's total or a part of it and stayed int beside the three sums of `decisions-made-product-466.md`: 34 columns in 17 tables. Each keeps its sign, its NULL and its default; the type alone changes.
- Why: with them left int the checkout went on refusing an order above 21,474,836.47, though the order's three sums had been widened.
- `orders`: `tax`, `discount`, `shipping`, `commission`, `gift_card_discount`, `surcharge`, `installment_charges`, `gift_card_short`, `return_paid`. `order_items`: `price`, `tax`, `shipping`, `tax_total`. `ship_tos`: `shipping_cost`, `original_shipping_cost`. `order_tax_parts.amount`.
- Payments and refunds: `order_refunds.amount_cents`, `order_refund_attempts.amount`, `order_returns.refund_amount`, `order_return_item_parts.kept_amount`; `iyzipay_3ds_state`: `subtotal_cents`, `discount_cents`, `installment_charge_cents`, `base_total_cents`; `applied_gift_cards`: `amount`, `old_balance`, `new_balance`.
- Others: `commissions.amount`, `recurring_commission_profiles.amount`, `subscriptions.amount`, `subscription_events.amount`, `cart_recovery_touch.completed_total`, `customer_rhythm.expected_value`, `visitors.order_total`.

## Which text columns are widened with them?
- In the same yes: `target_options.value` varchar(255) to varchar(1000), `orders.billing_company` varchar(50) to varchar(255).
- Why: part 466 widened a field choice's value to 1000 and a contact's company to 255, and each of the two is copied into one of these columns.

## How is the step written? (architect, 2026-12-29)
- One `ALTER TABLE` a table, so each table is copied once. `orders`, `order_items` and `visitors` are heavy tables of the step (`release/migration-long-steps.md`); its time and extra disk are measured on a large shop and a large `visitors` table.
- The schema lands first, in a change of its own; the limit follows in a second one.

## What becomes of the limit of 21,474,836.47 on an order? (architect, 2026-12-29)
- `pg_order_total_refusal()` stays. Its bound rises to the largest sum that the column, a PHP integer and a JSON number of the API all hold exactly.
- A payment provider's own limit is told by the provider's refusal, as before.
- No agent can try a card payment of such a sum: a large order, its refund and a gift card are tried with offline payment.
