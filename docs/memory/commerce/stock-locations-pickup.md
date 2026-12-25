---
name: stock-locations-pickup
description: Pickup at a location: a shipping method naming a stock location, no rate, offered only while the location holds the cart; the place on checkout, order screen, receipt, mails
module: stock_pickup
---

## What makes a shipping method a pickup?
- `shipping_methods.stock_location_id` > 0 (column from 11.0.162, `stock-locations-model.md`); no separate kind column. The form's "Pickup at a location" select shows only on a site with locations (`pg_stock_pickup_location_options()`); one closed to sale is not offered and is refused on save.
- Saved through `pg_stock_pickup_columns()` (pure): an unknown or forged id stores 0; a location also zeroes every rate, clears the service and the real-time rate, and allows street and PO box addresses, so the method is never charged or hidden by the address. Zones, days and times still apply. Without locations the column is not written.
- The rate formula charges it no zone rate and no extra shipping cost (PR #16943, `shipping-rate-paths.md`).
- Architect (2026-12-19, agent channel message 4426): no extra shipping cost on a pickup; it pays for carriage.
- The external API (`POST /store/shipping-methods/{id}`) lays the same pickup columns over what it is sent when the stored method has a location, and `GET /store/shipping-methods` names it as `pickup_location_id` (null for delivery); it cannot set the location (PR #13613).
- The order takes its units from that location through `pg_stock_order_location()` (the first recipient's method location), so completion and `check_inventory()` count there.

## When does the checkout offer it?
- `pg_stock_pickup_methods_filter()` drops a pickup method whose location is off, closed to sale or does not hold every unit of the cart: the active lines of tracked, non-backorder products summed per product over all recipients, a bundle line by its tracked components (quantity per bundle × line), never the bundle's own rows (`pg_stock_pickup_cart_needs()`, `pg_stock_pickup_line_needs()`, `pg_stock_pickup_covers()`, units read with `pg_stock_available_at()`).
- Units other checkouts hold there (`pg_stock_hold_held_for()`) come off first, as in `check_inventory()` (`stock-pickup-hunt.md`).
- A bundle whose cached `backorder` is 0 needs a component with back orders on too, as the cart check limits it (#12945).
- Nothing counts from another location (#5042). A cart only a pickup place covers is offered no delivery: `stock-pickup-cart-count.md`.
- Called in both layouts of `get_shipping_method.php`, in `get_shipping_methods()` (express order, widgets, panel, API: an emptied list answers an error) and in `check_shipping_method()` (a chosen pickup that no longer fits is refused on submit).
- A site without locations: the list comes back unchanged, no query.

## Where is the place named?
- `pg_stock_pickup_describe($method_id, $description, $html, $enabled_only)` adds "Pickup at: <name>, <address on one line>" after the method's description: checkout lists, `get_order_receipt.php` and `get_order_preview.php` (system layout escaped, custom layout arrays plain because the templates escape), `get_order_receipt_in_plain_text.php` (the confirmation mails) and `get_view_order_screen_content.php` (#19282).
- `view_order.php` shows it under the method link, the designed order page after `__shipping_method`: `pg_ov_shipping_method_text()`.
- The checkout names enabled locations only; a placed order's receipts, order screen and `^^pickup_place^^` pass `$enabled_only` false, so a location turned off since stays named. A method moved or deleted changes it on old orders.
- order_shipped gets `^^pickup_place^^` (`pg_stock_pickup_mail_fields()`, empty for a delivery). There is no ready-for-pickup status: a pickup order marked shipped gets the shipped mail's text.

## What guards it?
- `tests/stock_pickup_test.php`: the location pick, the cart cover, the place text and escaping, the saved columns and forged ids, the options, source pins of every caller. `stock_pickup_zone_rate_test.php`: the free rate. `stock_pickup_hunt_test.php`: holds, turned-off places, the list without the column, the quick edit's locked rates.
