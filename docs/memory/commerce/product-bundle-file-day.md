---
name: product-bundle-file-day
description: The day the file (private folder) of a bundle opens when a product in it is on pre-order, why the bundle's own pre-order day does not hold it, and what the Bundle card says (#24117)
module: bundle_parts, preorder_access
---

## When does the file of a bundle open?
- When the last of its products is out: an order line has one day, and the file follows it. A print that comes late holds the e-book back, one that comes early opens it early (architect, 2027-01-01, #24117).
- A file with a day of its own inside a bundle is not built. The way: sell the e-book as a product beside the print with an offer; each line opens on its own day.

## Does a pre-order day on the bundle itself keep the file closed?
- Not once its tracked products are in stock. A bundle's stock is worked out from theirs, and stock in hand ends a pre-order before its day, the bundle's own too (`pg_preorder_active()`, `pg_preorder_end_sql()`, `pg_preorder_line_waits_sql()`).
- Sandbox (2027-01-01), print on pre-order for day 21, the bundle's own day 30, one sold: 50 prints came in, the next job opened the file and cleared the bundle's pre-order. With a print whose stock is not tracked, its pre-order switched off by hand, the file stayed closed until day 30.
- So the screen does not offer that day as a way.

## What does the product screen say?
- The Bundle card, under "The bundle ships from …": the file opens when the last product is out, and the offer is the way to another day (`pg_bundle_file_note()`). Only for a bundle that grants private access to a folder and holds a product on pre-order now. Drawn from what is stored, like its neighbours: it follows a save.

## What does the buyer read while waiting?
- The day, as [[preorder-file-opens-on-its-day]] says. Also once the bundle sold out or takes no more orders: it then names no day for sale, so the line asks for the parts it was sold with (`pg_preorder_line_waits_for()`, `preorder_set`; #24231). Before, its buyers read "Opens when it is released", and a day moved later was not followed.

Related: [[product-bundle-parts-told]], [[product-bundles]], [[product-preorder]]
