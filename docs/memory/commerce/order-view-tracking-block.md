---
name: order-view-tracking-block
description: The order page's "Shipment Tracking" block (order view default layout): which flag shows the numbers and which the carrier's button, how templates get it, how a page stored earlier is read at render
module: widgets, shipment_lookup
---

## When does the buyer's order page show the tracking number?
- As soon as one is recorded: the block stands under `has_tracking_code` and prints `__tracking_codes` (every parcel, each number linked when its carrier is known). The button with the carrier's name stands under `has_tracking_link`, the first parcel's link.
- Before, number and button both stood under `has_tracking_link`: a parcel whose carrier no list knows ("ABC Kargo") had its number in the shipping e-mail and on Track Your Shipment, but not on the order page, and a second parcel was never shown (#19252).

## How do sites get the block?
- It is part of the editor's default layout (`_buildStarterTree('order_view')`, `style_designer.src.js`). Shop templates name it `'tree' => 'starter'`, so a new installation gets today's block.
- Tokens and flags: `order-view-tracking-link.md`. Test: `tests/order_view_tracking_block_test.php`.

## What does an order page stored before the block changed show?
- The same: `pg_ov_stamp_tracking_block()` (`widgets.php`), called beside the payment card's and the surcharge row's stamps (`order-view-surcharge-row.md`), reads the old default block as today's while the page or the receipt e-mail is drawn. The stored tree is not written, so the editor still shows the old block, and no migration runs. Before, such a site hid the number of an unknown carrier.
- Recognised only in the shape every release shipped: a block under `has_tracking_link` whose last two children are a paragraph bound to `__tracking_code` and a link bound to `__tracking_link`, its text bound to `__tracking_company_name` or to nothing; what stands before them is an unbound paragraph (the label). Words and classes may differ.
- Left alone: another condition, another token or binding, the parts in another shape, and a whole tree that already names `has_tracking_code` or `__tracking_codes`.
- Test: `tests/order_view_stored_tracking_test.php`.
