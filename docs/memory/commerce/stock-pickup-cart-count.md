---
name: stock-pickup-cart-count
description: A product only a pickup location has stays in the cart: the location the cart check counts at while no shipping method is chosen, and the deliveries hidden then (#18853)
module: stock_pickup, bundles, ecommerce
---

## Where is a cart counted before a shipping method is chosen?
- `check_inventory()` and `pg_bundle_check_inventory()` ask `pg_stock_pickup_cart_location($order_id)`: the order's own location (`pg_stock_order_location()`) while it covers the cart; else the first open pickup place that covers the whole cart alone; else the own location again, and the lines are cut with the old notices.
- Architect (2026-12-23, #18853): locations are never added up (#5042); completion, stock holds and the count after a method is chosen stay as they were.
- "Covers" is `pg_stock_pickup_covers()` over every active line, a set by its parts, less the units other checkouts hold at that place (`pg_stock_pickup_cart_covers()`).
- Nothing is stored: the answer is worked out on every check, so a changed quantity, a cleared method or a closed place counts at once.
- Symptom it fixed: Warehouse (default) 0, Store 3; Add to Cart said "has been removed from your order because it is not currently available", although Store could be chosen for pickup.

- A cart cut only because the pickup is not offered now names the place and the next day: `stock-web-order-figure.md`.

## When does it not apply?
- A recipient names a shipping method that exists, or is marked complete (its method was deleted): the count is the order's own location.
- No recipient with an active line (nothing is shipped, or shipping is off): no pickup could ever be chosen, and the submit would send the shopper back for ever, as the hold is placed at the default location.
- An open place (`pg_stock_pickup_open_places()`) is an enabled location named by a method that is on, within its dates, offered today before its cut-off and not protected for this visitor. The address is not known yet and is not asked about.

## Which methods are offered then?
- `pg_stock_pickup_methods_filter($ids, $order_id, $ship_to_id)`: pickups whose own place covers the cart (each of them when several do: `pg_stock_pickup_methods_offered()`), and no delivery that would move the count from a place that covers to a location that does not (`pg_stock_pickup_delivery_fits()`, `pg_stock_pickup_delivery_location()`).
- The recipient choosing is left out of the read: one who goes back from a pickup is not offered a delivery that would cut the cart. With another recipient collecting at Store the order leaves from there, so a delivery is offered.
- A recipient who already chose a delivery sees the list as before; the cart check cuts as before.
- A posted delivery is refused by `check_shipping_method()`: "can only be collected at a pickup location". An address no fitting pickup serves gets its own message from `get_shipping_methods()`; the classic page prints the site's no-methods message. The line stays in the cart.

## What guards it?
- `tests/stock_pickup_cart_location_test.php`. Tried on a sandbox: product page to finished order on the classic checkout and on Express Order; the units came off Store.

## Where is a saved line counted when it comes back?
- At the place the cart will be counted at with the line in it (`pg_cart_restore_location()`, `includes/fn/ecommerce.php`): `cart-saved-line-return.md`.

Related: docs/memory/commerce/stock-locations-pickup.md, docs/memory/commerce/stock-locations-completion.md
