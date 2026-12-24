---
name: order-view-tracking-block
description: The order page's "Shipment Tracking" block (order view default layout): which flag shows the numbers and which the carrier's button, how templates get it, what sites made earlier keep
module: widgets, shipment_lookup
---

## When does the buyer's order page show the tracking number?
- As soon as one is recorded: the block stands under `has_tracking_code` and prints `__tracking_codes` (every parcel, each number linked when its carrier is known). The button with the carrier's name stands under `has_tracking_link`, the first parcel's link.
- Before, number and button both stood under `has_tracking_link`: a parcel whose carrier no list knows ("ABC Kargo") had its number in the shipping e-mail and on Track Your Shipment, but not on the order page, and a second parcel was never shown (#19252).

## How do sites get the block?
- It is part of the editor's default layout (`_buildStarterTree('order_view')`, `style_designer.src.js`). Shop templates name it `'tree' => 'starter'`, so a new installation gets today's block; an order page made earlier keeps the block stored in its own tree.
- Tokens and flags: `order-view-tracking-link.md`. Test: `tests/order_view_tracking_block_test.php`.
