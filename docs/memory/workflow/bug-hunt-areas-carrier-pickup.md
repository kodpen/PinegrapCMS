---
name: bug-hunt-areas-carrier-pickup
description: Bug hunt of carrier pickup requests from the panel (2026-12-02): pickup_ref/pickup_at, the pickup dialogs on the label card and the orders list, the drivers' pickup operation
module: shipment_labels
---

## Which area was hunted?
- Carrier pickup requests: `includes/fn/shipment_labels.php` (pickup part), `shipment_label.php` (`bulk_pickup`, `pickup-<ship_to_id>`), the label card of `view_order.php`, the selected-orders bar of `view_orders.php`, and the `pickup` operation of the Shippo and Sendcloud drivers (`commerce/shipment-label-pickup.md`, `shipment-label-pickup-drivers.md`).

## What was found?
- In progress.

Related: docs/memory/commerce/shipment-label-pickup.md, docs/memory/commerce/shipment-label-pickup-drivers.md
