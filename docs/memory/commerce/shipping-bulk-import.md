---
name: shipping-bulk-import
description: Bulk "mark shipped" on the order list and the tracking-number CSV upload (import_shipments.php): what each writes through update_order(), what is refused and why
---

## What does "Mark Shipped Selected" on view_orders.php do?
- `edit_orders.php` action `mark_shipped` (#1877): per order one `update_order()` call with every address as `pg_shipping_bulk_mark_recipient()` builds it: `shipped` true (the customer gets the order_shipped e-mail), `ship_date` today, the address's own `delivery_date` sent back (update_order() writes the two together; one alone blanks the other).
- Every line's `shipped_quantity` = `quantity` (Unshipped filter, shipping report, widget 9 see it shipped), no `tracking_numbers` key, so the list is untouched.
- Only the addresses that still have a line to ship are sent (`pg_shipping_bulk_mark_request()`): an address shipped in full before keeps its ship date and is not named in the shipping e-mail again.
- No parcel row is written, so a marked order still counts as unshipped for the customer's cancel gate (`order-cancel-shipping-gate.md`) and no `order.shipped` webhook goes out (that needs a new number; a flow hears it when its start box asks for it, [[workspace/workspace-flows-shipment-start-values]]).
- Skipped and counted (`pg_shipping_bulk_mark_skip()`): cancelled, incomplete, no address, an order with a number its customer was told of (`pg_order_ship_mark_has_told()`), and one shipped in full (`shipped_in_full`): a second click mails nobody again.

## What does the CSV upload accept?
- `import_shipments.php`, linked from the order list's toolbar; gate `validate_ecommerce_access()` + token. Columns `order_number,number,carrier` (carrier optional, header optional); 1 MB and 2,000 rows at most. Reading the file (separator, mark, encoding): `shipping-import-file-reading.md`.
- `order_number` must be 1–18 digits and not 0 (#16123): the column is a BIGINT, so `'10045-1'`, `'10045abc'` or a UTF-16 cell matched another order by its numeric prefix and mailed the wrong customer (#1877).
- A row is also refused for a missing order or tracking number, a number over 100 characters, a number with a comma (`pg_tracking_number_refusal()`, also on the API and Workspace: the order screen splits numbers on commas, #5718), a carrier `pg_shipping_method_carrier()` does not know, an Excel `1.2E+11`, an unknown order number, a cancelled or incomplete order, an order with no address, or one with several addresses (entered on the order screen).
- A number of the wrong shape is saved with the usual format warning, never refused.

## How is the address's list written?
- `update_order()` replaces the address's list, so `pg_shipping_import_entries()` sends the numbers it has (plain, each keeps its own carrier) plus the file's new ones (with the row's carrier when named). A number already there, or repeated in the file, is reported "Already on the order" (case and spaces ignored, #16123); a bought label's is marked as sent (`shipping-import-bought-label.md`). Source `csv`.
- All rows of one order go in one call (`pg_shipping_import_orders()`), keyed by the number without leading zeros (`010045` is order 10045).
- `pg_shipping_import_request()` builds the call with the lines the parcel counts as sent, whatever the e-mail switch: all of the address, less what a short pack left out (`shipment-counts-lines.md`). Owner (2026-12-05): imports after the update only; stored orders are not touched.
- An address without a ship date gets today's (with its delivery date sent back). "Send customers the shipping e-mail" off sends `shipped` false: the e-mail and SMS stay back, `order.shipped` and the invoice on shipment do not. The result page keeps the switch as posted (#5720), or the next part of a long list mails everyone.

## Who is never mailed?
- A marketplace order's buyer: `update_order()` reads `orders.type` and, for `marketplace` (`pg_order_cancellation_mails_customer()`), holds back the order_shipped campaign, review request, shipped SMS and delivery `notify` for every caller. The webhook events and the invoice on shipment still follow.

Tests: `tests/shipping_import_test.php`.
