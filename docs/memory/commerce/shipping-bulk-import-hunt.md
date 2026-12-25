---
name: shipping-bulk-import-hunt
description: Bug hunt of Import Tracking Numbers and Mark Shipped Selected (#16123): five import faults fixed, what read clean, what was left
module: shipping_import
---

## Which area was hunted?
- `import_shipments.php`, `includes/fn/shipping_import.php`, the `mark_shipped` action of `edit_orders.php`, and what they reach in `update_order.php` and `pg_shipment_record()` (#16123). Start file of the area: `shipping-bulk-import.md`.

## What was fixed?
- A cell copied from a web page kept a no-break or zero-width space at its edge (`trim()` leaves them): the number was stored as a second parcel with a broken link and the customer was mailed again. `pg_shipping_import_trim()` cuts them.
- "Already on the order" compared case only: `1Z 999 AA1` against a stored `1z999aa1` added a parcel and mailed again. `pg_shipment_number_key()` drops spaces and hyphens too.
- Order number `0` (or `000`) passed the digits check and found a cart or a number-less order: now "No order has this order number."
- A long number Excel saved in scientific notation (`1.23457E+11`) was stored with a format warning and mailed: now refused, asking to format the column as text.
- A header row after blank lines was listed as a refused row: the header is the first row that is not blank.

## What read clean?
- Gate (`validate_ecommerce_access()` + token on both), the 1 MB / 2,000 row limits and time limit, the result table's escaping, one order's failure not stopping the others, rows of one order written in one call, a re-upload of the same numbers sending nothing, the e-mail switch kept as posted.
- The 100-character cap matches the column and `pg_shipment_number_clean()`; carrier names resolved to keys (`pg_shipment_carrier_value()`), the unique key's duplicate handled by `ON DUPLICATE KEY UPDATE` (no 1062 shown).
- Mark Shipped Selected: skips (cancelled, incomplete, no address, has a parcel, shipped in full), only addresses with a line left, marketplace buyers not mailed.

## What was left?
- An unpaid order (bank transfer awaiting payment) can be marked shipped by both paths; refusing it is a product decision, not taken here.
- A number differing only by an accent (`Ç`/`C`) from a stored one is one row to the collation but two to the import's check; not met in practice.
