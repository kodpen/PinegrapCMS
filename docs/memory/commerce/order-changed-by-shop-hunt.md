---
name: order-changed-by-shop-hunt
description: Bug hunt on what staff change on a placed order: a corrected delivery date, ship date or tracking number reaches the parcel, and a shipping change is in the audit trail
module: shipment_correction
---

## What can staff change on a placed order?
- Status, notes (API, Workspace), PO number and custom fields (Workspace), tracking numbers with their carrier, ship and delivery date, shipped quantity, paid, refunds and returns, a line's product form answers (`order-line-answers-edit.md`). No screen, API call or Workspace change writes the address, contact, lines, ordered quantity, shipping method or payment method.
- Every shipping change goes through `update_order()`; what a correction does to the parcels is `includes/fn/shipment_correction.php`.

## What happens when staff correct the delivery date?
- Before, a delivery typed with the wrong day kept that day on the parcel: the customer's withdrawal deadline ran from it, and a date cleared left the parcel "Delivered" and no longer tracked.
- Now `pg_shipment_correction_delivery()` moves the parcels whose delivery staff entered with the old date (its noon, or the moment of the save on the day itself). Cleared (every delivery staff entered, on an earlier day too), or a day to come: the delivery is taken back, the carrier is asked again and the arrival is announced when it comes. The correction itself tells nobody.
- A time a carrier or marketplace reported stays. While another parcel of the address is on its way, a new day is that parcel's arrival and the arrived ones keep theirs.

## What happens when staff correct a tracking number?
- Before, the corrected number was a new parcel: "Created", shipped now, on an address whose goods had arrived, and the customer got the shipping e-mail again.
- Now one number out and one in within a save is a correction (`pg_shipment_correction_number()`): the new row keeps the day it left and the delivery staff entered. A delivery a carrier reported was about the wrong number and is dropped. After an arrival no second e-mail goes out unless the caller sends `shipped`; `order.shipped` is still announced with the new number.
- Several exchanged at once, or the number of a parcel that came back or met a problem (`returned`, `exception`), begin anew.

## What does the ship date say about a parcel's shipped_at?
- Before, a number was always "shipped now": a ship date typed for last week, or corrected later, never reached `shipped_at`, so the timeline, the API and the delivery tower disagreed with the order screen.
- Now a ship date the save changes to a day that has come (`pg_shipment_correction_ship_time()`) is the time of the numbers added in it. With no number added it moves the parcels that left on the old date, and an address's only parcel when its time was just the save of its number (`pg_shipment_correction_shipped()`).
- An unchanged date is no statement (it starts as checkout's estimate): a number added then is shipped now. Cleared or a day to come leaves `shipped_at`.

## Is a shipping change in the audit trail?
- Yes: `update_order()` writes one `update` line of the order with the ship and delivery date, the tracking numbers with their carrier and each line's shipped quantity that changed (`pg_shipment_correction_audit_fields()`). On an order with several addresses a field names its address (`ship_to_<id>.ship_date`).

## What was read clean?
- The printed order, the customer's order page and the shipping report read them live; the packing slip shows none. Two people saving one order: `order-screen-opened-earlier.md`.

## What was left?
- An invoice copied the order's ship date once and stayed on the old day after a correction (#18586): it follows the order now while its e-document has not gone (`erp/erp-shipment-date-follows-order.md`). A delivery note keeps its own date by design.
- An address without a number has no parcel to correct; a delivery date corrected there announces again (`shipment-write-path.md`).

Related: docs/memory/commerce/shipment-write-path.md, docs/memory/commerce/order-ship-mark-hunt.md, docs/memory/commerce/order-screen-opened-earlier.md
