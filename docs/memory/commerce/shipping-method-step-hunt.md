---
name: shipping-method-step-hunt
description: Bug hunt of the classic checkout's Shipping Method step (2026-12-18): the classic page priced saved lines, untranslated defaults, unescaped names, repeated state, what read clean, what was left
module: widgets_shipping_method
---

## What was read?
- `get_shipping_method.php` (both layouts), its handler `shipping_method.php`, `includes/fn/widgets_shipping_method.php` and how `get_shipping_methods()` (`shipping.php`) feeds the widget. The rate formula itself was read by `shipping-rates-hunt.md`.

## What was fixed?
- The classic page (system and custom layout) read every line of the recipient, saved-for-later ones too. Each method's cost shown included the saved lines, while the handler charges active lines only, so the order total was lower than the price picked; a saved line that cannot go to the address hid every method. Both queries add `pg_order_item_active_sql()` now, as `get_shipping_methods()` does.
- The classic page's default "item cannot be delivered" and "no shipping methods" messages and the multi-recipient "for <name>" heading were English on a Turkish site; they go through `lang()` now ("for {var:1}" → "{var:1} için").
- The system layout printed a method's name in its label unescaped (a name with `<` or `&` broke the row); it is escaped as in the widget.
- The system layout printed "City, State Zip" with no district: "İstanbul, İSTANBUL 34710". It prints `_pg_sw_list_order_city_line()` now ("34710 Kadıköy İstanbul"), the widget's and the order documents' line.
- The handler's "no real-time rate" refusal had no Go back link; it has one now.
- Tests: `tests/shipping_method_step_hunt_test.php` (source checks; the page needs a database).

## What read clean?
- Handler: recipient of another order refused; method re-checked by `check_shipping_method()` (status, start/end time, protected, address type, weekday cut-off, zones, arrival date); cost in the cart's currency with `round()`, the shipping offer with `pg_percent_off()`; next recipient, express order, billing or preview redirect; a missing next page sends the visitor back with a message.
- Widget: rendered inside `pg_market_cart_drawn()` (market currency); method name and description escaped; chosen radio while offered; no methods → the site's message or `get_shipping_methods()`'s own, change-address and cart links; pickup methods filtered by `pg_stock_pickup_methods_filter()` and described with the place; address lines drop a repeated district and state.

## What was left?
- The classic page keeps its own copy of the method list (forced methods, arrival cut-off, pickup filter) beside `get_shipping_methods()`; they read the same today.
- The custom layout gets the raw city and state; a layout that prints both still repeats them.
