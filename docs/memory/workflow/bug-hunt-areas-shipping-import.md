---
name: bug-hunt-areas-shipping-import
description: The bug hunt of Mark Shipped Selected and the Import Tracking Numbers CSV (area 89, 2026-12-04): what was fixed, the issue opened, what was read clean
---

## Which area was it?
- Area 89: `includes/fn/shipping_import.php`, `import_shipments.php`, the `mark_shipped` action of `edit_orders.php`, `tests/shipping_import_test.php`. Rules: `commerce/shipping-bulk-import.md`, `commerce/shipping-import-file-reading.md`.

## What was fixed?
- CSV rows naming one order as `010045` and `10045` were two `update_order()` calls: the customer got the shipping e-mail twice (`pg_shipping_import_orders()`).
- Mark Shipped Selected sent every address of a picked order: an address shipped in full before got today's ship date and was named in the e-mail again (`pg_shipping_bulk_mark_request()`).

## What became an issue?
- #13380: the CSV import writes no shipped quantities, so an order given its tracking number by file stays under the Unshipped filter (a behaviour question).
- #13380 is waiting on a decision (asked of the architect in its PR): whether a file row ships the address's lines in full, as Mark Shipped Selected and View Order's "Mark as shipped" do, or stays one parcel of a possibly partial shipment. Until then the import writes no `shipped_quantity`.

## What was read clean?
- Separator, byte order mark, CR-only files, Windows-1254 cells, row lines, the row limit, the row checks, the list an address is sent (its numbers plus the new ones), the notify switch (`shipped` false keeps mail and SMS back), refusals for cancelled, incomplete, address-less and multi-address orders, the skip rule and the one call per order of the bulk mark, the marketplace buyer kept unmailed by `update_order()`.
