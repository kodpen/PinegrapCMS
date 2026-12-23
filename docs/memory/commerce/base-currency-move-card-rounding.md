---
name: base-currency-move-card-rounding
description: Base currency move (BC3b, #18580): an order whose gift card or store credit falls short only by the move's rounding counts as paid; the four conditions, the rest the card gives, what is written
module: base_move_balances, order_completion
---

## Why is there a rule?
- A balance is rounded when it is converted. An order that asked the whole card in the old base then met a card worth a little less and waited for payment, with the "Gift card error" mail, for 0.01 (rates near or above 1) up to 0.21 (at 0.02417). In a trial 20 to 50% of whole-card orders did.

## When does the order count as paid?
All of these (`pg_base_move_card_short_rounded()`, pure):
- The order was priced before the move: it carries the old code at the move's own rate (`base-currency-move-in-flight.md`). A market's order in the old currency priced since has its day's rate and waits.
- The balance is one the move converted: the card's notes hold the move's mark. A Givex card and a card made later never do.
- The card cannot pay one more smallest unit of the order's currency: its rest is less than that unit at the move's rate. Below a rate of 1 the rest is 0; above it a rest stays (10.01 at 41.375 is 414.16, covers 10.00 for 413.75, 0.41 is left).
- The shortfall is at most one smallest unit of the new base (`pg_currency_minor_step()`) in the order's currency, rounded up: 42 minor units at 0.02417, 1 at 41.375.
- No card of the order failed or was spent by another order between read and write.
- An order that asks for a part of a card is never short, so the rest stays on the card.

## What is written?
- `pg_base_move_card_short_settle()`, called by `pg_order_complete_gift_cards()` only when the cards fell short: the card also gives its rest (balance 0, only over the balance this order left), `applied_gift_cards.amount` is the amount asked, `orders.gift_card_short` stays 0, no mail. The card's notes get a line with the order, the asked and covered amounts, the rest taken and why.
- The `credit.used` event goes out after it, so `amount_used` holds the rest too.
- Every other shortfall waits as before (owner, schema 69: `gift-card-short-awaiting-payment.md`).

## How was it tried?
- 360 whole-card orders a run (a sixth with a card another order had half spent), gift cards and store credit, three requests beside the running job, begun before the move and as payment messages after it, at 0.02417, 1.25 and 41.375, InnoDB and MyISAM (2026-12-23): every rounding paid, every spent card waits, one mail each.

Tests: `tests/base_move_balances_test.php` (`test_base_move_card_short_*`).

Related: docs/memory/commerce/base-currency-move-balances.md, docs/memory/commerce/redeem-partly-spent-card.md, docs/memory/commerce/gift-card-short-awaiting-payment.md
