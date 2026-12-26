---
name: minimum-order
description: A contact group's minimum order value (WS4): the one setting, the highest of a customer's groups, guests, the amount compared, the refusal at submit and the cart's warning
module: minimum_order
---

## Where is a group's minimum kept?
- (WS4, #9987) One `config_text` row, `contact_group_minimum_order`: a JSON object of contact group id => whole minor units of the base currency (`pg_minimum_order_read()`). No column, no "Wholesale" switch (architect, message 6590).
- Deleting a group removes its entry (`pg_minimum_order_save($id, 0)`, edit screen and API; #13836): a freed id given to a new group (before MySQL 8) inherited it. An old entry is ignored (`pg_minimum_order_map()`); a group without one orders as before (J10).
- Saved with `pg_minimum_order_save()`: only while the text is still what was read (`pg_config_text_claim()`, three tries), so two groups saved together keep both; 0 removes the group, an empty map the row, deleted the same way (`pg_minimum_order_clear_query()`, #13344).

## Where is it set?
- Contact group edit screen (`edit_contact_group.php`), card "Minimum Order", field "Minimum order value" in the base currency (money mask); empty or 0 is none. Only with the shop on and its rights (`pg_minimum_order_may_set()`: role below 3 or `manage_ecommerce`). Not on the create screen. No site-wide minimum exists.
- Refused ("Enter a minimum order value from 0.01 to …"): a negative amount, one below 0.01 (it rounded to 0 and removed the minimum), one above `PG_MINIMUM_ORDER_MAX` (it wrapped in `(int)`) (#13344); a fraction in yen (`typed-whole-amounts.md`).

## Who must reach it?
- A signed-in customer, by their contact (`USER_CONTACT_ID`), not while staff ghost one (`pg_minimum_order_customer()`). In several groups with a minimum, the highest applies (`pg_minimum_order_for_groups()`). A guest matches none, even if the order's contact is in a group.

## What amount is compared?
- The goods: `get_order_subtotal()` (price times quantity of the active lines, recurring lines that start later included), the cart's Subtotal line: a product offer's lowered line price counts, an order discount, tax and shipping do not.
- `pg_minimum_order_check($contact_id, $amount, $rate, $context)`: outside a market cart the amount is base (callers pass rate 1; `pg_minimum_order_base_amount()` divides by a rate with `round()`). Equal to the minimum passes.
- A market cart (`pg_market_cart()` not null) is priced in its currency: the minimum is converted at the cart's rate like an offer threshold (`pg_market_cart_amount_for()`) and compared there (`pg_minimum_order_judge_in_cart()`); `minimum` stays base for the log. A 95.00 EUR cart was weighed as 95.00 base (#13836).

## What does the customer see?
- Cart and express order page: a warning while it has lines, designer widget (`widgets_cart.php`) and classic page (`get_shopping_cart.php`, `get_express_order.php`; `minimum-order-hunt.md`): "Orders from your account start at X. Add Y more to place your order."
- They work it out after the page refreshes the lines (quantity, inventory, `update_order_item_prices()`, `apply_offers_to_cart()`), so it reads the prices the page shows (#10196, fixed in #10199).
- Submit (`submit_order.php`): one refusal before the pre-save hook (express order and order preview): "Sorry, the order was not accepted: orders from your account start at X, and Y is still missing." Logged. A payment's return is not refused (it may be paid).
- Amounts in the visitor's currency: the minimum with `pg_visitor_money()`, the missing amount rounded up to a minor unit (`pg_minimum_order_shown_missing()`), never 0.00 on a refusal (#13344).
- A market cart's message is in its own currency and symbol (`pg_order_display_begin()`), amounts as they are; the cart printed the base figure with the market's symbol, submit rounded it by the market's price rule (#13836).

## Which test guards it?
- `tests/minimum_order_test.php`: the setting, groups, a guest, the limit, currencies, the money box, the missing amount, a market cart, the delete, the warnings, the wiring.
