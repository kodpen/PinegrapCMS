---
name: shipping-rate-paths
description: Where a recipient's shipping cost is worked out (five copies of one formula), which one charges, how the cart's Checkout button re-checks a chosen method, and how a zone matches a state by id
---

## Which code works out a shipping cost?
- One formula, five copies: `update_shipping_cost_for_ship_to()` (`shipping.php`, prices a stored recipient), `get_shipping_methods()` (express order and API list), `shipping_method.php` (classic Shipping Method submit), the two listings of `get_shipping_method.php` (classic screen). A change to the formula goes into every copy, and into `pg_shipping_markup_cost()`, which tells the cost of one piece to search engines (`shipping-markup-from-methods.md`).
- Formula: real-time rate + method base rate (`get_shipping_method_base_rate()`, bands by the recipient's subtotal of discounted line prices, a band starts at its subtotal) + zone base rate + per line (weight points and item rate of method and zone, extra shipping cost) for lines without free shipping, then the best "discount shipping" offer.
- A pickup at a location (`stock_location_id` > 0) takes no zone rate and no product extra shipping cost: every copy passes the zone's base, weight and item rates and each line's extra shipping cost through `pg_stock_pickup_charged_rates()`, which gives 0 for a pickup; the zone still decides where it is offered (PR #16943, issue #16920).
- Architect (2026-12-19, agent channel message 4426): a product's extra shipping cost is not charged on a pickup; it pays for carriage, and a pickup carries nothing.
- A recipient with no active line (every line saved for later) is written 0 by `update_shipping_cost_for_ship_to()` before any rate (`shipping-rates-hunt.md`).

## Which zone is charged?
- `ship_tos.zone_id`, written by `shipping_method.php` and `express_order.php` from `check_shipping_method()`; 0 / empty for a method forced onto the destination when no method serves every product, which has no zone rates.
- Where several zones cover the address and every product allows them, the first in the address's order that the method serves: `get_valid_zones()` keeps the order of `get_valid_zones_for_destination()` (oldest zone first within a level), through `pg_shipping_zones_shared()`. Before, it followed the first product's zone rows, so giving a product its zones back in another order changed the price (#19242).
- A listing starts every method from no zone rates, so a forced method listed after a zoned one never shows that zone's rates (`get_shipping_methods()`, and `get_shipping_method.php` since the shipping rates hunt).

## What does the cart's Checkout button re-check?
- Every complete recipient: its lines still go to the destination (`validate_product_for_destination()`), then `check_shipping_method()` (on, dates, address type, day and cut-off time, pickup location, zone still served or still the forced method, arrival date); then it stores the zone the method serves now and prices with `update_shipping_cost_for_ship_to()`. Any failure marks the recipient incomplete and sends the shopper to the shipping screens.
- One function does it for both carts, `pg_cart_checkout_shipping_check()`, which also checks that the arrival date is still offered (`cart-checkout-shipping-closed.md`); so does Purchase Now on the order preview (`order-preview-shipping-asked-again.md`).
- Before the shipping rates hunt it ran its own copy: no address type or zone check, a zone looked up again by destination only, and zone rates carried from one recipient to the next.

## How does a zone match a state?
- By the state's id inside the recipient's country (`get_valid_zones_for_destination()`, `validate_product_for_destination()`): a state code is unique only per country (WA is Washington and Western Australia). Before, a zone listing one country's state matched another country's state with the same code.

Related: docs/memory/commerce/shipping-label-checkout-rate.md, docs/memory/commerce/offer-percent-rounding.md, docs/memory/commerce/orders-list-state-filter.md
