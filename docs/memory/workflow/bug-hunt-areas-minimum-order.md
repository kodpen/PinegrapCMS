---
name: bug-hunt-areas-minimum-order
description: Bug hunt of a contact group's minimum order (2026-12-06, #13836): what was read, the two faults fixed (market cart currency, deleted group), what was left and why
---

## What was read?
- `includes/fn/minimum_order.php`, the classic cart (`get_shopping_cart.php`), the designer cart widget (`includes/fn/widgets_cart.php`), the refusal in `submit_order.php`, the "Minimum Order" card on `edit_contact_group.php`, `tests/minimum_order_test.php`; the market cart's conversions (`includes/fn/market_cart.php`) and the order display.
- Earlier hunts: the highest group and the refusal read clean (`bug-hunt-areas-2.md`); #13344 fixed the money box range, the missing amount shown and the row's delete.

## What was fixed?
- A market cart's lines are in the market's currency, but the check took its subtotal as base: a 95.00 EUR cart was weighed against a 3,000.00 TRY minimum as 95.00 TRY and refused; in a currency worth less than base (JPY) a small cart passed. The cart's warning printed the base figure with the market's symbol, the refusal rounded it by the market's price rule. Now judged and shown in the cart's currency (`pg_minimum_order_judge_in_cart()`, `commerce/minimum-order.md`).
- Deleting a contact group (edit screen and API) left its minimum in the setting; a server that hands the freed id to the next group (InnoDB before MySQL 8) gave that new group the old minimum. Now removed with the group.

## What was read and left?
- No site-wide minimum exists; only the per-group one (WS4).
- The amount is `get_order_subtotal()`: a product offer that lowers a line's price lowers it too. It matches the cart's Subtotal line, which the architect's decision names (`decisions-made-product-65.md`), so it is no fault; the help text's "before discounts" means the order discount.
- Gift cards, store credit, tax and shipping do not enter the amount (decided). The express order page shows no warning before submit: not in the hunt's files.
- `pg_minimum_order_posted()`, the edit screen's prefill (`pg_format_number()` read back by `pg_parse_amount()`), the rights gate and the payment return's skip read clean.
