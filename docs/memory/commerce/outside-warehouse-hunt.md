---
name: outside-warehouse-hunt
description: Bug hunt of a shop whose parcels an outside warehouse packs (2026-12-23): Pack, packing slip, ShipWorks, tracking numbers by file and API; what was fixed and what was left
---

## Which path was followed?
- A shop stops packing by itself: the orders to pack go to a warehouse firm by screen, paper, ShipWorks and the Site API, and the tracking numbers come back one by one, by an imported file and by the API.
- Read: `pack.php`, `print_packing_slip.php`, `shipworks.php`, `includes/fn/shipping_import.php`, `includes/fn/order_ship_mark.php`, `includes/fn/pick_waves.php`, `includes/api/resources/orders.php`, `update_order.php`, `edit_orders.php`.
