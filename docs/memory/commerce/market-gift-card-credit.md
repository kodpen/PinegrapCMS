---
name: market-gift-card-credit
description: Gift cards and store credit in an order charged in another currency: the base balance spent at the order's rate, a refund as credit at the order's own rate, an unknown rate refused
module: order_currency, store_credit_refunds
---

## In which unit is a card's balance kept?
- `gift_cards.balance`, `applied_gift_cards.old_balance` / `new_balance`: base minor units (gift cards, store credit, Givex). `applied_gift_cards.amount` (what the card gave) is in the order's currency, read with the order's refunds by `pg_order_gift_card_owed()` and the ERP.
- Architect (2026-11-27, `markets-overview.md`): cards stay in base and are spent at the order's rate.

## How is a balance spent?
- `pg_order_card_rate($order)` (`includes/fn/order_currency.php`, pure): 1.0 for an order in the base currency, `orders.charged_rate` for another, null when that rate is 0 or empty. `pg_order_card_rate_for($order_id)` reads the order (1.0 before the columns exist).
- `pg_order_card_from_base()`: base to the order's currency rounded down, so a card never pays more than it is worth. `pg_order_card_to_base()`: back, rounded up (null with no rate). So the base taken never exceeds the balance, a refund of that part gives back what was taken, and a refund pays its amount again. Half-up both ways overpaid by up to half a unit.
- Checkout totals (`pg_gift_card_applied_balances()`), the checkout lists, the "Use my store credit" box and `submit_order.php` count each balance converted; whole units as in `market-currency-whole-units.md`.
- Redemption (`pg_order_complete_gift_cards()`): `pg_order_card_take()` asks each card for the part of what is left its balance covers and the base worth of that part (never above the balance read); the card's balance goes down by that base amount, `amount` records the order-currency part (`pg_order_card_given()` when a card spent meanwhile gave less). Givex is sent the base amount. `credit.used` reports the base amount.

## How does a refund become credit?
- `pg_credit_refund_card_base($amount, $bonus_base, $percent, $rate)` (pure): the bonus on the payment part in the order's currency, then the order's own rate, never today's. `pg_credit_refund_issue()` takes the rate as its sixth argument; the cancelled order's "Give it as store credit" and a return's `credit` method pass it, and the dialog shows the base figure written.
- A refund of 100 EUR at 35.12345678 is a card of 3,512.35 TRY, which pays 100 EUR again in a EUR cart at that rate.
- The base a card gave is not stored apart: a refund of a credit-paid part converts back at the same rate, giving what was taken (not after a card that gave less than asked).
- Log line and mail print the refund in the order's currency and the card in base (`pg_credit_refund_order_money()`).
- What a card gave (`amount`) is printed in base wherever the card's money is meant: the cancellation's REFUND ACTION REQUIRED line (`pg_order_gift_card_refund_line()`, rate as 4th argument), the Gift Cards screen's use list, My Account's credit uses and the API's `redemptions[].amount` (`pg_order_card_amount_in_base()`, columns from `pg_order_card_rate_select_sql()`).

## What if the rate is not known?
- Checkout: `submit_order.php` removes the applied cards, unticks the store credit box for the order and sends the shopper back with "Gift cards and store credit cannot pay this order, because the exchange rate of its currency is not known. …"; the totals count the cards as 0.
- Refund: the cancelled order and the return refuse with "This refund cannot be given as store credit, because the exchange rate of the order's currency is not known." (return error code `credit_rate`); the order screen does not offer the choice.

## What is not changed?
- Credit written one to one before this change (a foreign order's refund taken as base units) is not corrected.
- View Order and Print Order: a card's applied amount in the order's currency (#17260; base symbol before), its remaining balance in base (customer pages: the order's).

Test: `tests/order_card_currency_test.php`.
