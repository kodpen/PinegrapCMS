---
name: stock-pickup-hunt
description: Bug hunt of pickup at a location (2026-12-19, includes/fn/stock_pickup.php and its callers): holds, turned-off places, the list without the column, quick edit rates; what read clean and what was left
module: stock_pickup
---

## What was fixed?
- The pickup offer counted units other checkouts hold at the location; `check_inventory()` takes them off, so the submit cut the lines of a pickup that was offered. `pg_stock_pickup_covers()` takes a held list now (`stock-locations-pickup.md`).
- A placed pickup order lost its place on the receipt, the plain-text receipt (confirmation mails), the order screen and `^^pickup_place^^` once its location was turned off. Order documents read every location now; the checkout still offers enabled ones.
- The All Shipping Methods list named `shipping_methods.stock_location_id` unguarded: on a site whose 11.0.162 step had not run the screen stopped with "Query failed.".
- The list's quick edit let a pickup method's weight rates and item rate be typed in, so a pickup was charged per unit until the method was saved on its screen (`list-table-quick-edit-shipping-methods.md`).
- A pickup paid the zone's base, weight and item rates although its own rates are 0; every copy of the rate formula drops them now through `pg_stock_pickup_zone_rates()` (PR #16943, issue #16920, `shipping-rate-paths.md`, tests `tests/stock_pickup_zone_rate_test.php`).
- Tests: `tests/stock_pickup_hunt_test.php`.

## What read clean?
- Cart needs: a variant (its own product), a bundle by its tracked components, untracked and back-order products, gift cards and downloads (nothing tracked), two recipients summed, the same product twice summed, a quantity equal to the stock covers.
- A turned-off location is dropped from the offer and refused on submit and by the cart's Checkout re-check (`check_shipping_method()`). A location is never deleted.
- Units: the order takes them at its location (`pg_stock_order_location()`), stored on the order at completion; a cancel or refund puts them back there (`pg_stock_order_item_location()`). `update_order.php` does not change a method.
- Escaping: system layouts escape the place, custom layouts get it plain, the plain-text receipt plain, `^^pickup_place^^` through the merge's own escaping. A location with no address prints its name alone.
- Method screen: CSRF token and `validate_ecommerce_access()`; a forged or list id stores 0; clearing the location stores 0; a pickup takes no live rate (`realtime_rate` 0), so its label driver never prices it.
- A site without locations: no query, every function answers what the caller had.

## What was left?
- A product's extra shipping cost is still added to a pickup; whether it should be is a product question.
- The place is read from the method today: a method moved to another location or deleted changes or drops the place on old orders. Keeping it needs a stored place per recipient (a schema question).
- Two recipients picking up at two locations: the order takes every unit from the first one's location (`pg_stock_pick_order_location()`); a product question.
- The method screen still shows the rate and address fields while a location is chosen; the save zeroes them silently.
- A requested arrival date can drop a pickup by its transit days.
