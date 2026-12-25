---
name: shipping-import-bought-label
description: Import Tracking Numbers, a row that names a bought label's number: it reports that parcel as sent, once; what a second upload, two labels, a cancelled label and another order's label answer
module: shipping_import, order_ship_mark, shipping
---

## What does a row do that names a bought label's number?
- A label records its parcel silently (`source` carrier, lines unshipped, customer not told). A row of Import Tracking Numbers with that number (case, spaces and hyphens ignored) reports the parcel as sent: the lines are counted (`pg_shipping_sent_items_read()`), today is the ship date where there is none, and the customer gets one shipping e-mail while the switch is on. The row answers "Marked as sent".
- Whether it is news is `pg_order_ship_report_new()`, the rule of POST /orders/{id}/shipment. Before #19542 the row was "Already on the order", nothing was written and the order stayed Unshipped.

## How does a second upload know?
- The import turns the row's `source` from `carrier` to `csv` and its `created_at` to that moment (`pg_shipment_label_reported()`, `includes/fn/shipping.php`): from then on it reads as a number the file added (`pg_order_ship_mark_told()`), and the row answers "Already on the order". `shipped_at` moves too, unless the carrier moved the parcel before.
- `created_at` moves because `pg_shipping_sent_boxes()` counts a told parcel only when it was recorded since the short close: a label bought before the close and reported after it would else be no box, and the next parcel would never count the missing pieces.
- A label whose lines are counted already ("Mark as shipped" by hand, or the first of two labels counted them) answers "Already marked as sent": no line, ship date or mail changes, only the label's own row.

## Two labels on one address, one of which has left?
- Only the numbers told before and those the file names count as boxes (`pg_shipping_import_left_numbers()`); a label the file does not name is still in the shop, but one bought before the close stays the pack's own box. After a pack closed "Short" the first label leaves the missing pieces unsent, the second counts them (`shipment-counts-lines.md`).

## Which rows are refused?
- A number not yet on the order whose label was cancelled: "The shipping label with this number was cancelled."
- A number of a label bought for another customer's order: "This is the number of another order's shipping label." The mail would show a stranger's parcel. Two orders of one customer (same contact or billing e-mail) may share a box, so that is taken. A number typed by hand on another order is not checked: carriers use numbers again.

## What stays as it was?
- A number staff typed whose lines were never counted stays "Already on the order", uncounted: stored orders are not touched (`shipping-bulk-import.md`).

Tests: `tests/shipping_import_label_test.php`.

Related: docs/memory/commerce/shipping-bulk-import.md, docs/memory/commerce/order-ship-mark-hunt.md, docs/memory/api/api-order-shipment-notice.md
