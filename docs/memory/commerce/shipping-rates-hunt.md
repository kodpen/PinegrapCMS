---
name: shipping-rates-hunt
description: Bug hunt of the checkout shipping rate (2026-12-17, #15944): an empty recipient kept its base rates, a failed live rate or order preview let an incomplete recipient through
---

## What did the hunt of 2026-12-17 fix?
- A recipient whose every line was saved for later kept its method's and zone's base rates in `ship_tos.shipping_cost`, and `submit_order.php` (and the cart widget) summed it. A cart left with a digital line only was charged shipping. Now `update_shipping_cost_for_ship_to()` (`shipping.php`) counts the recipient's active lines first and writes 0 when the count is 0 (a failed count is no empty cart).
- Express order: `update_shipping_cost_for_ship_to()` marks a recipient incomplete when its live rate cannot be had, but `express_order.php` went on and placed the order at the cost held before (0 for a new recipient). It now reads `complete` again and puts the real-time rate error on the method field.
- `submit_order()` checked for an incomplete recipient only on a payment's return. It now checks every order preview submit too; the billing details too since #18935 (`checkout-incomplete-step-page.md`).
- Tests: `tests/shipping_rates_hunt_test.php` (source checks: the paths need a database).

## What read clean?
- The five formula copies (`shipping-rate-paths.md`): same order of real-time rate, method base rate, zone base rate, per-line weight and item rates, extra cost, first item excluded on the first line not shipping free, market conversion with `round()` at the end, then the "discount shipping" offer with `pg_percent_off()`.
- `get_shipping_method_base_rate()`: a band starts at its subtotal (`<` keeps the lower band below it), the market cart's subtotal compared back in base.
- `get_best_shipping_discount_offer()` and `validate_offer()`: the required subtotal in the cart's currency, gift lines left out.
- The live rate: free-shipping lines packed out, container cost added, a missing package rate fails the method; the label quote in base (`pg_shipping_label_rate_in_base()`, amounts already ints from the driver).
- Zone match: `get_valid_zones()`, `pg_zone_address_zone_ids()` by state id in the country; the cart's Checkout re-check reads `complete` after pricing.

## What was left?
- A recipient whose lines all ship free still pays the method's and zone's base rates (legacy rule, not changed without a decision).
- The cart widget and `pg_express_order_live_totals()` sum `shipping_cost` of incomplete recipients too: a figure from the address held before shows until the recipient is priced again.
- `update_shipping_cost_for_ship_to()` leaves out a line whose product was deleted (`products.free_shipping = '0'` on a LEFT JOIN), while the method lists charge it.
