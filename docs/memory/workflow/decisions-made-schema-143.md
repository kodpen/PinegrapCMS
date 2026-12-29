---
name: decisions-made-schema-143
description: Decisions made, schema part 143 (2026-12-29, owner poll): the 34 money columns of an order still int become bigint in 2026.11.0; target_options.value to 1000, orders.billing_company to 255
---

## Where are the rules and the other parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries.

## Do the other money columns of an order become bigint too?
- Owner (2026-12-29): yes, all of them now, in 2026.11.0, not after the release. Reason: with `orders.subtotal`, `total` and `refunded_amount` alone widened, the lines, taxes, payments, refunds and commissions of an order still ended at 21,474,836.47, so the checkout had to go on refusing a larger order.
- `orders`: `tax`, `discount`, `shipping`, `commission`, `gift_card_discount`, `surcharge`, `installment_charges`, `gift_card_short`, `return_paid`.
- `order_items`: `price`, `tax`, `shipping`, `tax_total`. `ship_tos`: `shipping_cost`, `original_shipping_cost`. `order_tax_parts.amount`.
- `order_refunds.amount_cents`, `order_refund_attempts.amount`, `order_returns.refund_amount`, `order_return_item_parts.kept_amount`; `iyzipay_3ds_state.subtotal_cents`, `discount_cents`, `installment_charge_cents`, `base_total_cents`; `applied_gift_cards.amount`, `old_balance`, `new_balance`.
- `commissions.amount`, `recurring_commission_profiles.amount`, `subscriptions.amount`, `subscription_events.amount`, `cart_recovery_touch.completed_total`, `customer_rhythm.expected_value`, `visitors.order_total`.
- Each keeps its sign, NULL and default. No other column: one more is a new schema question.

## Which two texts become wider with them?
- Owner (2026-12-29): `target_options.value` 255 to 1000, as the choice's value it is copied from; `orders.billing_company` 50 to 255, as the contact's company it is prefilled from.

Related: docs/memory/workflow/decisions-made-schema-80.md
