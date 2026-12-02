---
name: bug-hunt-areas-carrier-pickup
description: Bug hunt of carrier pickup requests from the panel (2026-12-02, #12952): six faults fixed, what was read clean, the screens opened on a sandbox, what was left
module: shipment_labels
---

## Which area was hunted?
- Carrier pickup requests: the pickup part of `includes/fn/shipment_labels.php`, `shipment_label.php` (`bulk_pickup`, `pickup-<ship_to_id>`), the label card of `view_order.php`, the selected-orders bar of `view_orders.php`, the `pickup` operation of Shippo and Sendcloud (`commerce/shipment-label-pickup.md`, `shipment-label-pickup-drivers.md`).

## What was fixed?
- Order with two addresses: every dialog posted `pickup_date`/`_from`/`_to` with `shipment-label-form`, so the last dialog's date and window were booked. Fields now end in `_<ship_to_id>`.
- Enter in the dialog's date or time box saved the order (the drawn box has no `form` attribute); now it presses Request Pickup.
- The card's "Pickup booked" showed `2026-12-03 09:00` beside the panel's date format; now `get_absolute_time()`, one inner span so the badge's flex does not split it at 390 px.
- The dialog opened with the date focused and its calendar over the fields and buttons: `pg_ui.js` leaves focus on the dialog when the first field opens a calendar.
- The orders list booked pickups for cancelled and incomplete orders' labels; now left out, as on the card.
- A refused answer said the refusal twice ("The service refused…: The carrier refused…"); now "<service>: <reason>".

## What was read clean?
- Groups per driver and carrier, the booked warning and `pickup_again`, the window (site time zone, gone-by refusal), the 64-character confirmation check, the notices of a partial request.
- Shippo: transaction and rate reads, one carrier account, the body in UTC, CONFIRMED/PENDING, ERROR messages, unclear on 5xx. Sendcloud: returns refused, carrier and contract groups, weight units, ANNOUNCING/CREATED, FAILED/CANCELLED. Their fixtures' tests pass.

## Which screens were opened?
- Sandbox, 1,440 and 390 px, light and dark: the order screen with a booked and an unbooked label and two addresses, its dialog with the warning; the orders list with two orders selected and its dialog. The submits were intercepted: no carrier was called.

## What was left?
- A window whose start has passed but whose end has not is sent as it is (a test keeps "today, still open").
- `pg_fields.js` boxes take no `form` attribute from their posted field, for any screen (outside the area).

Related: docs/memory/commerce/shipment-label-pickup.md, docs/memory/ui/dialog-focus-on-open.md
