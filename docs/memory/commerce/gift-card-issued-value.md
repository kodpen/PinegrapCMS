---
name: gift-card-issued-value
description: The balance of a gift card an order issues is the line's price turned into base minor units at the order's rate (pg_order_gift_card_value()); a market order wrote the foreign price as base units
module: order_completion
---

## What is a card an order issues worth?
- `pg_order_complete_line_gift_cards()` writes each card's `amount` and `balance` as `pg_order_gift_card_value($line['price'], pg_order_card_rate_for($order_id))`: the line price, which is in the order's currency (`order-charged-currency.md`), in base minor units at the order's rate, rounded up as `pg_order_card_to_base()` does.
- So the card pays its price again in a cart of that currency at that rate (`market-gift-card-credit.md`); for a base order the value is the price.
- With no known rate the price is kept as it is.
- The card e-mail's `^^amount^^` prints the same base value.

## Which fault did it fix?
- Gift cards hunt (2026-12-18): a market order wrote the line price as base units, so a card bought for 50.00 EUR held 50.00 of the base currency (TRY), and its e-mail said 50.
- Test: `tests/gift_card_issue_value_test.php`.
